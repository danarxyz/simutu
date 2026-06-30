<?php

namespace Tests\Feature\Livewire;

use App\Livewire\PemetaanMatrix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PemetaanMatrixTest extends TestCase
{
    use RefreshDatabase;

    public function test_bust_book_cache_clears_semua_key_aktif(): void
    {
        $bookId = 99;
        $layers = array_keys(PemetaanMatrix::$layers);

        // Set semua key yang seharusnya di-clear
        foreach ($layers as $layer) {
            Cache::put("matrix_book_{$bookId}_mapped_set_{$layer}", ['x'], 3600);
        }
        Cache::put("matrix_book_{$bookId}_layer_counts", ['y'], 3600);

        PemetaanMatrix::bustBookCache($bookId);

        foreach ($layers as $layer) {
            $this->assertNull(
                Cache::get("matrix_book_{$bookId}_mapped_set_{$layer}"),
                "Key mapped_set_{$layer} harus null setelah bustBookCache"
            );
        }
        $this->assertNull(
            Cache::get("matrix_book_{$bookId}_layer_counts"),
            'Key layer_counts harus null setelah bustBookCache'
        );
    }

    public function test_bust_book_cache_tidak_forget_key_layer_yang_tidak_ada(): void
    {
        // Key ini tidak pernah di-set — pastikan bust tidak error
        $bookId = 88;
        $this->expectNotToPerformAssertions();
        PemetaanMatrix::bustBookCache($bookId);
    }
}
