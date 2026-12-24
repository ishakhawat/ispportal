<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Settings\StoreCompanyLogo;
use App\Enums\SettingGroup;
use App\Http\Controllers\Controller;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

/** The logo is saved as soon as it is chosen, apart from the rest of the company form. */
class CompanyLogoController extends Controller
{
    public function __construct(private readonly Settings $settings) {}

    public function update(Request $request, StoreCompanyLogo $logos): RedirectResponse
    {
        $request->validate([
            // `image` checks the file's content, not its name; SVG is not accepted.
            'logo' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:min_width=32,min_height=32,max_width=4000,max_height=4000'],
        ]);

        return $this->save($logos->handle($request->file('logo'), $this->current()), __('Logo saved.'));
    }

    public function destroy(): RedirectResponse
    {
        if ($current = $this->current()) {
            Storage::disk('public')->delete($current);
        }

        return $this->save(null, __('Logo removed.'));
    }

    private function current(): ?string
    {
        return $this->settings->get(SettingGroup::Company)['logo_path'];
    }

    private function save(?string $path, string $message): RedirectResponse
    {
        $this->settings->put(SettingGroup::Company, ['logo_path' => $path]);

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('admin.settings.edit', SettingGroup::Company);
    }
}
