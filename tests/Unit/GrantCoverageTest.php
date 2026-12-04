<?php

use App\Support\GrantCoverage;
use Carbon\CarbonImmutable;

function coverageInterval(string $from, string $until): object
{
    return (object) ['starts_at' => CarbonImmutable::parse($from, 'UTC'), 'ends_at' => CarbonImmutable::parse($until, 'UTC')];
}

it('uses half open intervals and rounds remaining days upward', function (string $at, string $state, int $days) {
    $result = (new GrantCoverage)->for(collect([coverageInterval('2026-12-04 05:00:00', '2026-12-06 05:00:00')]), CarbonImmutable::parse($at, 'UTC'));
    expect($result['state'])->toBe($state)->and($result['days'])->toBe($days);
})->with([
    ['2026-12-04 04:59:59', 'scheduled', 0], ['2026-12-04 05:00:00', 'active', 2],
    ['2026-12-05 04:59:59', 'active', 2], ['2026-12-05 05:00:00', 'active', 1],
    ['2026-12-06 04:59:59', 'active', 1], ['2026-12-06 05:00:00', 'locked', 0],
]);

it('extends a current continuous chain but never jumps across a future gap', function () {
    $result = (new GrantCoverage)->for(collect([
        coverageInterval('2026-12-10', '2026-12-15'), coverageInterval('2026-12-05', '2026-12-06'),
        coverageInterval('2026-12-03', '2026-12-05'), coverageInterval('2026-12-06', '2026-12-07'),
    ]), CarbonImmutable::parse('2026-12-04', 'UTC'));
    expect($result['state'])->toBe('active')->and($result['days'])->toBe(3)
        ->and($result['ends_at']->format('Y-m-d'))->toBe('2026-12-07');
});

it('does not make a scheduled grant effective before its start', function () {
    $result = (new GrantCoverage)->for(collect([coverageInterval('2026-12-05', '2026-12-06'), coverageInterval('2026-12-06', '2026-12-07')]), CarbonImmutable::parse('2026-12-04', 'UTC'));
    expect($result['state'])->toBe('scheduled')->and($result['days'])->toBe(0)
        ->and($result['starts_at']->format('Y-m-d'))->toBe('2026-12-05')->and($result['ends_at']->format('Y-m-d'))->toBe('2026-12-07');
});
