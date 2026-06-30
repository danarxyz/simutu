<?php

namespace Database\Seeders;

use App\Enums\ExportStatus;
use App\Models\Export;
use App\Models\ExportSignature;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Riwayat export PDF/Excel beragam tipe & status untuk mengisi Export History,
 * lengkap dengan alur TTD dua pihak (ExportSignature). File placeholder ditulis
 * ke disk 'local' agar tombol unduh tidak 404.
 *
 * Idempotent: ditandai filters['demo'] = true, dilewati bila sudah ada.
 */
class ExportHistorySeeder extends Seeder
{
    public function run(): void
    {
        if (Export::whereJsonContains('filters->demo', true)->exists()) {
            return;
        }

        $admin = User::where('username', 'admin')->first();
        if (! $admin) {
            return;
        }

        $managers = [
            'IGD'   => User::where('username', 'manager.igd')->first(),
            'RANAP' => User::where('username', 'manager.ranap')->first(),
            'LAB'   => User::where('username', 'manager.lab')->first(),
        ];
        $units = Unit::whereIn('code', ['IGD', 'RANAP', 'LAB'])->get()->keyBy('code');

        // ── Laporan RS (owner = admin) ──────────────────────────────
        $this->make($admin, 'laporan_rs_pdf', ExportStatus::Completed,
            ['tahun' => 2025, 'tampilan_periode' => 'tahunan', 'dinamis' => 1, 'layer_filter' => null],
            createdAt: Carbon::create(2026, 1, 8, 9, 30), withSignatures: true);

        $this->make($admin, 'laporan_rs_excel', ExportStatus::Completed,
            ['tahun' => 2025, 'tampilan_periode' => 'semester', 'dinamis' => 2, 'layer_filter' => 'prioritas_rs'],
            createdAt: Carbon::create(2026, 1, 9, 10, 0));

        $this->make($admin, 'laporan_rs_pdf', ExportStatus::Signed,
            ['tahun' => 2026, 'tampilan_periode' => 'triwulan', 'dinamis' => 1, 'layer_filter' => 'prioritas_rs'],
            createdAt: Carbon::create(2026, 4, 6, 8, 15), withSignatures: 'partial');

        $this->make($admin, 'laporan_rs_pdf', ExportStatus::Ready,
            ['tahun' => 2026, 'tampilan_periode' => 'bulanan', 'dinamis' => 4, 'layer_filter' => null],
            createdAt: Carbon::create(2026, 5, 6, 7, 45));

        $this->make($admin, 'laporan_rs_excel', ExportStatus::Failed,
            ['tahun' => 2026, 'tampilan_periode' => 'triwulan', 'dinamis' => 1, 'layer_filter' => 'prioritas_unit'],
            createdAt: Carbon::create(2026, 5, 20, 14, 22));

        $this->make($admin, 'laporan_rs_pdf', ExportStatus::Processing,
            ['tahun' => 2026, 'tampilan_periode' => 'bulanan', 'dinamis' => 5, 'layer_filter' => null],
            createdAt: now()->subMinutes(3));

        $this->make($admin, 'laporan_rs_pdf', ExportStatus::Expired,
            ['tahun' => 2024, 'tampilan_periode' => 'tahunan', 'dinamis' => 1, 'layer_filter' => null],
            createdAt: Carbon::create(2025, 6, 1, 9, 0), expiresAt: Carbon::create(2025, 6, 8, 9, 0));

        // ── Laporan Unit (owner = manager unit) ─────────────────────
        foreach (['IGD', 'RANAP', 'LAB'] as $code) {
            $owner = $managers[$code];
            $unit  = $units[$code] ?? null;
            if (! $owner || ! $unit) {
                continue;
            }

            $this->make($owner, 'laporan_unit_pdf', ExportStatus::Completed,
                ['tahun' => 2025, 'tampilan_periode' => 'tahunan', 'dinamis' => 1, 'unit_id' => $unit->id],
                createdAt: Carbon::create(2026, 1, 12, 11, 0), withSignatures: true);

            $this->make($owner, 'laporan_unit_excel', ExportStatus::Ready,
                ['tahun' => 2026, 'tampilan_periode' => 'triwulan', 'dinamis' => 1, 'unit_id' => $unit->id],
                createdAt: Carbon::create(2026, 4, 7, 9, 20));
        }

        // Satu yang Superseded (digantikan versi baru)
        $this->make($managers['IGD'], 'laporan_unit_pdf', ExportStatus::Superseded,
            ['tahun' => 2025, 'tampilan_periode' => 'semester', 'dinamis' => 1, 'unit_id' => $units['IGD']->id ?? null],
            createdAt: Carbon::create(2025, 7, 10, 10, 0));
    }

    private function make(
        User $owner,
        string $type,
        ExportStatus $status,
        array $filters,
        Carbon $createdAt,
        bool|string $withSignatures = false,
        ?Carbon $expiresAt = null,
    ): void {
        $filters['demo'] = true;

        $hasFile = in_array($status, [ExportStatus::Ready, ExportStatus::Completed, ExportStatus::Signed], true);
        $ext     = str_contains($type, 'excel') ? 'xlsx' : 'pdf';

        $export = Export::create([
            'user_id'    => $owner->id,
            'type'       => $type,
            'status'     => $status,
            'filters'    => $filters,
            'file_path'  => null,
            'expires_at' => $expiresAt ?? $createdAt->copy()->addDays(7),
        ]);
        $export->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();

        if ($hasFile) {
            $path = "exports/demo/{$export->id}.{$ext}";
            Storage::disk('local')->put($path, $this->placeholder($ext, $export));
            $export->forceFill(['file_path' => $path])->save();
        }

        if ($withSignatures) {
            $this->makeSignatures($export, partial: $withSignatures === 'partial', signedAt: $createdAt);
        }
    }

    private function makeSignatures(Export $export, bool $partial, Carbon $signedAt): void
    {
        $admin     = User::where('username', 'admin')->first();
        $manajemen = User::where('username', 'manajemen')->first();

        ExportSignature::create([
            'export_id'     => $export->id,
            'user_id'       => $admin?->id,
            'slot'          => 'verifikasi',
            'label_jabatan' => 'Ketua Komite Mutu (PMKP)',
            'sort_order'    => 1,
            'signed_at'     => $signedAt->copy()->addHours(2),
            'signed_by_id'  => $admin?->id,
        ]);

        ExportSignature::create([
            'export_id'     => $export->id,
            'user_id'       => $manajemen?->id,
            'slot'          => 'mengetahui',
            'label_jabatan' => 'Direktur RS Prima Medika',
            'sort_order'    => 2,
            'signed_at'     => $partial ? null : $signedAt->copy()->addHours(5),
            'signed_by_id'  => $partial ? null : $manajemen?->id,
        ]);

        if (! $partial && $export->status === ExportStatus::Completed) {
            $signedPath = "exports/demo/{$export->id}-signed.pdf";
            Storage::disk('local')->put($signedPath, $this->placeholder('pdf', $export, signed: true));
            $export->forceFill(['signed_file_path' => $signedPath])->save();
        }
    }

    private function placeholder(string $ext, Export $export, bool $signed = false): string
    {
        $label = $export->getPeriodeLabel();
        $tag   = $signed ? ' (Bertanda Tangan)' : '';

        return "SIMUTU — Dokumen Demo {$ext}{$tag}\n"
            . "Tipe: {$export->type}\n"
            . "Periode: {$label}\n"
            . 'Dibuat untuk keperluan data contoh. Bukan dokumen final.';
    }
}
