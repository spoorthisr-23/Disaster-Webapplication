<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create camp_qr_sessions (storing only SHA-256 hashes of 60s dynamic camp QR tokens)
     * and link volunteer_attendances to enforce single-use per volunteer per session.
     */
    public function up(): void
    {
        if (!Schema::hasTable('camp_qr_sessions')) {
            Schema::create('camp_qr_sessions', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('shelter_id');
                $table->unsignedBigInteger('created_by_user_id')->nullable();
                $table->string('token_hash', 64)->unique();
                $table->timestamp('expires_at');
                $table->timestamp('revoked_at')->nullable();
                $table->timestamps();

                $table->foreign('shelter_id')->references('shelter_id')->on('shelters')->cascadeOnDelete();
                $table->foreign('created_by_user_id')->references('id')->on('users')->nullOnDelete();

                $table->index(['shelter_id', 'expires_at']);
            });
        }

        if (Schema::hasTable('volunteer_attendances')) {
            Schema::table('volunteer_attendances', function (Blueprint $table) {
                if (!Schema::hasColumn('volunteer_attendances', 'camp_qr_session_id')) {
                    $table->unsignedBigInteger('camp_qr_session_id')->nullable()->after('verified_by_user_id');
                    $table->foreign('camp_qr_session_id')
                        ->references('id')
                        ->on('camp_qr_sessions')
                        ->nullOnDelete();
                    $table->unique(['camp_qr_session_id', 'volunteer_id'], 'uniq_camp_qr_session_volunteer');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('volunteer_attendances') && Schema::hasColumn('volunteer_attendances', 'camp_qr_session_id')) {
            Schema::table('volunteer_attendances', function (Blueprint $table) {
                $table->dropUnique('uniq_camp_qr_session_volunteer');
                $table->dropForeign(['camp_qr_session_id']);
                $table->dropColumn('camp_qr_session_id');
            });
        }

        Schema::dropIfExists('camp_qr_sessions');
    }
};
