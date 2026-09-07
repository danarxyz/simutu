<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

#[FailOnTimeout]
class ProcessSignatureImageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 30;

    public int $tries = 3;

    public function __construct(private int $userId) {}

    public function handle(): void
    {
        $user = User::find($this->userId);

        if (! $user?->signature_path) {
            return;
        }

        $path = storage_path('app/private/'.$user->signature_path);

        if (! file_exists($path)) {
            return;
        }

        $pngPath = preg_replace('/\.[^.]+$/', '.png', $path);

        if (extension_loaded('imagick')) {
            $this->processWithImagick($path, $pngPath);
        } else {
            $this->processWithGd($path, $pngPath);
        }

        if ($pngPath !== $path) {
            @unlink($path);
            $user->updateQuietly([
                'signature_path' => str_replace(storage_path('app/private/'), '', $pngPath),
            ]);
        }
    }

    private function processWithImagick(string $src, string $dst): void
    {
        $imagick = new \Imagick($src);
        $imagick->setImageColorspace(\Imagick::COLORSPACE_SRGB);
        $imagick->setImageAlphaChannel(\Imagick::ALPHACHANNEL_SET);

        // fuzz 20% — handles off-white/scanner noise, yellowed paper
        $fuzz = 0.20 * $imagick->getQuantumRange()['quantumRangeLong'];
        $imagick->transparentPaintImage('#ffffff', 0, $fuzz, false);

        // Crop to tight bounding box — removes empty margins so signature fills PDF slot properly
        $imagick->trimImage(0);
        $imagick->resetImagePage('');

        $imagick->setImageFormat('png');
        $imagick->writeImage($dst);
        $imagick->clear();
    }

    private function processWithGd(string $src, string $dst): void
    {
        $mime = mime_content_type($src);

        $img = match ($mime) {
            'image/png' => imagecreatefrompng($src),
            'image/jpeg', 'image/jpg' => imagecreatefromjpeg($src),
            'image/gif' => imagecreatefromgif($src),
            'image/webp' => imagecreatefromwebp($src),
            default => null,
        };

        if (! $img) {
            return;
        }

        $w = imagesx($img);
        $h = imagesy($img);
        $out = imagecreatetruecolor($w, $h);

        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagealphablending($out, true);
        imagecopy($out, $img, 0, 0, 0, 0, $w, $h);

        $this->gdFloodFillTransparent($out, $w, $h);

        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagepng($out, $dst);
    }

    /**
     * BFS flood-fill from 4 corners; near-white pixels (≥230 RGB) → transparent.
     * Preserves enclosed white areas (e.g. inside letters O, P, B).
     */
    private function gdFloodFillTransparent(\GdImage $img, int $w, int $h): void
    {
        $threshold = 230;
        $visited = [];
        $corners = [[0, 0], [$w - 1, 0], [0, $h - 1], [$w - 1, $h - 1]];

        foreach ($corners as [$sx, $sy]) {
            $rgb = imagecolorat($img, $sx, $sy);
            if ((($rgb >> 16) & 0xFF) < $threshold) {
                continue;
            }
            if ((($rgb >> 8) & 0xFF) < $threshold) {
                continue;
            }
            if (($rgb & 0xFF) < $threshold) {
                continue;
            }

            $queue = [[$sx, $sy]];

            while (! empty($queue)) {
                [$x, $y] = array_pop($queue);

                if ($x < 0 || $x >= $w || $y < 0 || $y >= $h) {
                    continue;
                }

                $key = "$x,$y";
                if (isset($visited[$key])) {
                    continue;
                }
                $visited[$key] = true;

                $rgb = imagecolorat($img, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $a = ($rgb >> 24) & 0x7F;

                if ($a > 0 || $r < $threshold || $g < $threshold || $b < $threshold) {
                    continue;
                }

                imagesetpixel($img, $x, $y, imagecolorallocatealpha($img, 0, 0, 0, 127));

                $queue[] = [$x + 1, $y];
                $queue[] = [$x - 1, $y];
                $queue[] = [$x, $y + 1];
                $queue[] = [$x, $y - 1];
            }
        }
    }
}
