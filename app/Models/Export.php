<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ExportStatus;
use App\Enums\WaEventType;
use App\Services\WaNotificationService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Traits\LogsActivity;

#[Fillable(['user_id', 'type', 'status', 'filters', 'file_path', 'signed_file_path', 'data_hash', 'expires_at'])]
class Export extends Model
{
    use HasFactory;
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('export')->logAll()->logOnlyDirty();
    }

    public function tapActivity(Activity $activity, string $_eventName): void
    {
        $filters = $this->filters ?? [];
        $layerLabel = match ($filters['layer_filter'] ?? null) {
            'prioritas_rs' => 'IMP-RS',
            'prioritas_unit' => 'IMP-Unit',
            default => 'INM',
        };
        $typeMap = [
            'laporan_unit_pdf' => 'Laporan Unit PDF',
            'laporan_rs_pdf' => "Laporan {$layerLabel} PDF",
            'laporan_unit_excel' => 'Laporan Unit Excel',
            'laporan_rs_excel' => "Laporan {$layerLabel} Excel",
        ];
        $tahun = $filters['tahun'] ?? null;
        $tampilan = match ($filters['tampilan_periode'] ?? '') {
            'tahunan' => 'Tahunan',
            'semester' => 'Semester '.($filters['dinamis'] ?? ''),
            'triwulan' => 'Triwulan '.($filters['dinamis'] ?? ''),
            'bulanan' => 'Bulan '.($filters['dinamis'] ?? ''),
            default => null,
        };
        $label = implode(' — ', array_filter([
            $typeMap[$this->type] ?? ucfirst(str_replace('_', ' ', $this->type)),
            $tahun,
            $tampilan,
        ]));

        $activity->properties = $activity->properties->put('subject_label', $label);
    }

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'expires_at' => 'datetime',
            'status' => ExportStatus::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function signatures(): HasMany
    {
        return $this->hasMany(ExportSignature::class);
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->user_id === $user->id;
    }

    public function canBeAccessedBy(User $user): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }

        if ($this->isOwnedBy($user)) {
            return true;
        }

        // Penanda tangan boleh preview/download dokumen yang mereka tandatangani
        return $this->signatures()->where('user_id', $user->id)->exists();
    }

    public function getDownloadPath(): ?string
    {
        return $this->signed_file_path ?? $this->file_path;
    }

    public function getPeriodeLabel(): string
    {
        static $unitCache = [];
        static $bookYears = [];

        $filters = $this->filters ?? [];
        $parts = [];

        // Kamus exports — tampilkan unit (bila ada) + tahun buku
        if (! empty($filters['book_id'])) {
            if (! empty($filters['unit_id'])) {
                $unitId = (int) $filters['unit_id'];
                $unitCache[$unitId] ??= Unit::find($unitId)?->name ?? 'Unit #'.$unitId;
                $parts[] = $unitCache[$unitId];
            }

            $bookId = (int) $filters['book_id'];
            $bookYears[$bookId] ??= Book::find($bookId)?->year ?? $bookId;
            $parts[] = 'Tahun '.$bookYears[$bookId];

            return implode(' · ', array_filter($parts));
        }

        if (! empty($filters['unit_id'])) {
            $unitId = (int) $filters['unit_id'];
            $unitCache[$unitId] ??= Unit::find($unitId)?->name ?? 'Unit #'.$unitId;
            $parts[] = $unitCache[$unitId];
        }

        $periode = $filters['tampilan_periode'] ?? null;
        $dinamis = (int) ($filters['dinamis'] ?? 1);
        $tahun = $filters['tahun'] ?? null;
        $roman = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI'];
        $parts[] = match ($periode) {
            'bulanan' => ($dinamis >= 1 && $dinamis <= 12 ? Carbon::create(2000, $dinamis, 1)->locale('id')->translatedFormat('F') : '').($tahun ? ', '.$tahun : ''),
            'triwulan' => 'Triwulan '.($roman[$dinamis] ?? '').($tahun ? ', '.$tahun : ''),
            'semester' => 'Semester '.($roman[$dinamis] ?? '').($tahun ? ', '.$tahun : ''),
            'tahunan' => 'Tahunan '.($tahun ?? ''),
            default => $tahun ?? '',
        };

        return implode(' · ', array_filter($parts));
    }

    /**
     * Returns array of signed ExportSignature records keyed by slot,
     * for use in Blade PDF template rendering.
     */
    /**
     * Returns signed ExportSignature records keyed by slot for fixed 3-column PDF layout.
     * Null = slot belum ditandatangani (template tetap render kolom kosong).
     */
    public function getSignersForPdf(): array
    {
        $sigs = $this->signatures()->with('user')->get()->keyBy('slot');

        return [
            'mengetahui' => $sigs->get('mengetahui'),
            'verifikasi' => $sigs->get('verifikasi'),
            'disetujui' => $sigs->get('disetujui'),
            'disusun_oleh' => $sigs->get('disusun_oleh'),
        ];
    }

    /**
     * Slot yang benar-benar menahan dokumen sampai ditandatangani. Verifikator dan
     * Mengetahui sengaja tidak termasuk: keduanya cukup diberi tahu bahwa laporan
     * sudah terbit, supaya dokumen tidak menumpuk menunggu jajaran manajemen.
     * Tanda tangannya tetap dicetak bila mereka menandatanganinya belakangan.
     */
    public const REQUIRED_SIGNATURE_SLOTS = ['disusun_oleh', 'disetujui'];

    public function hasAllRequiredSignatures(): bool
    {
        $pending = $this->signatures()->whereNull('signed_at');

        // Pelonggaran hanya berlaku untuk laporan mutu bulanan unit. Dokumen lain
        // (laporan RS, kamus) tetap menunggu seluruh penanda tangan yang ditunjuk,
        // karena tidak ada keluhan penumpukan di sana dan melonggarkannya diam-diam
        // akan menandai dokumen sebagai selesai padahal belum.
        if ($this->type === 'laporan_unit_pdf') {
            $pending->whereIn('slot', self::REQUIRED_SIGNATURE_SLOTS);
        }

        return $pending->doesntExist();
    }

    /**
     * Untuk laporan unit, "disetujui" (Atasan Langsung) baru boleh ditandatangani
     * setelah "disusun_oleh" (Kepala Unit) selesai — validasi internal unit harus
     * lebih dulu daripada persetujuan atasan, seperti alur berjenjang pengajuan cuti.
     * Slot lain (verifikasi/mengetahui) dan tipe dokumen lain tidak digerbang.
     */
    public function isSlotSignable(string $slot): bool
    {
        if ($this->type !== 'laporan_unit_pdf' || $slot !== 'disetujui') {
            return true;
        }

        return $this->signatures()
            ->where('slot', 'disusun_oleh')
            ->whereNotNull('signed_at')
            ->exists();
    }

    /**
     * Dipanggil sesaat setelah slot "disusun_oleh" ditandatangani Kepala Unit,
     * supaya Atasan Langsung diberi tahu gilirannya tiba — WA sengaja tidak
     * dikirim ke Direktur/Ketua Komite Mutu untuk laporan unit biasa (lihat
     * WaEventType::LaporanUnitSiapDisetujui).
     */
    public function notifyAtasanIfDisusunOlehSigned(string $signedSlot): void
    {
        if ($this->type !== 'laporan_unit_pdf' || $signedSlot !== 'disusun_oleh') {
            return;
        }

        $unitId = $this->filters['unit_id'] ?? null;
        $unit = $unitId ? Unit::find($unitId) : null;

        if (! $unit?->atasanUser) {
            return;
        }

        app(WaNotificationService::class)->dispatchForUnit(
            WaEventType::LaporanUnitSiapDisetujui,
            $unit,
            [
                'atasan_name' => $unit->atasanUser->name,
                'periode' => $this->getPeriodeLabel(),
            ],
            triggeredByUserId: $this->signatures()->where('slot', 'disusun_oleh')->value('signed_by_id'),
        );
    }
}
