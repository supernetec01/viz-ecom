<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class StatisticsMonths
{
    public static function range(mixed $from, mixed $until): array
    {
        Validator::make(['from' => $from, 'until' => $until], [
            'from' => ['required', 'string', 'date_format:Y-m'],
            'until' => ['required', 'string', 'date_format:Y-m', 'after_or_equal:from'],
        ], attributes: ['from' => __('statistics.from'), 'until' => __('statistics.until')])->validate();
        $start = CarbonImmutable::createFromFormat('!Y-m', $from, 'Asia/Ho_Chi_Minh');
        $end = CarbonImmutable::createFromFormat('!Y-m', $until, 'Asia/Ho_Chi_Minh')->addMonth();
        if ($start->diffInMonths($end) > config('statistics.max_months', 120)) {
            throw ValidationException::withMessages(['until' => __('statistics.range_too_large', ['months' => config('statistics.max_months', 120)])]);
        }

        return [$start, $end];
    }
}
