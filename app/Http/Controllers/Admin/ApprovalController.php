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
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ApprovalController extends Controller
{
    public function __construct(private Settings $settings) {}

    public function index(Request $request): Response
    {
        $actor = $this->actor($request);

        return Inertia::render('admin/approvals/Index', [
            'approvals' => Approval::visibleTo($actor)
                ->with(['requester:id,name', 'decider:id,name', 'subject' => fn (MorphTo $subject) => $subject->morphWith([Checkout::class => ['customer:id,name', 'invoice:id,number']])])
                // Waiting ones first, then the newest answers.
                ->orderByRaw('case status when ? then 0 else 1 end', [ApprovalStatus::Waiting->value])
                ->latest('id')
                ->paginate(25)
                ->through(fn (Approval $approval) => $this->row($approval, $actor)),
            'refundLimit' => Money::format(Checkout::REFUND_LIMIT, Currency::Bdt),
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
    private function row(Approval $approval, User $actor): array
    {
        $waiting = $approval->status === ApprovalStatus::Waiting;
        $mine = $approval->requested_by === $actor->id;

        return [
            'id' => $approval->id,
            'action' => $approval->action->label(),
            ...$this->describe($approval),
            'asked_by' => $approval->requester->name,
            'asked_at' => $approval->created_at->diffForHumans(),
            'status' => ['value' => $approval->status->value, 'label' => $approval->status->label(), 'tone' => $approval->status->tone()],
            'decided_by' => $approval->decider?->name,
            // The list holds only what the viewer manages, so these two rules are the whole ApprovalPolicy.
            'can_approve' => $waiting && ! $mine,
            'can_withdraw' => $waiting && $mine,
        ];
    }

    /**
     * What it is about, what changes, and what a yes does.
     *
     * @return array{subject: string, url: string, changes: list<array{label: string, from: string|null, to: string}>, effect: string}
     */
    private function describe(Approval $approval): array
    {
        $subject = $approval->subject;

        $money = fn (?int $amount) => $amount === null ? __('None') : Money::format($amount, $this->settings->currency());

        if ($approval->action === ApprovalAction::BulkMove) {
            return [
                'subject' => __(':count customers', ['count' => number_format($approval->after['customers'])]),
                'url' => route('admin.packages.edit', $subject),
                'changes' => [
                    ['label' => __('Package'), 'from' => $approval->before['package'], 'to' => $approval->after['package']],
                    ['label' => __('Price'), 'from' => $money($approval->before['price']), 'to' => $money($approval->after['price'])],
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
                    $changes[] = ['label' => $label, 'from' => $money($approval->before[$key] ?? null), 'to' => $money($approval->after[$key] ?? null)];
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
                    ApprovalAction::BulkSms => __('Each of them gets this SMS, between 9 am and 9 pm. It cannot be taken back.'),
                    default => __('They lose internet access within a few minutes. Paying a bill does not bring them back: staff restore them.'),
                },
            ];
        }

        return [
            'subject' => $subject->customer->name,
            'url' => route('admin.billing'),
            'changes' => [['label' => $subject->gateway->label(), 'from' => null, 'to' => Money::format($subject->amount, $subject->currency)]],
            'effect' => __('Staff may then send the money back in the merchant panel. This page moves no money.'),
        ];
    }

    private function answered(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user('web');
    }
}
