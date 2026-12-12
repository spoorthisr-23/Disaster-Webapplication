<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add optional preferred_shelter_id to volunteers so Organization Admins can
     * distinguish a volunteer's preferred camp from their approved camp assignment.
     */
    public function up(): void
    {
        if (Schema::hasTable('volunteers') && ! Schema::hasColumn('volunteers', 'preferred_shelter_id')) {
            Schema::table('volunteers', function (Blueprint $table) {
                $table->unsignedInteger('preferred_shelter_id')->nullable()->after('shelter_id');
                $table->foreign('preferred_shelter_id')->references('shelter_id')->on('shelters')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('volunteers') && Schema::hasColumn('volunteers', 'preferred_shelter_id')) {
            Schema::table('volunteers', function (Blueprint $table) {
                $table->dropForeign(['preferred_shelter_id']);
                $table->dropColumn('preferred_shelter_id');
            });
        }
    }
};
