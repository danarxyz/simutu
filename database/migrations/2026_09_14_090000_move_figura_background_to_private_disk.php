<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The Figura background used to be written to the "public" disk, which serves
 * files through a public/storage symlink that does not exist in the production
 * image. The upload succeeded but the preview rendered as a broken image, so it
 * looked like the file had never been saved.
 *
 * This copies the existing background to the private disk that the code now
 * reads from. It deliberately never deletes the original: the file is user
 * uploaded content, and leaving one stray copy behind costs a few megabytes,
 * whereas a failed copy followed by a delete loses it for good.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->copy(Storage::disk('public'), Storage::disk('local'));
    }

    public function down(): void
    {
        $this->copy(Storage::disk('local'), Storage::disk('public'));
    }

    private function copy($from, $to): void
    {
        $path = DB::table('settings')->where('key', 'figura_mutu_bg')->value('value');

        if (! $path || ! $from->exists($path) || $to->exists($path)) {
            return;
        }

        $contents = $from->get($path);

        if ($contents === null || $contents === '') {
            return;
        }

        $to->put($path, $contents);
    }
};
