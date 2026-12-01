<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            $table->timestampTz('moderation_removed_at', 6)->nullable();
            $table->boolean('moderation_requires_review')->default(false);
        });
        Schema::table('companies', fn (Blueprint $table) => $table->timestampTz('violation_locked_at', 6)->nullable());
        Schema::table('users', fn (Blueprint $table) => $table->boolean('moderation_suspended')->default(false));
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained('jobs')->restrictOnDelete();
            $table->string('reason', 30);
            $table->string('status', 20)->default('pending');
            $table->foreignId('handled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('handled_at', 6)->nullable();
            $table->timestampTz('created_at', 6);
            $table->index(['job_id', 'status', 'created_at']);
            $table->index('created_at');
        });
        DB::statement("ALTER TABLE reports ADD CONSTRAINT reports_values CHECK (reason IN ('scam','inaccurate','inappropriate','other') AND status IN ('pending','dismissed','removed'))");
        Schema::create('report_rate_events', function (Blueprint $table) {
            $table->id();
            $table->char('fingerprint', 64);
            $table->foreignId('job_id')->constrained('jobs')->restrictOnDelete();
            $table->timestampTz('created_at', 6);
            $table->timestampTz('expires_at', 6)->index();
            $table->index(['fingerprint', 'created_at']);
        });
        DB::statement("ALTER TABLE report_rate_events ADD CONSTRAINT report_rate_ttl CHECK (expires_at = created_at + INTERVAL '24 hours')");
        foreach (['job_moderations', 'company_moderations'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
                if ($name === 'job_moderations') {
                    $table->unsignedBigInteger('job_id');
                    $table->foreign(['job_id', 'company_id'])->references(['id', 'company_id'])->on('jobs')->restrictOnDelete();
                }
                $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
                $table->string('action', 30);
                $table->string('reason', 40);
                $table->timestampTz('created_at', 6);
                $table->index(['company_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        foreach (['reports', 'report_rate_events', 'job_moderations', 'company_moderations'] as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException('Preserve T43 report and moderation history before rollback.');
            }
        }
        if (DB::table('jobs')->whereNotNull('moderation_removed_at')->orWhere('moderation_requires_review', true)->exists()
            || DB::table('companies')->whereNotNull('violation_locked_at')->exists() || DB::table('users')->where('moderation_suspended', true)->exists()) {
            throw new RuntimeException('Preserve T43 restrictions before rollback.');
        }
        foreach (['company_moderations', 'job_moderations', 'report_rate_events', 'reports'] as $table) {
            Schema::drop($table);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('moderation_suspended'));
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('violation_locked_at'));
        Schema::table('jobs', fn (Blueprint $table) => $table->dropColumn(['moderation_removed_at', 'moderation_requires_review']));
    }
};
