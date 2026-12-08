<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ExportStatus;
use App\Jobs\RenderSignedPdfJob;
use App\Models\Export;
use App\Models\ExportSignature;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class SignatureSigningService
{
    public const PASSWORD_INVALID = 'invalid';

    public const PASSWORD_LOCKED = 'locked';

    private AuthLockService $lockService;

    public function __construct(AuthLockService $lockService)
    {
        $this->lockService = $lockService;
    }

    /** @return self::PASSWORD_INVALID|self::PASSWORD_LOCKED|null */
    public function confirmPassword(User $user, string $password): ?string
    {
        return DB::transaction(function () use ($user, $password): ?string {
            $lockedUser = User::query()->lockForUpdate()->find($user->id);

            if (! $lockedUser || ! $lockedUser->is_active || $lockedUser->isHardLocked() || $lockedUser->isSoftLocked()) {
                return self::PASSWORD_LOCKED;
            }

            if ($lockedUser->lock_type === 'soft' && $lockedUser->lock_expires_at?->isPast()) {
                $this->lockService->resetLock($lockedUser);
                $lockedUser->refresh();
            }

            if (! Auth::validate(['username' => $lockedUser->username, 'password' => $password])) {
                $this->lockService->recordFailedReauthentication($lockedUser);

                return $lockedUser->fresh()->isSoftLocked()
                    ? self::PASSWORD_LOCKED
                    : self::PASSWORD_INVALID;
            }

            $this->lockService->recordSuccessfulReauthentication($lockedUser);

            return null;
        });
    }

    /**
     * Atomically signs one slot. A replay, stale modal, invalid status, or a
     * slot assigned to another non-admin user fails closed and dispatches no
     * render job.
     */
    public function sign(int $signatureId, User $actor): ?ExportSignature
    {
        $exportId = ExportSignature::query()->whereKey($signatureId)->value('export_id');
        if (! $exportId) {
            return null;
        }

        $signature = DB::transaction(function () use ($signatureId, $exportId, $actor): ?ExportSignature {
            $lockedActor = User::query()->lockForUpdate()->find($actor->id);
            if (! $lockedActor || ! $lockedActor->is_active || $lockedActor->isHardLocked() || $lockedActor->isSoftLocked()) {
                return null;
            }

            // Every signing path locks User, Export, then ExportSignature. The
            // consistent order prevents cross-page deadlocks.
            $export = Export::query()->lockForUpdate()->find($exportId);
            $signature = ExportSignature::query()
                ->whereKey($signatureId)
                ->where('export_id', $exportId)
                ->lockForUpdate()
                ->first();

            // Slot tanpa penanda tangan (belum ditetapkan atau penggunanya
            // dihapus) tidak boleh ditandatangani siapa pun, termasuk admin:
            // tanpa ini dokumen bisa berstatus Signed tanpa tanda tangan siapa pun.
            if (! $export || ! $signature || $signature->user_id === null
                || (! $lockedActor->hasRole('admin') && $signature->user_id !== $lockedActor->id)) {
                return null;
            }

            if ($signature->signed_at !== null
                || ! in_array($export->status, [ExportStatus::Ready, ExportStatus::Signed], true)
                || ! $export->isSlotSignable($signature->slot)) {
                return null;
            }

            $signature->update([
                'signed_at' => now(),
                'signed_by_id' => $lockedActor->id,
            ]);
            $export->update(['status' => ExportStatus::Rendering]);

            return $signature->fresh(['user', 'export']);
        });

        if (! $signature) {
            return null;
        }

        activity('export')
            ->causedBy($actor)
            ->performedOn($signature->export)
            ->withProperties([
                'slot' => $signature->slot,
                'signer_id' => $signature->user_id,
                'on_behalf' => $actor->id !== $signature->user_id,
            ])
            ->log('ttd_'.$signature->slot);

        try {
            RenderSignedPdfJob::dispatch($signature->export_id);
        } catch (Throwable $exception) {
            // The committed Rendering state is the durable recovery marker.
            // The scheduled reconciler will enqueue it again after Redis/queue
            // recovers, so a transient dispatch outage cannot strand the PDF.
            report($exception);
        }
        $signature->export->notifyAtasanIfDisusunOlehSigned($signature->slot);

        return $signature;
    }

    /**
     * Alasan sebuah slot tidak bisa ditandatangani, untuk ditampilkan ke
     * pengguna. Pembacaan biasa tanpa lock: sign() tetap pemeriksa yang
     * mengikat, method ini hanya menjelaskan. Keadaan yang tindakannya berbeda
     * (tunggu render, tunggu Kepala Unit, hubungi admin) sengaja dibedakan.
     *
     * Null berarti slot saat ini bisa ditandatangani. Dipanggil sebelum
     * meminta password, supaya pengguna tidak mengetik password untuk slot
     * yang toh akan ditolak.
     */
    public function unavailableReason(int $signatureId, User $actor): ?string
    {
        $signature = ExportSignature::with('export')->find($signatureId);
        $actor = $actor->fresh() ?? $actor;

        if (! $actor->is_active || $actor->isHardLocked() || $actor->isSoftLocked()) {
            return 'Akun Anda sedang terkunci atau nonaktif. Hubungi admin.';
        }

        if (! $signature || ! $signature->export) {
            return 'Data tanda tangan tidak ditemukan. Muat ulang halaman dan coba lagi.';
        }

        if ($signature->signed_at !== null) {
            return 'Slot ini sudah ditandatangani.';
        }

        if ($signature->user_id === null) {
            return 'Slot ini belum punya penanda tangan. Hubungi admin untuk menetapkannya.';
        }

        if (! $actor->hasRole('admin') && $signature->user_id !== $actor->id) {
            return 'Slot ini ditetapkan untuk pengguna lain. Hubungi admin jika penugasannya keliru.';
        }

        if ($signature->export->status === ExportStatus::Rendering) {
            return 'Dokumen sedang diproses. Tunggu beberapa saat lalu muat ulang halaman.';
        }

        if (! in_array($signature->export->status, [ExportStatus::Ready, ExportStatus::Signed], true)) {
            return 'Dokumen ini tidak bisa ditandatangani lagi (gagal, kedaluwarsa, atau sudah diganti versi baru).';
        }

        if (! $signature->export->isSlotSignable($signature->slot)) {
            return 'Menunggu tanda tangan Kepala Unit ("Disusun oleh") terlebih dahulu.';
        }

        return null;
    }

    /**
     * Minta PDF bertanda tangan dibuat ulang dari tanda tangan yang tersimpan.
     *
     * Jalan keluar setelah RenderSignedPdfJob menyerah dan mengembalikan export
     * ke Ready: tanpa ini PDF yang tertinggal tanda tangan terakhirnya baru
     * diperbarui saat ada tanda tangan berikutnya, yang mungkin tidak pernah
     * datang. Hanya untuk export Ready/Signed yang punya tanda tangan.
     */
    public function requestRerender(int $exportId): bool
    {
        $queued = DB::transaction(function () use ($exportId): bool {
            $export = Export::query()->lockForUpdate()->find($exportId);

            if (! $export
                || ! in_array($export->status, [ExportStatus::Ready, ExportStatus::Signed], true)
                || ! $export->signatures()->whereNotNull('signed_at')->exists()) {
                return false;
            }

            $export->update(['status' => ExportStatus::Rendering]);

            return true;
        });

        if (! $queued) {
            return false;
        }

        Cache::forget(RenderSignedPdfJob::failureCounterKey($exportId));

        try {
            RenderSignedPdfJob::dispatch($exportId);
        } catch (Throwable $exception) {
            // Rendering sudah tersimpan; ReconcileStuckSignatureRenders akan
            // mengantrikannya lagi begitu antrian pulih.
            report($exception);
        }

        return true;
    }

    public const FALLBACK_REASON = 'Slot tidak dapat ditandatangani saat ini. Muat ulang halaman dan coba lagi.';
}
