<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ensure shelters coordinate columns and volunteer shelter linkage exist safely across all environments.
     */
    public function up(): void
    {
        if (Schema::hasTable('shelters')) {
            Schema::table('shelters', function (Blueprint $table) {
                if (!Schema::hasColumn('shelters', 'latitude')) {
                    $table->decimal('latitude', 10, 7)->nullable()->after('area');
                }
                if (!Schema::hasColumn('shelters', 'longitude')) {
                    $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
                }
            });
        }

        if (Schema::hasTable('volunteers')) {
            Schema::table('volunteers', function (Blueprint $table) {
                if (!Schema::hasColumn('volunteers', 'shelter_id')) {
                    $table->unsignedInteger('shelter_id')->nullable()->after('organization_id');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('volunteers') && Schema::hasColumn('volunteers', 'shelter_id')) {
            Schema::table('volunteers', function (Blueprint $table) {
                $table->dropColumn('shelter_id');
            });
        }

        if (Schema::hasTable('shelters')) {
            $cols = array_filter(['latitude', 'longitude'], fn ($col) => Schema::hasColumn('shelters', $col));
            if (!empty($cols)) {
                Schema::table('shelters', function (Blueprint $table) use ($cols) {
                    $table->dropColumn($cols);
                });
            }
        }
    }
};
