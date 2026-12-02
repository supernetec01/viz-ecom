<?php

namespace App\Support;

use App\Models\Application;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class ApplicationRetention
{
    public const SOURCE_GROUPS = ['direct', 'zalo', 'facebook', 'other'];

    private const KNOWN_SOURCES = ['direct', 'zalo', 'facebook'];

    public const DEADLINE_SQL = "((applications.submitted_at AT TIME ZONE 'Asia/Ho_Chi_Minh') + INTERVAL '6 months') AT TIME ZONE 'Asia/Ho_Chi_Minh'";

    public function deadline(CarbonImmutable $submitted): CarbonImmutable
    {
        return $submitted->setTimezone('Asia/Ho_Chi_Minh')->addMonthsNoOverflow(6)->utc();
    }

    /** @param Builder<Application> $query @return Builder<Application> */
    public function retained(Builder $query): Builder
    {
        return $query->whereNull('applications.retention_pending_at')->whereRaw('('.self::DEADLINE_SQL.') > ?', [CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.uP')]);
    }

    /** @param Builder<Application> $query @return Builder<Application> */
    public function due(Builder $query): Builder
    {
        return $query->whereRaw('('.self::DEADLINE_SQL.') <= ?', [CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.uP')]);
    }

    public function source(?string $value): string
    {
        return in_array($value, self::KNOWN_SOURCES, true) ? $value : 'other';
    }

    public function sourceSql(): string
    {
        return "CASE WHEN source IN ('".implode("','", self::KNOWN_SOURCES)."') THEN source ELSE 'other' END";
    }
}
