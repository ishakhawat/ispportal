<?php

namespace App\Actions\Settings;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StoreCompanyLogo
{
    private const MAX_SIZE = 512;

    /**
     * Redraws the upload as a fresh PNG (at most 512 px), so nothing hidden in the
     * original file is ever served, then removes the previous logo.
     */
    public function handle(UploadedFile $file, ?string $previous): string
    {
        $image = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));

        if ($image === false) {
            throw ValidationException::withMessages(['logo' => __('This image could not be read. Try a PNG or JPEG.')]);
        }

        $scale = min(1, self::MAX_SIZE / max(imagesx($image), imagesy($image)));
        $width = max(1, (int) round(imagesx($image) * $scale));
        $height = max(1, (int) round(imagesy($image) * $scale));

        $canvas = imagecreatetruecolor($width, $height);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, (int) imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        ob_start();
        imagepng($canvas, null, 9);
        $png = (string) ob_get_clean();

        $path = 'branding/'.Str::random(40).'.png';
        Storage::disk('public')->put($path, $png);

        if ($previous) {
            Storage::disk('public')->delete($previous);
        }

        return $path;
    }
}
