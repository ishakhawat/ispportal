<?php

namespace App\Actions\Settings;

use App\Actions\Images\RedrawImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class StoreCompanyLogo
{
    public function __construct(private RedrawImage $redraw) {}

    /**
     * Saves the logo as a fresh PNG (at most 512 px) on the public disk, then
     * removes the previous one.
     */
    public function handle(UploadedFile $file, ?string $previous): string
    {
        $path = 'branding/'.Str::random(40).'.png';
        Storage::disk('public')->put($path, $this->redraw->handle($file, 512, 'logo'));

        if ($previous) {
            Storage::disk('public')->delete($previous);
        }

        return $path;
    }
}
