<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;

class MaintenanceWindow
{
    public function months(): int
    {
        $months = config('maintenance.audit_months');
        abort_unless(is_int($months) && $months >= 1 && $months <= 120, 503);

        return $months;
    }

    public function expired(Builder $query, string $column = 'created_at'): Builder
    {
        // Addition, not subtracting from now: month-end clamping is not invertible.
        abort_unless(in_array($column, ['created_at'], true), 503);

        return $query->whereRaw("(({$column} AT TIME ZONE 'Asia/Ho_Chi_Minh') + make_interval(months => ?)) AT TIME ZONE 'Asia/Ho_Chi_Minh' <= ?", [$this->months(), now('UTC')->format('Y-m-d H:i:s.uP')]);
    }
}
