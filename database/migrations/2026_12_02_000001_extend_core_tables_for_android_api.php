<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Non-destructively extend existing tables to support Android volunteer auth,
     * public SOS alerts, offline synchronization, and shelter/event fields.
     */
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (Schema::hasColumn('users', 'role')) {
                    $table->string('role', 40)->default('organization')->change();
                }
                if (!Schema::hasColumn('users', 'volunteer_id')) {
                    $table->unsignedInteger('volunteer_id')->nullable()->after('organization_id');
                }
            });
        }

        if (Schema::hasTable('volunteers')) {
            Schema::table('volunteers', function (Blueprint $table) {
                if (!Schema::hasColumn('volunteers', 'user_id')) {
                    $table->unsignedBigInteger('user_id')->nullable()->unique()->after('volunteer_id');
                    $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
                }
                if (!Schema::hasColumn('volunteers', 'volunteer_code')) {
                    $table->string('volunteer_code', 40)->nullable()->unique()->after('user_id');
                }
                if (!Schema::hasColumn('volunteers', 'experience_years')) {
                    $table->unsignedInteger('experience_years')->default(0)->after('skills');
                }
                if (Schema::hasColumn('volunteers', 'skills')) {
                    $table->string('skills', 255)->nullable()->change();
                }
                if (Schema::hasColumn('volunteers', 'assigned_area')) {
                    $table->string('assigned_area', 100)->nullable()->change();
                }
                if (!Schema::hasColumn('volunteers', 'current_latitude')) {
                    $table->decimal('current_latitude', 10, 7)->nullable()->after('assigned_area');
                }
                if (!Schema::hasColumn('volunteers', 'current_longitude')) {
                    $table->decimal('current_longitude', 10, 7)->nullable()->after('current_latitude');
                }
                if (!Schema::hasColumn('volunteers', 'location_shared_at')) {
                    $table->timestamp('location_shared_at')->nullable()->after('current_longitude');
                }
            });
        }

        if (Schema::hasTable('emergency_requests')) {
            Schema::table('emergency_requests', function (Blueprint $table) {
                if (Schema::hasColumn('emergency_requests', 'disaster_event_id')) {
                    $table->unsignedBigInteger('disaster_event_id')->nullable()->change();
                }
                if (Schema::hasColumn('emergency_requests', 'location_name')) {
                    $table->string('location_name')->nullable()->change();
                }
                if (Schema::hasColumn('emergency_requests', 'requester_name')) {
                    $table->string('requester_name')->nullable()->change();
                }
                if (!Schema::hasColumn('emergency_requests', 'client_message_id')) {
                    $table->string('client_message_id', 100)->nullable()->unique()->after('request_number');
                }
                if (!Schema::hasColumn('emergency_requests', 'latitude')) {
                    $table->decimal('latitude', 10, 7)->nullable()->after('location_name');
                }
                if (!Schema::hasColumn('emergency_requests', 'longitude')) {
                    $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
                }
                if (!Schema::hasColumn('emergency_requests', 'assigned_volunteer_id')) {
                    $table->unsignedInteger('assigned_volunteer_id')->nullable()->after('organization_id');
                    $table->foreign('assigned_volunteer_id')
                        ->references('volunteer_id')
                        ->on('volunteers')
                        ->nullOnDelete();
                }
                if (!Schema::hasColumn('emergency_requests', 'source')) {
                    $table->string('source', 30)->default('web')->after('status');
                }
                if (!Schema::hasColumn('emergency_requests', 'hop_count')) {
                    $table->unsignedInteger('hop_count')->default(0)->after('source');
                }
                if (!Schema::hasColumn('emergency_requests', 'captured_at')) {
                    $table->timestamp('captured_at')->nullable()->after('hop_count');
                }
                if (!Schema::hasColumn('emergency_requests', 'received_at')) {
                    $table->timestamp('received_at')->nullable()->after('captured_at');
                }
                if (!Schema::hasColumn('emergency_requests', 'synced_at')) {
                    $table->timestamp('synced_at')->nullable()->after('received_at');
                }
            });
        }

        if (Schema::hasTable('disaster_events')) {
            Schema::table('disaster_events', function (Blueprint $table) {
                if (!Schema::hasColumn('disaster_events', 'started_at')) {
                    $table->timestamp('started_at')->nullable()->after('affected_population');
                }
                if (!Schema::hasColumn('disaster_events', 'ended_at')) {
                    $table->timestamp('ended_at')->nullable()->after('started_at');
                }
            });
        }

        if (Schema::hasTable('shelters')) {
            Schema::table('shelters', function (Blueprint $table) {
                if (!Schema::hasColumn('shelters', 'camp_type')) {
                    $table->string('camp_type', 30)->default('shelter')->after('shelter_name');
                }
                if (!Schema::hasColumn('shelters', 'address')) {
                    $table->string('address', 255)->nullable()->after('area');
                }
                if (!Schema::hasColumn('shelters', 'has_food')) {
                    $table->boolean('has_food')->default(true)->after('status');
                }
                if (!Schema::hasColumn('shelters', 'has_water')) {
                    $table->boolean('has_water')->default(true)->after('has_food');
                }
                if (!Schema::hasColumn('shelters', 'has_medical')) {
                    $table->boolean('has_medical')->default(false)->after('has_water');
                }
            });
        }
    }

    /**
     * Reverse only columns added by this migration safely.
     */
    public function down(): void
    {
        if (Schema::hasTable('shelters')) {
            Schema::table('shelters', function (Blueprint $table) {
                $cols = array_values(array_filter(
                    ['camp_type', 'address', 'has_food', 'has_water', 'has_medical'],
                    fn ($col) => Schema::hasColumn('shelters', $col)
                ));
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('disaster_events')) {
            Schema::table('disaster_events', function (Blueprint $table) {
                $cols = array_values(array_filter(
                    ['started_at', 'ended_at'],
                    fn ($col) => Schema::hasColumn('disaster_events', $col)
                ));
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('emergency_requests')) {
            Schema::table('emergency_requests', function (Blueprint $table) {
                if (Schema::hasColumn('emergency_requests', 'assigned_volunteer_id')) {
                    $table->dropForeign(['assigned_volunteer_id']);
                }
                $cols = array_values(array_filter(
                    [
                        'client_message_id',
                        'latitude',
                        'longitude',
                        'assigned_volunteer_id',
                        'source',
                        'hop_count',
                        'captured_at',
                        'received_at',
                        'synced_at',
                    ],
                    fn ($col) => Schema::hasColumn('emergency_requests', $col)
                ));
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('volunteers')) {
            Schema::table('volunteers', function (Blueprint $table) {
                if (Schema::hasColumn('volunteers', 'user_id')) {
                    $table->dropForeign(['user_id']);
                }
                $cols = array_values(array_filter(
                    [
                        'user_id',
                        'volunteer_code',
                        'experience_years',
                        'current_latitude',
                        'current_longitude',
                        'location_shared_at',
                    ],
                    fn ($col) => Schema::hasColumn('volunteers', $col)
                ));
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
