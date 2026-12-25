<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Approvals\DecideApproval;
use App\Actions\Customers\ChangeManyCustomers;
use App\Enums\ApprovalAction;
use App\Enums\ApprovalStatus;
use App\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Models\Checkout;
use App\Models\Package;
use App\Models\User;
use App\Support\Money;
use App\Support\Settings;
use DateTimeZone;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ApprovalController extends Controller
{
    public function index(Request $request, Settings $settings): Response
    {
        $actor = $this->actor($request);
        $answers = [ApprovalStatus::Approved, ApprovalStatus::Declined, ApprovalStatus::Withdrawn];
        $status = $request->validate(['status' => ['nullable', Rule::enum(ApprovalStatus::class)->only($answers)]])['status'] ?? null;
        $row = fn (Approval $approval) => $this->row($approval, $actor, $settings->currency(), $settings->now()->getTimezone());
        $list = fn () => Approval::visibleTo($actor)
            ->with(['requester:id,name', 'decider:id,name', 'subject' => fn (MorphTo $subject) => $subject->morphWith([Checkout::class => ['customer:id,name']])]);

        return Inertia::render('admin/approvals/Index', [
            // The ones this person can answer first, then who waits longest.
            'waiting' => $list()->where('status', ApprovalStatus::Waiting)
                ->orderByRaw('case when requested_by = ? then 1 else 0 end', [$actor->id])
                ->oldest('id')
                ->paginate(20, pageName: 'waiting')->withQueryString()->through($row),
            'toAnswer' => Approval::visibleTo($actor)->where('status', ApprovalStatus::Waiting)->where('requested_by', '!=', $actor->id)->count(),
            'answered' => $list()->whereIn('status', $status ? [$status] : $answers)
                ->latest('decided_at')->latest('id')
                ->paginate(20)->withQueryString()->through($row),
            'status' => $status ?? 'all',
            'refundLimit' => Money::short(Checkout::REFUND_LIMIT, Currency::Bdt),
            'bulkLimit' => ChangeManyCustomers::WITHOUT_APPROVAL,
        ]);
    }

    public function approve(Request $request, Approval $approval, DecideApproval $decide): RedirectResponse
    {
        $decide->handle($approval, $this->actor($request), approve: true);

        return $this->answered(__('Approved.'));
    }

    public function decline(Request $request, Approval $approval, DecideApproval $decide): RedirectResponse
    {
        $status = $decide->handle($approval, $this->actor($request), approve: false)->status;

        return $this->answered($status === ApprovalStatus::Withdrawn ? __('Request withdrawn.') : __('Request declined.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Approval $approval, User $actor, Currency $currency, DateTimeZone $timezone): array
    {
        $waiting = $approval->status === ApprovalStatus::Waiting;
        $mine = $approval->requested_by === $actor->id;

        return [
            'id' => $approval->id,
            'kind' => $approval->action->value,
            'action' => $approval->action->label(),
            ...$this->describe($approval, $currency),
            'asked_by' => $approval->requester->name,
            'asked_at' => $approval->created_at->diffForHumans(),
            'status' => ['value' => $approval->status->value, 'label' => $approval->status->label(), 'tone' => $approval->status->tone()],
            'decided_by' => $approval->decided_by === $actor->id ? __('You') : $approval->decider?->name,
            'decided_at' => $approval->decided_at?->timezone($timezone)->format('j M Y'),
            // The list holds only what the viewer manages, so these two rules are the whole ApprovalPolicy.
            'can_approve' => $waiting && ! $mine,
            'can_withdraw' => $waiting && $mine,
        ];
    }

    /**
     * What it is about, what changes, and what a yes does.
     *
     * @return array{subject: string, url: string, changes: list<array{label: string, from: string|null, to: string, note?: string|null}>, effect: string}
     */
    private function describe(Approval $approval, Currency $currency): array
    {
        $subject = $approval->subject;

        $money = fn (?int $amount) => $amount === null ? __('None') : Money::short($amount, $currency);

        if ($approval->action === ApprovalAction::BulkMove) {
            return [
                'subject' => __(':count customers', ['count' => number_format($approval->after['customers'])]),
                'url' => route('admin.packages.edit', $subject),
                'changes' => [
                    ['label' => __('Package'), 'from' => $approval->before['package'], 'to' => $approval->after['package']],
                    ['label' => __('Price'), 'from' => $money($approval->before['price']), 'to' => $money($approval->after['price']), 'note' => $this->difference($approval->before['price'], $approval->after['price'], $currency)],
                    ['label' => __('POPs'), 'from' => null, 'to' => $approval->after['pops']],
                    ['label' => __('Reason'), 'from' => null, 'to' => $approval->after['reason']],
                ],
                'effect' => __('Their speed changes within a few minutes and their price on the next bill. Moving them back is another request.'),
            ];
        }

        if ($subject instanceof Package) {
            $changes = [];

            foreach (['price' => __('Price'), 'reseller_price' => __('Reseller price')] as $key => $label) {
                if (($approval->before[$key] ?? null) !== ($approval->after[$key] ?? null)) {
                    [$from, $to] = [$approval->before[$key] ?? null, $approval->after[$key] ?? null];
                    $changes[] = ['label' => $label, 'from' => $money($from), 'to' => $money($to), 'note' => $this->difference($from, $to, $currency)];
                }
            }

            return [
                'subject' => $subject->name,
                'url' => route('admin.packages.edit', $subject),
                'changes' => $changes,
                'effect' => __('The new price starts now and is on the next bill of every customer on this package.'),
            ];
        }

        if ($subject instanceof User) {
            return [
                'subject' => __(':count customers', ['count' => number_format($approval->after['customers'])]),
                'url' => route('admin.customers.index'),
                'changes' => [
                    ['label' => __('POPs'), 'from' => null, 'to' => $approval->after['pops']],
                    isset($approval->after['message'])
                        ? ['label' => __('Message'), 'from' => null, 'to' => $approval->after['message']]
                        : ['label' => __('Reason'), 'from' => null, 'to' => $approval->after['reason']],
                ],
                'effect' => match ($approval->action) {
                    ApprovalAction::BulkRestore => __('They get internet access back within a few minutes.'),
                    ApprovalAction::BulkSms => __('Each of them gets this SMS, between 9 AM and 9 PM. It cannot be taken back.'),
                    default => __('They lose internet access within a few minutes. Paying a bill does not bring them back: staff restore them.'),
                },
            ];
        }

        return [
            'subject' => $subject->customer->name,
            'url' => route('admin.billing'),
            'changes' => [['label' => __('Amount'), 'from' => null, 'to' => Money::short($subject->amount, $subject->currency), 'note' => __('paid with :method', ['method' => $subject->gateway->label()])]],
            'effect' => __('Staff may then send the money back in the merchant panel. This page moves no money.'),
        ];
    }

    /** "৳100 more a month", or null when there is nothing to compare. */
    private function difference(?int $from, ?int $to, Currency $currency): ?string
    {
        if ($from === null || $to === null || $from === $to) {
            return null;
        }

        return __($to > $from ? ':amount more a month' : ':amount less a month', ['amount' => Money::short(abs($to - $from), $currency)]);
    }

    private function answered(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
