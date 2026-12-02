<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collection_receiving_incidents', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('account_id');
            $t->uuid('device_id')->nullable();
            $t->string('subject_key', 48);
            $t->string('reason', 80);
            $t->unsignedSmallInteger('severity');
            $t->unsignedInteger('revision')->default(1);
            $t->unsignedTinyInteger('active_slot')->nullable()->default(1);
            $t->unsignedBigInteger('first_event_id')->nullable();
            $t->unsignedBigInteger('last_event_id')->nullable();
            $t->unsignedBigInteger('last_clear_event_id')->nullable();
            $t->boolean('last_signal_active')->default(true);
            $t->string('signal_key', 64)->nullable();
            $t->dateTime('first_observed_at');
            $t->dateTime('last_observed_at');
            $t->dateTime('last_failure_at')->nullable();
            $t->dateTime('resolved_at')->nullable();
            $t->unsignedBigInteger('resolved_by')->nullable();
            $t->dateTime('manual_approved_at')->nullable();
            $t->dateTime('manual_until')->nullable();
            $t->unsignedBigInteger('recovered_by')->nullable();
            $t->json('manual_approved_revision_set')->nullable();
            $t->text('review_note')->nullable();
            $t->unique(['account_id', 'subject_key', 'reason', 'active_slot'], 'cri_active_unique');
            $t->index(['account_id', 'active_slot'], 'cri_account_active');
            $t->foreign('account_id', 'cri_account_fk')->references('id')->on('collection_accounts');
            $t->foreign('device_id', 'cri_device_fk')->references('id')->on('collection_devices');
        });
        Schema::create('collection_receiving_notice_dismissals', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->uuid('incident_id');
            $t->unsignedInteger('incident_revision');
            $t->string('notice_key', 64);
            $t->dateTime('dismissed_at');
            $t->unique(['user_id', 'incident_id'], 'crnd_user_incident');
            $t->foreign('incident_id', 'crnd_incident_fk')->references('id')->on('collection_receiving_incidents');
        });
        Schema::create('collection_receiving_operation_authorizations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('account_id');
            $t->unsignedBigInteger('receipt_id');
            $t->unsignedBigInteger('staff_actor_id');
            $t->string('subject_type', 24);
            $t->uuid('subject_id');
            $t->uuid('operation_key');
            $t->unsignedInteger('source_generation')->default(1);
            $t->unsignedInteger('authorized_subject_version');
            $t->json('approved_revision_set');
            $t->string('approved_terms_digest', 64);
            $t->dateTime('approved_at');
            $t->dateTime('expires_at');
            $t->dateTime('revoked_at')->nullable();
            $t->unique(['subject_type', 'subject_id', 'operation_key', 'source_generation'], 'croa_subject_unique');
            $t->index(['account_id', 'receipt_id'], 'croa_account_receipt');
            $t->foreign('account_id', 'croa_account_fk')->references('id')->on('collection_accounts');
            $t->foreign('receipt_id', 'croa_receipt_fk')->references('id')->on('collection_receipts');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_receiving_operation_authorizations');
        Schema::dropIfExists('collection_receiving_notice_dismissals');
        Schema::dropIfExists('collection_receiving_incidents');
    }
};
