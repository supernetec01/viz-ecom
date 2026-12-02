<?php

namespace App\Services;

use App\Models\User;
use App\Policies\ApplicationPolicy;
use App\Support\ApplicationRetention;
use App\Support\Dong;
use App\Support\StatisticsMonths;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AdminStatistics
{
    public function report(?User $actor, mixed $from, mixed $until): array
    {
        Gate::forUser($actor)->authorize('viewAdminStatistics');
        abort_unless($actor instanceof User, 403);
        [$start, $end] = StatisticsMonths::range($from, $until);
        $months = [];
        for ($date = $start; $date->lt($end); $date = $date->addMonth()) {
            $months[$date->format('Y-m')] = ['opens' => 0, 'applications' => 0, 'revenue' => '0', 'access_grant' => '0', 'job_boost' => '0', 'gift' => 0, 'free_trial' => 0];
        }
        $sources = array_fill_keys(ApplicationRetention::SOURCE_GROUPS, 0);
        $statuses = array_fill_keys(['new', 'viewed', 'interview', 'hired', 'rejected'], 0);
        foreach (app(ApplicationPolicy::class)->statistics($actor, $start, $end) as $row) {
            $month = substr($row->month, 0, 7);
            $count = (int) $row->total;
            $months[$month]['applications'] += $count;
            $sources[$row->source_group] += $count;
            $statuses[$row->status] += $count;
        }
        $opens = DB::table('job_page_opens')->where('viewed_on', '>=', $start->toDateString())->where('viewed_on', '<', $end->toDateString())
            ->selectRaw("to_char(viewed_on, 'YYYY-MM') AS month, sum(total)::text AS total")->groupByRaw('1')->get();
        foreach ($opens as $row) {
            $months[$row->month]['opens'] = (int) $row->total;
        }
        $orders = DB::table('orders')->where('status', 'paid')->where('confirmed_at', '>=', $start->utc())->where('confirmed_at', '<', $end->utc())
            ->selectRaw("to_char(confirmed_at AT TIME ZONE 'Asia/Ho_Chi_Minh', 'YYYY-MM') AS month, type, method, sum(amount)::text AS revenue, count(*)::text AS count")
            ->groupByRaw('1,2,3')->get();
        $total = ['opens' => array_sum(array_column($months, 'opens')), 'applications' => array_sum($sources), 'revenue' => '0', 'access_grant' => '0', 'job_boost' => '0', 'gift' => 0, 'free_trial' => 0];
        foreach ($orders as $row) {
            $months[$row->month]['revenue'] = Dong::add($months[$row->month]['revenue'], $row->revenue);
            $months[$row->month][$row->type] = Dong::add($months[$row->month][$row->type], $row->revenue);
            $total['revenue'] = Dong::add($total['revenue'], $row->revenue);
            $total[$row->type] = Dong::add($total[$row->type], $row->revenue);
            if (in_array($row->method, ['gift', 'free_trial'], true)) {
                $months[$row->month][$row->method] += (int) $row->count;
                $total[$row->method] += (int) $row->count;
            }
        }

        return compact('months', 'sources', 'statuses', 'total');
    }
}
