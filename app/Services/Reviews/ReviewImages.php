<?php

namespace App\Services\Reviews;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Redraws every uploaded picture before it is published. That drops anything
 * hidden in the file, including the place a phone photo was taken.
 */
class ReviewImages
{
    public const RULES = ['image', 'mimes:jpg,jpeg,png,webp', 'extensions:jpg,jpeg,png,webp', 'max:4096', 'dimensions:min_width=40,min_height=40,max_width=5000,max_height=5000'];

    public function screenshot(UploadedFile $file): string
    {
        return $this->store($file, 'reviews', 1600);
    }

    public function avatar(UploadedFile $file): string
    {
        return $this->store($file, 'review-avatars', 160, square: true);
    }

    private function store(UploadedFile $file, string $folder, int $max, bool $square = false): string
    {
        $source = @imagecreatefromstring((string) $file->get());

        if (! $source instanceof GdImage) {
            throw new RuntimeException('The picture could not be read.');
        }

        [$width, $height] = [imagesx($source), imagesy($source)];
        $side = min($width, $height);
        [$x, $y, $cutWidth, $cutHeight] = $square ? [intdiv($width - $side, 2), intdiv($height - $side, 2), $side, $side] : [0, 0, $width, $height];
        $scale = min(1, $max / max($cutWidth, $cutHeight));
        [$newWidth, $newHeight] = [max(1, (int) round($cutWidth * $scale)), max(1, (int) round($cutHeight * $scale))];

        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, 0, 0, $x, $y, $newWidth, $newHeight, $cutWidth, $cutHeight);

        ob_start();
        imagejpeg($canvas, null, 86);
        $path = $folder.'/'.Str::random(40).'.jpg';

        if (! Storage::disk('public')->put($path, (string) ob_get_clean())) {
            throw new RuntimeException('The picture could not be saved.');
        }

        return $path;
    }
}
