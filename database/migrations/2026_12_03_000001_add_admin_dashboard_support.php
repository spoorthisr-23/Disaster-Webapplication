<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add guarded user activation flag and administrative activity log table.
     */
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (!Schema::hasColumn('users', 'is_active')) {
                    $table->boolean('is_active')->default(true)->after('role');
                }
                if (!Schema::hasColumn('users', 'shelter_id')) {
                    $table->unsignedInteger('shelter_id')->nullable()->after('organization_id');
                }
            });
        }

        if (!Schema::hasTable('admin_activity_logs')) {
            Schema::create('admin_activity_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('actor_user_id')->nullable();
                $table->string('action', 100);
                $table->string('entity_type', 60);
                $table->string('entity_id', 60)->nullable();
                $table->string('summary', 500);
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
                $table->index(['entity_type', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_activity_logs');

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'is_active')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('is_active');
            });
        }
    }
};
