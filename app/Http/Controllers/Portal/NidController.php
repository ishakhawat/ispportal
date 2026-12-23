<?php

namespace App\Http\Controllers\Portal;

use App\Actions\Customers\SubmitNid;
use App\Enums\KycDocument;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\SubmitNidRequest;
use App\Models\Customer;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** The customer sends their NID. What they sent is never shown back: someone else may hold their phone. */
class NidController extends Controller
{
    public function show(#[CurrentUser('customer')] Customer $customer): Response
    {
        return Inertia::render('portal/Nid', [
            'state' => match (true) {
                $customer->kyc_verified_at !== null => 'checked',
                $customer->nid && $customer->nid_front && $customer->nid_back => 'waiting',
                default => 'missing',
            },
            'hasNumber' => (bool) $customer->nid,
            'documents' => array_map(fn (KycDocument $document) => [
                'key' => $document->value,
                'label' => match ($document) {
                    KycDocument::NidFront => __('NID front'),
                    KycDocument::NidBack => __('NID back'),
                    KycDocument::Photo => __('Your photo (optional)'),
                },
                'url' => null,
            ], KycDocument::cases()),
        ]);
    }

    public function store(SubmitNidRequest $request, #[CurrentUser('customer')] Customer $customer, SubmitNid $submit): RedirectResponse
    {
        $submit->handle($customer, $request->validated('nid'), $request->documents());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Thank you. We will check it soon.')]);

        return to_route('portal.nid');
    }
}
