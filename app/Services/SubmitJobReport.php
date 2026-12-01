<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Job;
use App\Support\ApplicationRestriction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SubmitJobReport
{
    public const REASONS = ['scam', 'inaccurate', 'inappropriate', 'other'];

    public function available(): bool
    {
        $key = config('job-reports.hmac_key');

        return is_string($key) && strlen($key) >= 32;
    }

    public function validId(string $id): bool
    {
        return filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false;
    }

    public function submit(string $id, string $ip, array $input): void
    {
        abort_unless($this->validId($id), 404);
        abort_unless($this->available(), 503, __('reports.unavailable'));
        abort_unless(Job::publiclyViewable()->whereKey($id)->exists(), 404);
        $data = Validator::make($input, ['reason' => ['required', 'string', Rule::in(self::REASONS)],
            'cf-turnstile-response' => ['required', 'string', 'max:2048']], [], ['reason' => __('reports.reason'), 'cf-turnstile-response' => __('reports.captcha')])->validate();
        app(VerifyTurnstile::class)->verify($data['cf-turnstile-response'], 'report_job');
        abort_unless(filter_var($ip, FILTER_VALIDATE_IP) !== false, 503, __('reports.unavailable'));
        $packed = inet_pton($ip);
        abort_unless($packed !== false, 503, __('reports.unavailable'));
        if (strlen($packed) === 16 && substr($packed, 0, 12) === str_repeat("\0", 10)."\xff\xff") {
            $packed = substr($packed, 12);
        }
        $fingerprint = hash_hmac('sha256', $packed, config('job-reports.hmac_key'));
        DB::transaction(function () use ($id, $fingerprint, $data): void {
            // A single short DB mutex avoids retaining per-IP lock keys in cache.
            DB::select("SELECT pg_advisory_xact_lock(hashtext('job-report-intake'))");
            $job = Job::publiclyViewable()->whereKey($id)->sharedLock()->firstOrFail(['id', 'company_id']);
            Company::whereKey($job->company_id)->sharedLock()->firstOrFail(['id']);
            abort_if(app(ApplicationRestriction::class)->blocked($job->company_id, $job->id), 404);
            $at = CarbonImmutable::now('UTC');
            DB::table('report_rate_events')->where('expires_at', '<=', $at->format('Y-m-d H:i:s.uP'))->delete();
            $events = DB::table('report_rate_events')->where('fingerprint', $fingerprint)->where('expires_at', '>', $at->format('Y-m-d H:i:s.uP'));
            $previous = (clone $events)->where('job_id', $job->id)->orderByDesc('expires_at')->first(['expires_at']);
            $hourly = (clone $events)->where('created_at', '>', $at->subHour()->format('Y-m-d H:i:s.uP'));
            if ($previous || $hourly->count() >= 3) {
                $until = $previous ? CarbonImmutable::parse($previous->expires_at) : CarbonImmutable::parse($hourly->min('created_at'))->addHour();
                abort(429, __('reports.rate_limited'), ['Retry-After' => (string) max(1, (int) ceil($at->diffInSeconds($until)))]);
            }
            DB::table('report_rate_events')->insert(['fingerprint' => $fingerprint, 'job_id' => $job->id,
                'created_at' => $at->format('Y-m-d H:i:s.uP'), 'expires_at' => $at->addHours(24)->format('Y-m-d H:i:s.uP')]);
            $reportId = DB::table('reports')->insertGetId(['job_id' => $job->id, 'reason' => $data['reason'], 'created_at' => $at->format('Y-m-d H:i:s.uP')]);
            app(RecordAudit::class)->reportSubmitted($reportId, $job->id, $job->company_id);
        }, 3);
    }
}
