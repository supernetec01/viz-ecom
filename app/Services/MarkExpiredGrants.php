<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class MarkExpiredGrants
{
    public function run(bool $force, int $limit): array
    {
        $query = DB::table('access_grants')->where('status', 'active')->where('ends_at', '<=', now('UTC'))->whereNull('expiry_noted_at');
        $ids = (clone $query)->orderBy('ends_at')->orderBy('id')->limit($limit)->pluck('id')->all();
        $count = $force ? $query->whereIn('id', $ids)->update(['expiry_noted_at' => now('UTC')]) : count($ids);

        return ['dry_run' => ! $force, 'marked' => $count];
    }
}
