<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_page_opens', function (Blueprint $table) {
            $table->foreignId('job_id')->constrained('jobs')->restrictOnDelete();
            $table->date('viewed_on');
            $table->unsignedBigInteger('total')->default(0);
            $table->primary(['job_id', 'viewed_on']);
            $table->index('viewed_on');
        });
        DB::statement('ALTER TABLE job_page_opens ADD CONSTRAINT job_page_opens_nonnegative CHECK (total >= 0)');
        DB::statement("CREATE INDEX orders_paid_statistics ON orders (confirmed_at) INCLUDE (amount, type, method) WHERE status = 'paid'");
    }

    public function down(): void
    {
        if (DB::table('job_page_opens')->exists()) {
            throw new RuntimeException('Preserve page open statistics before rollback.');
        }
        DB::statement('DROP INDEX orders_paid_statistics');
        Schema::drop('job_page_opens');
    }
};
