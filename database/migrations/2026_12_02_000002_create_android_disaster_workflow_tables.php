<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create normalized workflow tables for volunteer assignments, emergency status history,
     * offline P2P sync deduplication, and volunteer activity reports.
     */
    public function up(): void
    {
        if (!Schema::hasTable('volunteer_assignments')) {
            Schema::create('volunteer_assignments', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('volunteer_id');
                $table->unsignedBigInteger('emergency_request_id')->nullable();
                $table->unsignedInteger('shelter_id')->nullable();
                $table->unsignedBigInteger('assigned_by')->nullable();
                $table->string('assignment_type', 30); // emergency_request | relief_camp
                $table->string('status', 30)->default('assigned'); // assigned, accepted, rejected, in_progress, completed, cancelled
                $table->text('notes')->nullable();
                $table->text('rejection_reason')->nullable();
                $table->timestamp('assigned_at')->nullable();
                $table->timestamp('responded_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();

                $table->foreign('volunteer_id')->references('volunteer_id')->on('volunteers')->cascadeOnDelete();
                $table->foreign('emergency_request_id')->references('id')->on('emergency_requests')->cascadeOnDelete();
                $table->foreign('shelter_id')->references('shelter_id')->on('shelters')->cascadeOnDelete();
                $table->foreign('assigned_by')->references('id')->on('users')->nullOnDelete();

                $table->index(['volunteer_id', 'status']);
                $table->index(['emergency_request_id', 'status']);
                $table->index(['shelter_id', 'status']);
            });
        }

        if (!Schema::hasTable('emergency_request_status_histories')) {
            Schema::create('emergency_request_status_histories', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('emergency_request_id');
                $table->string('from_status', 40)->nullable();
                $table->string('to_status', 40);
                $table->unsignedBigInteger('changed_by')->nullable();
                $table->text('note')->nullable();
                $table->timestamp('changed_at')->nullable();
                $table->timestamps();

                $table->foreign('emergency_request_id')->references('id')->on('emergency_requests')->cascadeOnDelete();
                $table->foreign('changed_by')->references('id')->on('users')->nullOnDelete();

                $table->index(['emergency_request_id', 'changed_at'], 'er_status_history_req_changed_idx');
            });
        }

        if (!Schema::hasTable('offline_sync_records')) {
            Schema::create('offline_sync_records', function (Blueprint $table) {
                $table->id();
                $table->string('client_message_id', 100)->unique();
                $table->unsignedBigInteger('emergency_request_id')->nullable();
                $table->unsignedBigInteger('submitted_by_user_id')->nullable();
                $table->unsignedInteger('hop_count')->default(0);
                $table->timestamp('captured_at')->nullable();
                $table->timestamp('received_at')->nullable();
                $table->timestamp('synced_at')->nullable();
                $table->string('sync_status', 30)->default('synced'); // synced | duplicate | failed
                $table->json('payload_snapshot')->nullable();
                $table->timestamps();

                $table->foreign('emergency_request_id')->references('id')->on('emergency_requests')->nullOnDelete();
                $table->foreign('submitted_by_user_id')->references('id')->on('users')->nullOnDelete();

                $table->index(['sync_status', 'synced_at']);
            });
        }

        if (!Schema::hasTable('volunteer_activity_reports')) {
            Schema::create('volunteer_activity_reports', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('volunteer_id');
                $table->unsignedBigInteger('assignment_id')->nullable();
                $table->unsignedBigInteger('emergency_request_id')->nullable();
                $table->unsignedInteger('shelter_id')->nullable();
                $table->text('summary');
                $table->unsignedInteger('people_assisted')->default(0);
                $table->text('resources_used')->nullable();
                $table->timestamp('reported_at')->nullable();
                $table->timestamps();

                $table->foreign('volunteer_id')->references('volunteer_id')->on('volunteers')->cascadeOnDelete();
                $table->foreign('assignment_id')->references('id')->on('volunteer_assignments')->nullOnDelete();
                $table->foreign('emergency_request_id')->references('id')->on('emergency_requests')->nullOnDelete();
                $table->foreign('shelter_id')->references('shelter_id')->on('shelters')->nullOnDelete();

                $table->index(['volunteer_id', 'reported_at']);
            });
        }
    }

    /**
     * Reverse the workflow tables cleanly.
     */
    public function down(): void
    {
        Schema::dropIfExists('volunteer_activity_reports');
        Schema::dropIfExists('offline_sync_records');
        Schema::dropIfExists('emergency_request_status_histories');
        Schema::dropIfExists('volunteer_assignments');
    }
};
