<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Region;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Regions, listed on the POPs page. Never deleted: staff, POPs and customers belong to one. */
class RegionController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $region = Region::create($this->values($request));
        AuditLog::record(AuditAction::RegionCreated, $region, null, $region->only('name', 'code'));

        return $this->saved(__('Region :name added.', ['name' => $region->name]));
    }

    public function update(Request $request, Region $region): RedirectResponse
    {
        $before = $region->only('name', 'code');
        $region->update($this->values($request, $region));
        AuditLog::record(AuditAction::RegionUpdated, $region, $before, $region->only('name', 'code'));

        return $this->saved(__('Region :name saved.', ['name' => $region->name]));
    }

    /** @return array<string, string> */
    private function values(Request $request, ?Region $region = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        return $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('regions')->ignore($region)],
            'code' => ['required', 'regex:/^[A-Z]{2,10}$/', Rule::unique('regions')->ignore($region)],
        ], [
            'name.unique' => __('There is already a region with this name.'),
            'code.regex' => __('Use 2–10 letters, e.g. DHA.'),
            'code.unique' => __('Another region already uses this code.'),
        ]);
    }

    private function saved(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('admin.pops.index');
    }
}
