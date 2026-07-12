<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\SignatureEligibility;
use App\Enums\ExportStatus;
use App\Jobs\RenderSignedPdfJob;
use App\Models\ExportSignature;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class SignatureSigningService
{
    public function eligibility(ExportSignature $signature, User $actor): SignatureEligibility
    {
        $signature->loadMissing(['user', 'export']);

        if (! $signature->user || ! $signature->export) {
            return SignatureEligibility::blocked('missing_record', 'Data tanda tangan tidak tersedia', 'Muat ulang halaman. Jika masalah tetap terjadi, hubungi admin SIMUTU.');
        }
        if ($signature->signed_at) {
            return SignatureEligibility::blocked('already_signed', 'Dokumen sudah ditandatangani', 'Tanda tangan ini sudah tercatat. Muat ulang halaman untuk melihat status terbaru.');
        }
        if ($signature->user_id !== $actor->id && ! $actor->hasRole('admin')) {
            return SignatureEligibility::blocked('unauthorized', 'Anda tidak dapat menandatangani dokumen ini', 'Dokumen ini ditugaskan kepada pengguna lain.');
        }
        if (blank($signature->label_jabatan)) {
            return SignatureEligibility::blocked('missing_position', 'Jabatan penanda tangan belum diisi', 'Admin perlu melengkapi jabatan sebelum dokumen dapat ditandatangani.');
        }
        if (blank($signature->user->signature_path)) {
            return SignatureEligibility::blocked('missing_signature', 'Tanda tangan digital belum tersedia', 'Unggah tanda tangan terlebih dahulu sebelum melanjutkan.');
        }
        if (! Storage::disk('local')->exists($signature->user->signature_path)) {
            return SignatureEligibility::blocked('signature_processing', 'Tanda tangan belum siap digunakan', 'Berkas mungkin masih diproses. Tunggu beberapa detik, lalu muat ulang halaman.');
        }
        if (! in_array($signature->export->status, [ExportStatus::Ready, ExportStatus::Signed], true)) {
            return SignatureEligibility::blocked('export_unavailable', 'Dokumen belum siap ditandatangani', 'Tunggu proses dokumen selesai, lalu muat ulang halaman.');
        }

        return SignatureEligibility::ready();
    }

    public function sign(int $signatureId, User $actor, string $password): SignatureEligibility
    {
        $signature = ExportSignature::with(['user', 'export'])->find($signatureId);

        if (! $signature) {
            return SignatureEligibility::blocked('missing_record', 'Data tanda tangan tidak tersedia', 'Muat ulang halaman. Jika masalah tetap terjadi, hubungi admin SIMUTU.');
        }

        $eligibility = $this->eligibility($signature, $actor);
        if (! $eligibility->eligible) {
            return $eligibility;
        }
        if (! Auth::validate(['username' => $actor->username, 'password' => $password])) {
            return SignatureEligibility::blocked('invalid_password', 'Password salah', 'Periksa kembali password Anda, lalu coba lagi.');
        }

        return DB::transaction(function () use ($signatureId, $actor): SignatureEligibility {
            $signature = ExportSignature::with(['user', 'export'])->lockForUpdate()->find($signatureId);
            if (! $signature) {
                return SignatureEligibility::blocked('missing_record', 'Data tanda tangan tidak tersedia', 'Muat ulang halaman. Jika masalah tetap terjadi, hubungi admin SIMUTU.');
            }

            $eligibility = $this->eligibility($signature, $actor);
            if (! $eligibility->eligible) {
                return $eligibility;
            }

            $signature->update(['signed_at' => now(), 'signed_by_id' => $actor->id]);
            $signature->export->update(['status' => ExportStatus::Rendering]);

            activity('export')
                ->causedBy($actor)
                ->performedOn($signature->export)
                ->withProperties([
                    'slot' => $signature->slot,
                    'signer_id' => $signature->user_id,
                    'on_behalf' => $actor->id !== $signature->user_id,
                ])
                ->log('ttd_'.$signature->slot);

            DB::afterCommit(fn () => RenderSignedPdfJob::dispatch($signature->export_id));

            return SignatureEligibility::ready();
        });
    }
}
