<?php

namespace Tests\Feature\Integrity;

use App\Enums\SettingKey;
use App\Filament\Admin\Pages\FiguraMutu;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Unggahan Kamus divalidasi aplikasi sampai 10 MB, tapi batas itu tidak pernah
 * tercapai kalau PHP atau nginx menolaknya lebih dulu: PHP membuang berkasnya
 * sebelum Laravel melihatnya dan nginx membalas 413, keduanya tanpa pesan yang
 * sampai ke layar. Gejalanya "upload tidak jalan" tanpa petunjuk apa pun.
 */
class UploadLimitsTest extends TestCase
{
    use RefreshDatabase;

    public function test_php_accepts_uploads_larger_than_the_kamus_limit(): void
    {
        $ini = (string) file_get_contents(base_path('Dockerfile'));

        $this->assertMatchesRegularExpression(
            '/upload_max_filesize=(1[2-9]|[2-9]\d)M/',
            $ini,
            'upload_max_filesize harus melebihi batas 10 MB yang divalidasi aplikasi untuk dokumen Kamus.'
        );
        $this->assertMatchesRegularExpression(
            '/post_max_size=(1[3-9]|[2-9]\d)M/',
            $ini,
            'post_max_size harus lebih besar dari upload_max_filesize agar berkas 10 MB beserta field lain tetap lolos.'
        );
    }

    public function test_nginx_accepts_uploads_larger_than_the_kamus_limit(): void
    {
        $conf = (string) file_get_contents(base_path('docker/nginx/default.conf'));

        $this->assertMatchesRegularExpression(
            '/client_max_body_size\s+(1[2-9]|[2-9]\d)M;/',
            $conf,
            'client_max_body_size harus melebihi 10 MB, kalau tidak nginx membalas 413 sebelum PHP dijalankan.'
        );
    }

    /**
     * Background Figura disimpan di disk privat. Disk "public" butuh symlink
     * public/storage yang tidak ada di image produksi, sehingga pratinjaunya
     * memuat gambar rusak sementara PDF-nya tetap benar.
     */
    public function test_figura_background_is_read_from_the_private_disk(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('figura-mutu/bg.png', 'PNGDATA');

        Setting::create([
            'key' => SettingKey::FiguraMutuBg->value,
            'value' => 'figura-mutu/bg.png',
            'description' => 'Background image untuk Figura Mutu PDF',
        ]);

        $uri = FiguraMutu::backgroundDataUri();

        $this->assertNotNull($uri);
        $this->assertStringContainsString(base64_encode('PNGDATA'), $uri);
    }

    public function test_figura_background_is_null_when_file_is_missing(): void
    {
        Storage::fake('local');

        Setting::create([
            'key' => SettingKey::FiguraMutuBg->value,
            'value' => 'figura-mutu/hilang.png',
            'description' => 'Background image untuk Figura Mutu PDF',
        ]);

        $this->assertNull(FiguraMutu::backgroundDataUri());
    }
}
