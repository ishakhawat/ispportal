<?php

namespace App\Support;

use App\Enums\CustomerStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentGateway;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Pop;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * One calendar month in the company's time zone, for the customers the viewer may
 * see. Amounts are paisa. "Now" figures (active, unpaid, monthly value) are today's.
 *
 * shortcut: amounts are added up in the company currency; split them by
 * invoices.currency if the currency is ever changed after launch.
 */
final readonly class MonthlyReport
{
    private CarbonImmutable $from;

    private CarbonImmutable $to;

    /** @param CarbonImmutable $month the 1st, in the company's time zone */
    public function __construct(private User $viewer, private CarbonImmutable $month, private CarbonImmutable $today)
    {
        $this->from = $month->utc();
        $this->to = $month->addMonth()->utc();
    }

    /**
     * The POPs of the viewer's area, and any other where they sold a customer (resellers).
     *
     * @return Collection<int, Pop>
     */
    public function pops(): Collection
    {
        return Pop::query()
            ->whereIn('id', Pop::visibleTo($this->viewer)->select('id'))
            ->orWhereIn('id', Customer::visibleTo($this->viewer)->select('pop_id'))
            ->with('region:id,name')
            ->orderBy('name')
            ->get();
    }

    /**
     * Customers per POP: active now, joined and left in the month. "value" is what the
     * active ones pay a month: their packages and static IPs at list price.
     *
     * @return array<int, array{active: int, joined: int, left: int, value: int}> by POP id
     */
    public function customers(): array
    {
        $active = Customer::visibleTo($this->viewer)->where('customers.status', CustomerStatus::Active);
        $counts = [
            'active' => $this->perPop((clone $active)),
            'joined' => $this->perPop($this->inMonth(Customer::visibleTo($this->viewer), 'created_at')),
            'left' => $this->perPop($this->inMonth(Customer::visibleTo($this->viewer), 'closed_at')),
        ];
        $packages = (clone $active)->toBase()->join('packages', 'packages.id', '=', 'customers.package_id')
            ->groupBy('customers.pop_id')->selectRaw('customers.pop_id, sum(packages.price) as total')->pluck('total', 'pop_id');
        $ips = (clone $active)->toBase()->join('static_ips', 'static_ips.customer_id', '=', 'customers.id')
            ->groupBy('customers.pop_id')->selectRaw('customers.pop_id, sum(static_ips.price) as total')->pluck('total', 'pop_id');

        $rows = [];

        foreach ($this->pops()->modelKeys() as $pop) {
            $rows[$pop] = [
                'active' => $counts['active'][$pop] ?? 0,
                'joined' => $counts['joined'][$pop] ?? 0,
                'left' => $counts['left'][$pop] ?? 0,
                'value' => (int) ($packages[$pop] ?? 0) + (int) ($ips[$pop] ?? 0),
            ];
        }

        return $rows;
    }

    /**
     * Money per POP: bills issued in the month and how much of them is paid by now,
     * payments received in the month (for any bill), and everything unpaid now.
     *
     * @return array<int, array{billed: int, paid: int, collected: int, unpaid: int}> by POP id
     */
    public function money(): array
    {
        $billed = $this->sumPerPop($this->bills(), 'invoices', 'total');
        $paid = $this->sumPerPop($this->bills()->where('invoices.status', InvoiceStatus::Paid), 'invoices', 'total');
        $collected = $this->sumPerPop($this->payments(), 'payments', 'amount');
        $unpaid = $this->sumPerPop(Invoice::visibleTo($this->viewer)->where('invoices.status', InvoiceStatus::Unpaid), 'invoices', 'total');

        $rows = [];

        foreach ($this->pops()->modelKeys() as $pop) {
            $rows[$pop] = [
                'billed' => $billed[$pop] ?? 0,
                'paid' => $paid[$pop] ?? 0,
                'collected' => $collected[$pop] ?? 0,
                'unpaid' => $unpaid[$pop] ?? 0,
            ];
        }

        return $rows;
    }

    /**
     * Billed and collected in this month and the ones before it, oldest first.
     *
     * @return list<array{name: string, label: string, billed: int, collected: int}>
     */
    public function trend(int $months): array
    {
        return array_map(function (int $ago): array {
            $month = $this->month->subMonths($ago);
            $report = new self($this->viewer, $month, $this->today);

            return [
                'name' => $month->format('F Y'),
                'label' => $month->format('M'),
                'billed' => (int) $report->bills()->sum('total'),
                'collected' => (int) $report->payments()->sum('amount'),
            ];
        }, range($months - 1, 0));
    }

    /**
     * Billed and collected on each day of the month, up to today.
     *
     * @return list<array{name: string, label: string, billed: int, collected: int}>
     */
    public function days(): array
    {
        $billed = $this->sumPerDay($this->bills(), 'created_at', 'total');
        $collected = $this->collectedPerDay();

        return array_map(function (int $number) use ($billed, $collected): array {
            $day = $this->month->setDay($number);

            return [
                'name' => $day->format('j F Y'),
                'label' => $day->format('j M'),
                'billed' => $billed[$number] ?? 0,
                'collected' => $collected[$number] ?? 0,
            ];
        }, range(1, $this->month->isSameMonth($this->today) ? $this->today->day : $this->month->daysInMonth));
    }

    /** @return array<int, int> by day of the month; days without a payment are left out */
    public function collectedPerDay(): array
    {
        return $this->sumPerDay($this->payments(), 'paid_at', 'amount');
    }

    /** @return list<array{method: string, count: int, amount: int}> */
    public function methods(): array
    {
        return array_values($this->payments()->toBase()
            ->groupBy('method')->selectRaw('method, count(*) as total, sum(amount) as amount')->orderByDesc('amount')->get()
            ->map(fn (object $row) => [
                'method' => PaymentGateway::from($row->method)->label(),
                'count' => (int) $row->total,
                'amount' => (int) $row->amount,
            ])->all());
    }

    /**
     * Unpaid bills by how long they are overdue today.
     *
     * @return list<array{label: string, count: int, amount: int}>
     */
    public function ageing(): array
    {
        // [label, due before today - x days, due on or after today - y days]
        $bands = [['Not due yet', null, 0], ['1–30 days late', 0, 30], ['31–60 days late', 30, 60], ['61–90 days late', 60, 90], ['Over 90 days late', 90, null]];

        return array_map(function (array $band) {
            [$label, $after, $until] = $band;
            $bills = Invoice::visibleTo($this->viewer)
                ->where('status', InvoiceStatus::Unpaid)
                ->when($after !== null, fn (Builder $query) => $query->whereDate('due_at', '<', $this->today->subDays((int) $after)->toDateString()))
                ->when($until !== null, fn (Builder $query) => $query->whereDate('due_at', '>=', $this->today->subDays((int) $until)->toDateString()));

            return ['label' => $label, 'count' => (clone $bills)->count(), 'amount' => (int) $bills->sum('total')];
        }, $bands);
    }

    /** @return Builder<Invoice> bills issued in the month */
    public function bills(): Builder
    {
        return $this->inMonth(Invoice::visibleTo($this->viewer), 'created_at');
    }

    /** @return Builder<Payment> payments received in the month */
    public function payments(): Builder
    {
        return $this->inMonth(Payment::visibleTo($this->viewer), 'paid_at');
    }

    /** "2026-12", for file names. */
    public function name(): string
    {
        return $this->month->format('Y-m');
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function inMonth(Builder $query, string $column): Builder
    {
        $column = $query->qualifyColumn($column);

        return $query->where($column, '>=', $this->from)->where($column, '<', $this->to);
    }

    /**
     * @param  Builder<Customer>  $customers
     * @return array<int, int>
     */
    private function perPop(Builder $customers): array
    {
        return $customers->toBase()->groupBy('pop_id')->selectRaw('pop_id, count(*) as total')->pluck('total', 'pop_id')->map(fn ($total) => (int) $total)->all();
    }

    /**
     * The database adds up per minute and PHP puts each minute on its local day: SQL
     * has no time zones that work on every database, and some zones are 30 or 45
     * minutes off the hour.
     *
     * @param  Builder<Invoice>|Builder<Payment>  $query
     * @param  literal-string  $time
     * @param  literal-string  $column
     * @return array<int, int> by day of the month
     */
    private function sumPerDay(Builder $query, string $time, string $column): array
    {
        $days = [];
        $minutes = $query->toBase()->selectRaw("substr({$time}, 1, 16) as minute, sum({$column}) as total")
            ->groupByRaw("substr({$time}, 1, 16)")->pluck('total', 'minute');

        foreach ($minutes as $minute => $total) {
            $day = CarbonImmutable::parse($minute, 'UTC')->setTimezone($this->month->getTimezone())->day;
            $days[$day] = ($days[$day] ?? 0) + (int) $total;
        }

        return $days;
    }

    /**
     * @param  Builder<Invoice>|Builder<Payment>  $query
     * @param  literal-string  $table
     * @param  literal-string  $column
     * @return array<int, int>
     */
    private function sumPerPop(Builder $query, string $table, string $column): array
    {
        return $query->toBase()->join('customers', 'customers.id', '=', "{$table}.customer_id")
            ->groupBy('customers.pop_id')
            ->selectRaw("customers.pop_id, sum({$table}.{$column}) as total")
            ->pluck('total', 'pop_id')->map(fn ($total) => (int) $total)->all();
    }
}
