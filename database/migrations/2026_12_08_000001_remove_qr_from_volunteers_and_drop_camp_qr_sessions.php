<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Remove QR verification artifacts: drop camp_qr_session_id from volunteer_attendances,
     * drop camp_qr_sessions table, and drop qr_token from volunteers.
     */
    public function up(): void
    {
        if (Schema::hasTable('volunteer_attendances')) {
            if (Schema::hasColumn('volunteer_attendances', 'camp_qr_session_id')) {
                Schema::table('volunteer_attendances', function (Blueprint $table) {
                    if (Schema::hasIndex('volunteer_attendances', 'uniq_camp_qr_session_volunteer')) {
                        $table->dropUnique('uniq_camp_qr_session_volunteer');
                    }
                    $table->dropForeign(['camp_qr_session_id']);
                    $table->dropColumn('camp_qr_session_id');
                });
            }

            DB::table('volunteer_attendances')
                ->whereIn('verification_method', ['qr', 'camp_qr'])
                ->update(['verification_method' => 'pin']);

            Schema::table('volunteer_attendances', function (Blueprint $table) {
                $table->string('verification_method', 20)->default('pin')->change();
            });
        }

        Schema::dropIfExists('camp_qr_sessions');

        if (Schema::hasTable('volunteers') && Schema::hasColumn('volunteers', 'qr_token')) {
            Schema::table('volunteers', function (Blueprint $table) {
                if (Schema::hasIndex('volunteers', 'volunteers_qr_token_unique')) {
                    $table->dropUnique('volunteers_qr_token_unique');
                }
                $table->dropColumn('qr_token');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('volunteers') && ! Schema::hasColumn('volunteers', 'qr_token')) {
            Schema::table('volunteers', function (Blueprint $table) {
                $table->string('qr_token', 80)->nullable()->unique()->after('volunteer_code');
            });
        }
    }
};
