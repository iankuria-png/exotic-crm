<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payment_confirmation_evidence')) {
            Schema::create('payment_confirmation_evidence', function (Blueprint $table): void {
                $table->unsignedBigInteger('payment_id')->primary();
                $table->unsignedBigInteger('platform_id');
                $table->unsignedBigInteger('crm_user_id');
                $table->dateTime('confirmed_at');
                $table->string('source', 40);
            });
        }
        if (! Schema::hasTable('ewms_v2_denied_reads')) {
            Schema::create('ewms_v2_denied_reads', function (Blueprint $table): void {
                $table->id();
                $table->string('endpoint', 80);
                $table->string('contract', 32);
                $table->unsignedSmallInteger('status');
                $table->string('request_id', 64);
                $table->dateTime('created_at')->index();
            });
        }
    }

    public function down(): void
    {
        foreach (['payment_confirmation_evidence', 'ewms_v2_denied_reads'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException('Disable EWMS v2 and retain its confirmation and denial evidence.');
            }
        }

        Schema::dropIfExists('ewms_v2_denied_reads');
        Schema::dropIfExists('payment_confirmation_evidence');
    }
};
