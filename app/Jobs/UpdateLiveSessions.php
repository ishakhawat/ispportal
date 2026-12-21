<?php

namespace App\Jobs;

use App\Models\Router;
use App\Network\RadiusClient;
use App\Network\RadiusReply;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Applies a login change to sessions that are online now: a new speed by CoA,
 * or (with no rate) a Disconnect. Customers who are offline get the change from
 * radreply at their next login, so nothing here is retried.
 */
class UpdateLiveSessions implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /**
     * @param  list<string>  $usernames  RADIUS usernames (PPPoE username or MAC)
     * @param  string|null  $rateLimit  new Mikrotik-Rate-Limit; null disconnects
     */
    public function __construct(public array $usernames, public ?string $rateLimit) {}

    public function handle(RadiusClient $radius): void
    {
        // shortcut: a session whose stop record never arrived (router rebooted) still counts as online; the router just answers NAK.
        $sessions = DB::table('radacct')
            ->whereNull('acctstoptime')
            ->whereIn('username', $this->usernames)
            ->get(['username', 'nasipaddress', 'acctsessionid'])
            ->groupBy('nasipaddress');

        $routers = Router::query()->whereIn('host', $sessions->keys())->get()->keyBy('host');

        foreach ($sessions as $host => $onRouter) {
            $router = $routers->get($host);

            if (! $router) {
                Log::warning('Live session on a router the portal does not know.', ['nas' => $host]);

                continue;
            }

            foreach ($onRouter as $session) {
                $reply = $this->rateLimit === null
                    ? $radius->disconnect($router, $session->username, $session->acctsessionid)
                    : $radius->changeSpeed($router, $session->username, $session->acctsessionid, $this->rateLimit);

                // A router that does not answer once will not answer the rest either.
                if ($reply === RadiusReply::NoAnswer) {
                    Log::warning('Router did not answer a RADIUS change.', ['router' => $router->name]);

                    break;
                }
            }
        }
    }
}
