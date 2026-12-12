<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('shelters')) {
            Schema::table('shelters', function (Blueprint $table) {
                if (! Schema::hasColumn('shelters', 'simulation_code')) {
                    $table->string('simulation_code', 40)->nullable()->unique()->after('shelter_name');
                }
                if (! Schema::hasColumn('shelters', 'is_simulation')) {
                    $table->boolean('is_simulation')->default(false)->after('status');
                }
            });
        }

        if (Schema::hasTable('emergency_requests')) {
            Schema::table('emergency_requests', function (Blueprint $table) {
                if (! Schema::hasColumn('emergency_requests', 'simulation_code')) {
                    $table->string('simulation_code', 40)->nullable()->unique()->after('request_number');
                }
                if (! Schema::hasColumn('emergency_requests', 'is_simulation')) {
                    $table->boolean('is_simulation')->default(false)->after('source');
                }
            });
        }

        if (Schema::hasTable('volunteers')) {
            Schema::table('volunteers', function (Blueprint $table) {
                if (! Schema::hasColumn('volunteers', 'is_simulation')) {
                    $table->boolean('is_simulation')->default(false)->after('volunteer_code');
                }
            });
        }

        if (Schema::hasTable('volunteer_assignments')) {
            Schema::table('volunteer_assignments', function (Blueprint $table) {
                if (! Schema::hasColumn('volunteer_assignments', 'assistance_category')) {
                    $table->string('assistance_category', 60)->nullable()->after('assignment_type');
                    $table->index(['emergency_request_id', 'assistance_category', 'status'], 'va_req_cat_status_idx');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('volunteer_assignments') && Schema::hasColumn('volunteer_assignments', 'assistance_category')) {
            Schema::table('volunteer_assignments', function (Blueprint $table) {
                $table->dropIndex('va_req_cat_status_idx');
                $table->dropColumn('assistance_category');
            });
        }

        if (Schema::hasTable('volunteers') && Schema::hasColumn('volunteers', 'is_simulation')) {
            Schema::table('volunteers', fn (Blueprint $table) => $table->dropColumn('is_simulation'));
        }

        if (Schema::hasTable('emergency_requests')) {
            Schema::table('emergency_requests', function (Blueprint $table) {
                if (Schema::hasColumn('emergency_requests', 'simulation_code')) {
                    $table->dropUnique(['simulation_code']);
                    $table->dropColumn('simulation_code');
                }
                if (Schema::hasColumn('emergency_requests', 'is_simulation')) {
                    $table->dropColumn('is_simulation');
                }
            });
        }

        if (Schema::hasTable('shelters')) {
            Schema::table('shelters', function (Blueprint $table) {
                if (Schema::hasColumn('shelters', 'simulation_code')) {
                    $table->dropUnique(['simulation_code']);
                    $table->dropColumn('simulation_code');
                }
                if (Schema::hasColumn('shelters', 'is_simulation')) {
                    $table->dropColumn('is_simulation');
                }
            });
        }
    }
};
