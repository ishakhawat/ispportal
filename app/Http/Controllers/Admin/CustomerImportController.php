<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Customers\ImportCustomers;
use App\Enums\CustomerStatus;
use App\Enums\PackageStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ImportCsvRequest;
use App\Http\Requests\Admin\ImportRouterRequest;
use App\Models\Package;
use App\Models\Pop;
use App\Models\Router;
use App\Models\User;
use App\Network\Drivers;
use App\Network\RouterError;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Bringing existing customers in: from a spreadsheet, or from a MikroTik's own
 * PPP logins. Both go through ImportCustomers.
 */
class CustomerImportController extends Controller
{
    public function show(Request $request, Drivers $drivers): Response
    {
        /** @var User $actor */
        $actor = $request->user('web');
        // A router's logins are the company's, so reading them takes the network permission too.
        $routers = Router::visibleTo($actor)->when($actor->cannot('view-network'), fn ($query) => $query->whereRaw('1 = 0'));
        $router = $request->filled('router') ? (clone $routers)->findOrFail($request->integer('router')) : null;

        return Inertia::render('admin/customers/Import', [
            'pops' => Pop::options($actor),
            'packages' => Package::query()->where('status', '!=', PackageStatus::Archived)->orderBy('download_kbps')->orderBy('name')->get()
                ->map(fn (Package $package) => ['value' => (string) $package->id, 'label' => $package->name]),
            'statuses' => array_slice(CustomerStatus::options(), 0, 2),
            'routers' => $routers->with('pop:id,name')->orderBy('name')->get()
                ->map(fn (Router $router) => ['value' => (string) $router->id, 'label' => "{$router->name} · {$router->pop->name}"]),
            'router' => $router ? $this->profiles($router, $drivers) : null,
            'maxRows' => ImportCsvRequest::MAX_ROWS,
        ]);
    }

    /** A CSV with the headings the import reads, and one example row. */
    public function template(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');

            if ($out !== false) {
                fputcsv($out, ['name', 'phone', 'email', 'address', 'username', 'password', 'mac', 'nid', 'package', 'connection_type', 'status', 'paid_until'], escape: '');
                fputcsv($out, ['Rahim Uddin', '01711000000', 'rahim@example.com', 'House 12, Road 5, Mirpur 10', 'rahim', 'change-me-1', '', '', '', 'pppoe', 'active', ''], escape: '');
                fclose($out);
            }
        }, 'customers-import.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function csv(ImportCsvRequest $request, ImportCustomers $import): RedirectResponse
    {
        return $this->reported($import->handle($request->rows(), $this->actor($request), $request->boolean('check_only')));
    }

    public function router(ImportRouterRequest $request, Router $router, ImportCustomers $import, Drivers $drivers): RedirectResponse
    {
        abort_unless(Router::visibleTo($this->actor($request))->whereKey($router->id)->exists(), 403);

        try {
            $secrets = $drivers->for($router)->secrets($router);
        } catch (RouterError $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back();
        }

        return $this->reported($import->handle($request->rows($router, $secrets), $this->actor($request), $request->boolean('check_only')));
    }

    /**
     * The router's PPP profiles with how many logins use each, so staff can match them to packages.
     *
     * @return array<string, mixed>
     */
    private function profiles(Router $router, Drivers $drivers): array
    {
        try {
            $secrets = $drivers->for($router)->secrets($router);
        } catch (RouterError $e) {
            return ['id' => $router->id, 'name' => $router->name, 'error' => $e->getMessage(), 'profiles' => [], 'logins' => 0];
        }

        $counts = array_count_values(array_column($secrets, 'profile'));
        ksort($counts);

        return [
            'id' => $router->id,
            'name' => $router->name,
            'error' => null,
            'profiles' => array_map(fn (string $name, int $count) => ['name' => $name, 'logins' => $count], array_keys($counts), $counts),
            'logins' => count($secrets),
            'hidden_passwords' => count(array_filter($secrets, fn (array $secret) => $secret['password'] === '')),
        ];
    }

    /**
     * @param  array{created: int, skipped: int, failed: int, rows: list<array{line: int, name: string, errors: list<string>}>, checked: bool}  $report
     */
    private function reported(array $report): RedirectResponse
    {
        Inertia::flash('import_report', $report);

        return back();
    }
}
