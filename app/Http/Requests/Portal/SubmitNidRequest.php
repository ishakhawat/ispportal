<?php

namespace App\Http\Requests\Portal;

use App\Enums\KycDocument;
use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

/** What is still missing is required; the rest may be sent again. */
class SubmitNidRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['nid' => preg_replace('/\s/', '', (string) $this->input('nid')) ?: null]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Customer $customer */
        $customer = $this->user('customer');
        $image = File::image()->types(['jpg', 'jpeg', 'png', 'webp'])->max(5 * 1024);

        return [
            'nid' => [Rule::requiredIf(! $customer->nid), 'nullable', 'regex:/^(\d{10}|\d{13}|\d{17})$/'],
            KycDocument::NidFront->value => [Rule::requiredIf(! $customer->nid_front), 'nullable', $image],
            KycDocument::NidBack->value => [Rule::requiredIf(! $customer->nid_back), 'nullable', $image],
            KycDocument::Photo->value => ['nullable', $image],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $picture = __('Add a clear picture: JPEG, PNG or WebP, up to 5 MB.');

        return [
            'nid.*' => __('An NID number has 10, 13 or 17 digits.'),
            ...array_fill_keys(array_map(fn (KycDocument $document) => $document->value, KycDocument::cases()), $picture),
        ];
    }

    /** @return array<string, UploadedFile> by column */
    public function documents(): array
    {
        return array_filter(array_intersect_key($this->allFiles(), array_flip(array_column(KycDocument::cases(), 'value'))), fn ($file) => $file instanceof UploadedFile);
    }
}
