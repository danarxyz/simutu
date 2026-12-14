<?php

use App\Models\Indicator;
use App\Services\SatuanBukuService;
use Illuminate\Database\Migrations\Migration;

/**
 * Satuan yang diganti di kamus sebelum penyelarasan otomatis ada masih tertinggal
 * di buku. Sekali jalan saat deploy; buku arsip tidak disentuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        $service = app(SatuanBukuService::class);

        Indicator::query()->whereNull('draft_data')->orderBy('id')->get()
            ->each(fn (Indicator $indicator) => $service->selaraskan($indicator));
    }

    public function down(): void
    {
        // Snapshot lama tidak bisa dipulihkan dari sini; pakai backup pra-deploy.
    }
};
