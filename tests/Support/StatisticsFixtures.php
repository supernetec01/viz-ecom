<?php

use App\Enums\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function statisticsFixture(): array
{
    $admin = jobManager(Role::Admin);
    $job = managedJob($admin);

    return compact('admin', 'job');
}

function statisticsApplication(array $f, string $submitted, string $source = 'zalo', string $status = 'new', bool $deleted = false): string
{
    static $sequence = 0;
    $id = (string) Str::ulid();
    DB::table('applications')->insert(['id' => $id, 'company_id' => $f['job']->company_id, 'job_id' => $f['job']->id,
        'full_name' => 'PRIVATE_CANDIDATE', 'phone_normalized' => '09'.str_pad((string) ++$sequence, 8, '0', STR_PAD_LEFT),
        'email' => 'PRIVATE_CONTACT@example.test', 'portfolio_url' => 'https://PRIVATE-PORTFOLIO.example.test',
        'internal_notes' => 'PRIVATE_NOTE', 'submitted_at' => $submitted, 'status' => $status, 'source' => $source,
        'consent_given' => true, 'consented_at' => $submitted, 'deleted_at' => $deleted ? now() : null,
        'created_at' => $submitted, 'updated_at' => $submitted]);

    return $id;
}

function statisticsOrder(array $f, string $at, string $type = 'access_grant', int $amount = 100000, string $status = 'paid', string $method = 'bank_transfer'): int
{
    return DB::table('orders')->insertGetId(['company_id' => $f['job']->company_id, 'job_id' => $f['job']->id,
        'type' => $type, 'amount' => $amount, 'status' => $status, 'method' => $method, 'reason' => $amount === 0 ? 'fixture' : null,
        'confirmed_at' => $status === 'paid' ? $at : null, 'confirmed_by' => $status === 'paid' ? $f['admin']->id : null,
        'created_at' => $at, 'updated_at' => $at]);
}
