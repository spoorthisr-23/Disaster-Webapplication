<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ensure camp operational tables exist for isolated test DBs matching TiDB,
     * add secure QR/PIN columns on volunteers, and add volunteer_attendances
     * plus camp_recommendations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('camp_inventories')) {
            Schema::create('camp_inventories', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('shelter_id');
                $table->unsignedInteger('resource_id');
                $table->unsignedInteger('quantity')->default(0);
                $table->timestamps();
                $table->index(['shelter_id', 'resource_id']);
            });
        }

        if (!Schema::hasTable('camp_inventory_movements')) {
            Schema::create('camp_inventory_movements', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('shelter_id');
                $table->unsignedInteger('resource_id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('movement_type', 30);
                $table->unsignedInteger('quantity');
                $table->string('notes', 500)->nullable();
                $table->timestamps();
                $table->index(['shelter_id', 'created_at']);
            });
        }

        if (!Schema::hasTable('supply_requests')) {
            Schema::create('supply_requests', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('shelter_id');
                $table->unsignedBigInteger('requested_by')->nullable();
                $table->unsignedBigInteger('reviewed_by')->nullable();
                $table->string('status', 30)->default('PENDING_REVIEW');
                $table->text('rejection_reason')->nullable();
                $table->timestamps();
                $table->index(['shelter_id', 'status']);
            });
        }

        if (!Schema::hasTable('supply_request_items')) {
            Schema::create('supply_request_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('supply_request_id');
                $table->unsignedInteger('resource_id');
                $table->unsignedInteger('requested_quantity');
                $table->unsignedInteger('approved_quantity')->nullable();
                $table->string('urgency', 20)->default('medium');
                $table->string('reason', 500);
                $table->timestamps();
                $table->index('supply_request_id');
            });
        }

        if (!Schema::hasTable('camp_daily_reports')) {
            Schema::create('camp_daily_reports', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('shelter_id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->date('report_date');
                $table->unsignedInteger('headcount')->default(0);
                $table->text('supplies_received')->nullable();
                $table->text('supplies_distributed')->nullable();
                $table->text('incident_remarks')->nullable();
                $table->timestamps();
                $table->index(['shelter_id', 'report_date']);
            });
        }

        if (!Schema::hasTable('volunteer_tasks')) {
            Schema::create('volunteer_tasks', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('shelter_id');
                $table->unsignedInteger('volunteer_id');
                $table->unsignedBigInteger('assigned_by')->nullable();
                $table->string('title', 160);
                $table->text('description')->nullable();
                $table->string('category', 80)->default('Operations');
                $table->string('priority', 20)->default('medium');
                $table->string('status', 30)->default('PENDING');
                $table->text('blocker')->nullable();
                $table->timestamp('due_at')->nullable();
                $table->timestamps();
                $table->index(['shelter_id', 'status']);
                $table->index(['volunteer_id', 'status']);
            });
        }

        if (Schema::hasTable('volunteers')) {
            Schema::table('volunteers', function (Blueprint $table) {
                if (!Schema::hasColumn('volunteers', 'qr_token')) {
                    $table->string('qr_token', 80)->nullable()->unique()->after('volunteer_code');
                }
                if (!Schema::hasColumn('volunteers', 'pin_hash')) {
                    $table->string('pin_hash', 255)->nullable()->after('qr_token');
                }
                if (!Schema::hasColumn('volunteers', 'pin_expires_at')) {
                    $table->timestamp('pin_expires_at')->nullable()->after('pin_hash');
                }
                if (!Schema::hasColumn('volunteers', 'pin_attempts')) {
                    $table->unsignedInteger('pin_attempts')->default(0)->after('pin_expires_at');
                }
                if (!Schema::hasColumn('volunteers', 'pin_locked_until')) {
                    $table->timestamp('pin_locked_until')->nullable()->after('pin_attempts');
                }
            });
        }

        if (!Schema::hasTable('volunteer_attendances')) {
            Schema::create('volunteer_attendances', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('volunteer_id');
                $table->unsignedInteger('shelter_id');
                $table->unsignedBigInteger('verified_by_user_id')->nullable();
                $table->string('verification_method', 20)->default('qr'); // qr | pin
                $table->string('status', 30)->default('checked_in'); // checked_in | on_duty | checked_out
                $table->timestamp('check_in_at');
                $table->timestamp('duty_started_at')->nullable();
                $table->timestamp('check_out_at')->nullable();
                $table->unsignedInteger('duty_duration_minutes')->nullable();
                $table->string('notes', 500)->nullable();
                $table->timestamps();

                $table->foreign('volunteer_id')->references('volunteer_id')->on('volunteers')->cascadeOnDelete();
                $table->foreign('shelter_id')->references('shelter_id')->on('shelters')->cascadeOnDelete();
                $table->foreign('verified_by_user_id')->references('id')->on('users')->nullOnDelete();

                $table->index(['volunteer_id', 'status']);
                $table->index(['shelter_id', 'check_in_at']);
            });
        }

        if (!Schema::hasTable('camp_recommendations')) {
            Schema::create('camp_recommendations', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('shelter_id');
                $table->unsignedBigInteger('emergency_request_id');
                $table->unsignedBigInteger('recommended_by_user_id')->nullable();
                $table->string('recommendation_note', 500);
                $table->unsignedInteger('recommended_capacity_available')->default(0);
                $table->decimal('distance_km', 8, 2)->nullable();
                $table->string('status', 30)->default('pending_admin_review');
                $table->timestamps();

                $table->foreign('shelter_id')->references('shelter_id')->on('shelters')->cascadeOnDelete();
                $table->foreign('emergency_request_id')->references('id')->on('emergency_requests')->cascadeOnDelete();
                $table->foreign('recommended_by_user_id')->references('id')->on('users')->nullOnDelete();

                $table->index(['shelter_id', 'status']);
                $table->index(['emergency_request_id', 'shelter_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('camp_recommendations');
        Schema::dropIfExists('volunteer_attendances');

        if (Schema::hasTable('volunteers')) {
            Schema::table('volunteers', function (Blueprint $table) {
                $cols = array_values(array_filter(
                    ['qr_token', 'pin_hash', 'pin_expires_at', 'pin_attempts', 'pin_locked_until'],
                    fn ($col) => Schema::hasColumn('volunteers', $col)
                ));
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
