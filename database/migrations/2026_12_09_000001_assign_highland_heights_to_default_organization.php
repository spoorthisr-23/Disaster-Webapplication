<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Explicitly assign Highland Heights Recreation Center (shelter_id = 4) and its
     * unowned SOS requests to Organization ID 1 when present without deleting or
     * altering any other camps or user records.
     */
    public function up(): void
    {
        if (! Schema::hasTable('shelters') || ! Schema::hasTable('organizations')) {
            return;
        }

        $orgExists = DB::table('organizations')->where('id', 1)->exists();
        if (! $orgExists) {
            return;
        }

        DB::table('shelters')
            ->where('shelter_id', 4)
            ->whereNull('organization_id')
            ->update(['organization_id' => 1]);

        if (Schema::hasTable('emergency_requests') && Schema::hasColumn('emergency_requests', 'organization_id')) {
            DB::table('emergency_requests')
                ->where('shelter_id', 4)
                ->whereNull('organization_id')
                ->update(['organization_id' => 1]);
        }
    }

    /**
     * Preserve explicit ownership assignments on rollback to avoid orphaning active records.
     */
    public function down(): void
    {
        // Non-destructive backfill; no automatic rollback overwrite.
    }
};
