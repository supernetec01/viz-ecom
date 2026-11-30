<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->timestampTz('retention_pending_at', 6)->nullable();
            $table->index('submitted_at', 'applications_retention_lookup');
        });
        Schema::table('access_grants', fn (Blueprint $table) => $table->timestampTz('expiry_noted_at', 6)->nullable());
        Schema::table('audit_logs', fn (Blueprint $table) => $table->unsignedBigInteger('actor_id')->nullable()->change());
        Schema::create('retention_deletions', function (Blueprint $table) {
            $table->ulid('application_id')->primary();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestampTz('next_attempt_at', 6)->nullable();
            $table->string('error_code', 80)->nullable();
            $table->boolean('manual_review')->default(false);
            $table->timestampTz('alerted_at', 6)->nullable();
            $table->timestampsTz();
            $table->foreign('application_id')->references('id')->on('applications')->restrictOnDelete();
        });
        Schema::create('application_statistics', function (Blueprint $table) {
            $table->id();
            $table->date('submitted_month');
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('job_id');
            $table->string('status', 20);
            $table->string('source_group', 20);
            $table->unsignedBigInteger('total')->default(0);
            $table->unique(['submitted_month', 'company_id', 'job_id', 'status', 'source_group'], 'application_statistics_bucket');
            $table->foreign(['job_id', 'company_id'])->references(['id', 'company_id'])->on('jobs')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE application_statistics ADD CONSTRAINT application_statistics_values CHECK (total >= 0 AND status IN ('new','viewed','interview','hired','rejected') AND source_group IN ('direct','zalo','facebook','other'))");
        Schema::create('grant_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grant_id')->constrained('access_grants')->restrictOnDelete();
            $table->foreignId('job_id')->constrained('jobs')->restrictOnDelete();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('kind', 30)->default('expires_soon');
            $table->timestampTz('notified_at', 6)->nullable();
            $table->string('email_status', 20)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestampTz('next_attempt_at', 6)->nullable();
            $table->string('error_code', 80)->nullable();
            $table->timestampsTz();
            $table->unique(['grant_id', 'user_id', 'kind']);
        });
        Schema::create('maintenance_runs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->boolean('dry_run');
            $table->jsonb('results');
            $table->timestampTz('created_at', 6);
        });
    }

    public function down(): void
    {
        if (DB::table('application_statistics')->exists() || DB::table('retention_deletions')->exists()
            || DB::table('grant_reminders')->exists() || DB::table('maintenance_runs')->exists()
            || DB::table('access_grants')->whereNotNull('expiry_noted_at')->exists()
            || DB::table('audit_logs')->whereNull('actor_id')->exists()) {
            throw new RuntimeException('Preserve maintenance and deletion history before rolling back T42.');
        }
        Schema::drop('maintenance_runs');
        Schema::drop('grant_reminders');
        Schema::drop('application_statistics');
        Schema::drop('retention_deletions');
        Schema::table('audit_logs', fn (Blueprint $table) => $table->unsignedBigInteger('actor_id')->nullable(false)->change());
        Schema::table('access_grants', fn (Blueprint $table) => $table->dropColumn('expiry_noted_at'));
        Schema::table('applications', function (Blueprint $table) {
            $table->dropIndex('applications_retention_lookup');
            $table->dropColumn('retention_pending_at');
        });
    }
};
