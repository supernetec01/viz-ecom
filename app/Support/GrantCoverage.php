<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class GrantCoverage
{
    /** Presentation only. Input must already be restricted to eligible grants for one job. */
    public function for(Collection $grants, CarbonImmutable $at): array
    {
        $intervals = $grants->filter(fn ($grant) => $grant->ends_at->gt($at))->sortBy('starts_at')->values();
        $first = $intervals->first();
        if (! $first) {
            return ['state' => 'locked', 'starts_at' => null, 'ends_at' => null, 'days' => 0];
        }
        $start = $first->starts_at;
        $end = $first->ends_at;
        foreach ($intervals->skip(1) as $grant) {
            if ($grant->starts_at->gt($end)) {
                break;
            }
            if ($grant->ends_at->gt($end)) {
                $end = $grant->ends_at;
            }
        }
        $active = $start->lte($at);

        return ['state' => $active ? 'active' : 'scheduled', 'starts_at' => $start, 'ends_at' => $end,
            'days' => $active ? (int) ceil($at->diffInSeconds($end) / 86400) : 0];
    }
}
