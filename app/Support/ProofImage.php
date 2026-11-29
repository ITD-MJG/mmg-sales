<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

class ProofImage
{
    /**
     * Re-encodes a stored image as WebP and downscales it so proof-of-delivery
     * screenshots stay small. Returns the new path; the original is removed.
     */
    public static function webp(string $path, string $disk = 'public', int $maxWidth = 1600, int $quality = 80): string
    {
        $storage = Storage::disk($disk);
        $image = @imagecreatefromstring((string) file_get_contents($storage->path($path)));

        if (! $image) {
            return $path;
        }

        imagepalettetotruecolor($image);
        imagealphablending($image, true);
        imagesavealpha($image, true);

        $width = imagesx($image);
        $height = imagesy($image);

        if ($width > $maxWidth) {
            $image = imagescale($image, $maxWidth, (int) round($height * $maxWidth / $width));
        }

        $target = preg_replace('/\.[^.]+$/', '', $path).'.webp';
        imagewebp($image, $storage->path($target), $quality);

        if ($target !== $path) {
            $storage->delete($path);
        }

        return $target;
    }
}
