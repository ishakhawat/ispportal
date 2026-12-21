<?php

namespace App\Actions\Images;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class RedrawImage
{
    /**
     * Draws the upload onto a fresh canvas (scaled down to fit $maxSize) and returns
     * the new file's bytes, so nothing hidden in the original is ever kept.
     * PNG keeps transparency (logos); JPEG is smaller (photos, ID cards).
     *
     * @param  'png'|'jpeg'  $format
     */
    public function handle(UploadedFile $file, int $maxSize, string $field, string $format = 'png'): string
    {
        $image = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));

        if ($image === false) {
            throw ValidationException::withMessages([$field => __('This image could not be read. Try a PNG or JPEG.')]);
        }

        $scale = min(1, $maxSize / max(imagesx($image), imagesy($image)));
        $width = max(1, (int) round(imagesx($image) * $scale));
        $height = max(1, (int) round(imagesy($image) * $scale));

        $canvas = imagecreatetruecolor($width, $height);

        if ($format === 'png') {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            imagefill($canvas, 0, 0, (int) imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        } else {
            imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        }

        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        ob_start();
        $format === 'png' ? imagepng($canvas, null, 9) : imagejpeg($canvas, null, 85);

        return (string) ob_get_clean();
    }
}
