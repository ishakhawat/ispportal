<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Pop;
use App\Models\User;
use App\Support\BillingCalendar;
use App\Support\Money;
use App\Support\MonthlyReport;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Monthly figures for managers. Customer counts need "view" on Reports; amounts and
 * the downloads with customer names need "view" on Invoices & payments as well.
 */
class ReportController extends Controller
{
    private const MONTHS = 12;

    public function __construct(private Settings $settings, private BillingCalendar $calendar) {}

    public function index(Request $request): Response
    {
        $months = $this->months();
        $month = $request->validate(['month' => ['nullable', Rule::in(array_keys($months))]])['month'] ?? array_key_first($months);
        $report = $this->report($request, $month);

        $customers = $report->customers();
        $money = Gate::allows('view-billing') ? $report->money() : null;
        $sum = fn (array $rows, string $key): int => array_sum(array_column($rows, $key));
        $active = $sum($customers, 'active');

        return Inertia::render('admin/Reports', [
            'month' => $month,
            'months' => array_map(fn (string $value, string $label) => compact('value', 'label'), array_keys($months), $months),
            'totals' => [
                'active' => $active,
                'joined' => $sum($customers, 'joined'),
                'left' => $sum($customers, 'left'),
            ],
            'money' => $money === null ? null : [
                'billed' => $this->format($sum($money, 'billed')),
                'collected' => $this->format($sum($money, 'collected')),
                'unpaid' => $this->format($sum($money, 'unpaid')),
                'paid_percent' => $this->percent($sum($money, 'paid'), $sum($money, 'billed')),
                'monthly_value' => $this->format($sum($customers, 'value')),
                'average' => $this->format($active === 0 ? 0 : intdiv($sum($customers, 'value'), $active)),
                'methods' => array_map(fn (array $row) => [...$row, 'amount' => $this->format($row['amount'])], $report->methods()),
                'ageing' => array_map(fn (array $row) => [...$row, 'amount' => $this->format($row['amount'])], $report->ageing()),
            ],
            'pops' => $report->pops()->map(fn (Pop $pop) => [
                'id' => $pop->id,
                'name' => $pop->name,
                'region' => $pop->region->name,
                'active' => $customers[$pop->id]['active'],
                'joined' => $customers[$pop->id]['joined'],
                'left' => $customers[$pop->id]['left'],
                'money' => $money === null ? null : [
                    'billed' => $this->format($money[$pop->id]['billed']),
                    'paid_percent' => $this->percent($money[$pop->id]['paid'], $money[$pop->id]['billed']),
                    'collected' => $this->format($money[$pop->id]['collected']),
                    'unpaid' => $this->format($money[$pop->id]['unpaid']),
                ],
            ]),
        ]);
    }

    /** Every bill issued in the month with its VAT, for the accountant and the VAT return. */
    public function bills(Request $request, string $month): StreamedResponse
    {
        $report = $this->report($request, $month);
        $timezone = $this->calendar->today()->getTimezone();

        return $this->csv("bills-{$report->name()}.csv",
            ['Bill', 'Issued', 'Customer ID', 'Customer', 'From', 'To', 'Before VAT', 'VAT', 'Total', 'Currency', 'Status'],
            $report->bills()->with('customer:id,code,name')->lazyById(500)->map(fn (Invoice $invoice) => [
                $invoice->number,
                $invoice->created_at->timezone($timezone)->toDateString(),
                $invoice->customer->code,
                $invoice->customer->name,
                $invoice->period_start->toDateString(),
                $invoice->period_end->subDay()->toDateString(),
                Money::toDecimal($invoice->subtotal),
                Money::toDecimal($invoice->vat),
                Money::toDecimal($invoice->total),
                $invoice->currency->value,
                $invoice->status->label(),
            ]));
    }

    /** Every payment received in the month, to match with the gateways' and the bank's statements. */
    public function payments(Request $request, string $month): StreamedResponse
    {
        $report = $this->report($request, $month);
        $timezone = $this->calendar->today()->getTimezone();

        return $this->csv("payments-{$report->name()}.csv",
            ['Received', 'Bill', 'Customer ID', 'Customer', 'Method', 'Amount', 'Currency', 'Transaction ID', 'Reference', 'Taken by'],
            $report->payments()->with(['customer:id,code,name', 'invoice:id,number,currency', 'receiver:id,name'])->lazyById(500)->map(fn (Payment $payment) => [
                $payment->paid_at->timezone($timezone)->format('Y-m-d H:i'),
                $payment->invoice->number,
                $payment->customer->code,
                $payment->customer->name,
                $payment->method->label(),
                Money::toDecimal($payment->amount),
                $payment->invoice->currency->value,
                $payment->gateway_txn_id,
                $payment->reference,
                $payment->receiver?->name,
            ]));
    }

    /**
     * @param  list<string>  $header
     * @param  iterable<list<string|null>>  $rows
     */
    private function csv(string $name, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fwrite($out, "\u{FEFF}"); // Excel reads Bangla names as UTF-8 only with this mark
            fputcsv($out, $header, escape: '');

            foreach ($rows as $row) {
                // A name like "=HYPERLINK(…)" would run as a formula in Excel.
                fputcsv($out, array_map(fn (?string $value) => preg_match('/^[=+\-@\t\r]/', (string) $value) ? "'{$value}" : $value, $row), escape: '');
            }

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function report(Request $request, string $month): MonthlyReport
    {
        abort_unless(array_key_exists($month, $this->months()), 404);
        /** @var User $actor */
        $actor = $request->user('web');
        $today = $this->calendar->today();

        return new MonthlyReport($actor, CarbonImmutable::parse("{$month}-01", $today->getTimezone()), $today);
    }

    /** @return non-empty-array<string, string> "2026-12" => "December 2026", newest first */
    private function months(): array
    {
        $first = $this->calendar->today()->startOfMonth();
        $months = [];

        for ($ago = 0; $ago < self::MONTHS; $ago++) {
            $months[$first->subMonths($ago)->format('Y-m')] = $first->subMonths($ago)->format('F Y');
        }

        return $months;
    }

    private function percent(int $part, int $whole): ?int
    {
        return $whole === 0 ? null : intdiv($part * 100, $whole);
    }

    private function format(int $amount): string
    {
        return Money::format($amount, $this->settings->currency());
    }
}
