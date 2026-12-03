<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_deletion_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('application_id')->unique();
            $table->foreign('application_id')->references('id')->on('applications')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('basis', 32);
            $table->string('external_ticket', 48);
            $table->string('status', 24)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestampTz('next_attempt_at', 6)->nullable();
            $table->timestampTz('dispatched_at', 6)->nullable();
            $table->date('execution_day')->nullable();
            $table->string('error_code', 80)->nullable();
            $table->timestampTz('alerted_at', 6)->nullable();
            $table->timestampsTz();
            $table->index(['status', 'next_attempt_at']);
        });
        DB::statement("ALTER TABLE legal_deletion_requests ADD CONSTRAINT legal_deletion_values CHECK (basis IN ('data_subject_request','authority_request','other_verified') AND status IN ('pending','processing','failed','awaiting_admin') AND attempts BETWEEN 0 AND 3 AND external_ticket ~ '^[A-Z0-9][A-Z0-9_-]{2,47}$' AND external_ticket ~ '[0-9]' AND external_ticket !~ '[0-9]{9,}')");
        Schema::create('legal_deletion_limits', function (Blueprint $table) {
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->date('day');
            $table->unsignedInteger('accepted')->default(0);
            $table->unsignedInteger('executed')->default(0);
            $table->timestampTz('alerted_at', 6)->nullable();
            $table->primary(['actor_id', 'day']);
            $table->index('day');
        });
        DB::statement('ALTER TABLE legal_deletion_limits ADD CONSTRAINT legal_deletion_limit_nonnegative CHECK (accepted >= 0 AND executed >= 0)');
    }

    public function down(): void
    {
        if (DB::table('legal_deletion_requests')->exists() || DB::table('legal_deletion_limits')->exists()) {
            throw new RuntimeException('Preserve active legal deletion requests and limits before rollback.');
        }
        Schema::drop('legal_deletion_limits');
        Schema::drop('legal_deletion_requests');
    }
};
