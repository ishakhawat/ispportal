<?php

namespace App\Actions\Network;

use App\Models\Outage;
use App\Models\Pop;
use App\Support\Isolated;
use App\Support\PopSessions;

/**
 * Opens an outage when most customers of a POP go offline within half an hour, and
 * closes it when most of them are back.
 */
class DetectOutages
{
    /** Fewer than this is a few people switching their router off. */
    private const AT_LEAST = 5;

    public function __construct(private PopSessions $sessions) {}

    /** @return int how many outages are open now */
    public function handle(): int
    {
        $pops = $this->sessions->perPop();
        $open = Outage::query()->whereNull('ended_at')->get()->keyBy('pop_id');

        foreach (Pop::query()->orderBy('id')->get() as $pop) {
            Isolated::run($pop, function () use ($pop, $pops, $open) {
                $now = $pops[$pop->id] ?? ['online' => 0, 'dropped' => 0, 'since' => null];
                $outage = $open->get($pop->id);

                if ($outage) {
                    if ($outage->online_before < $now['online'] * 2) {
                        $outage->update(['ended_at' => now()]);
                    } elseif ($now['dropped'] > $outage->dropped) {
                        // Still falling: the rest went quiet a few minutes after the first.
                        $outage->update(['dropped' => $now['dropped'], 'online_before' => max($outage->online_before, $now['online'] + $now['dropped'])]);
                    }

                    return;
                }

                if ($now['dropped'] >= self::AT_LEAST && $now['dropped'] >= $now['online']) {
                    Outage::query()->create([
                        'pop_id' => $pop->id,
                        'online_before' => $now['online'] + $now['dropped'],
                        'dropped' => $now['dropped'],
                        'started_at' => $now['since'] ?? now(),
                    ]);
                }
            });
        }

        return Outage::query()->whereNull('ended_at')->count();
    }
}
