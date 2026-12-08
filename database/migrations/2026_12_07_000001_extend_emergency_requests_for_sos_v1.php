<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Extend emergency_requests for Phase 2 GPS-enabled SOS intake, required resources,
     * automatic camp association distance, and requester cancellation tracking.
     */
    public function up(): void
    {
        if (Schema::hasTable('emergency_requests')) {
            Schema::table('emergency_requests', function (Blueprint $table) {
                if (! Schema::hasColumn('emergency_requests', 'emergency_type')) {
                    $table->string('emergency_type', 60)->nullable()->after('request_type');
                }
                if (! Schema::hasColumn('emergency_requests', 'required_resources')) {
                    $table->json('required_resources')->nullable()->after('description');
                }
                if (! Schema::hasColumn('emergency_requests', 'camp_distance_km')) {
                    $table->decimal('camp_distance_km', 8, 2)->nullable()->after('shelter_id');
                }
                if (! Schema::hasColumn('emergency_requests', 'cancelled_at')) {
                    $table->timestamp('cancelled_at')->nullable()->after('synced_at');
                }
                if (! Schema::hasColumn('emergency_requests', 'cancellation_reason')) {
                    $table->string('cancellation_reason', 255)->nullable()->after('cancelled_at');
                }
            });
        }
    }

    /**
     * Reverse the Phase 2 SOS extensions.
     */
    public function down(): void
    {
        if (Schema::hasTable('emergency_requests')) {
            Schema::table('emergency_requests', function (Blueprint $table) {
                $cols = array_values(array_filter([
                    Schema::hasColumn('emergency_requests', 'emergency_type') ? 'emergency_type' : null,
                    Schema::hasColumn('emergency_requests', 'required_resources') ? 'required_resources' : null,
                    Schema::hasColumn('emergency_requests', 'camp_distance_km') ? 'camp_distance_km' : null,
                    Schema::hasColumn('emergency_requests', 'cancelled_at') ? 'cancelled_at' : null,
                    Schema::hasColumn('emergency_requests', 'cancellation_reason') ? 'cancellation_reason' : null,
                ]));

                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
