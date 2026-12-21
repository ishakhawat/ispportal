<?php

namespace App\Actions\Customers;

use App\Actions\Images\RedrawImage;
use App\Enums\KycDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * KYC images are redrawn (nothing hidden survives), encrypted with the app key and
 * kept on the private disk, so a copied disk or backup shows no ID cards.
 */
class StoreKycDocument
{
    private const MAX_SIZE = 1600;

    public function __construct(private RedrawImage $redraw) {}

    /** Stores a new file; the caller deletes the old one once its change is saved. */
    public function handle(UploadedFile $file, KycDocument $document): string
    {
        $jpeg = $this->redraw->handle($file, self::MAX_SIZE, $document->value, 'jpeg');

        $path = 'kyc/'.Str::random(40).'.enc';
        Storage::disk('local')->put($path, Crypt::encryptString($jpeg));

        return $path;
    }

    public function delete(string $path): void
    {
        Storage::disk('local')->delete($path);
    }

    /** The decrypted JPEG bytes of a stored document. */
    public function read(string $path): string
    {
        return Crypt::decryptString((string) Storage::disk('local')->get($path));
    }
}
