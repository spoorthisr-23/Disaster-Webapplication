<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add reserved_quantity tracking to camp_inventories and create transactional
     * inventory_reservations table to prevent negative or duplicate deductions.
     */
    public function up(): void
    {
        if (Schema::hasTable('camp_inventories') && ! Schema::hasColumn('camp_inventories', 'reserved_quantity')) {
            Schema::table('camp_inventories', function (Blueprint $table) {
                $table->unsignedInteger('reserved_quantity')->default(0)->after('quantity');
            });
        }

        if (! Schema::hasTable('inventory_reservations')) {
            Schema::create('inventory_reservations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('volunteer_assignment_id');
                $table->unsignedBigInteger('emergency_request_id')->nullable();
                $table->unsignedInteger('shelter_id');
                $table->unsignedInteger('resource_id');
                $table->unsignedInteger('reserved_quantity');
                $table->string('status', 20)->default('reserved'); // reserved | released | deducted
                $table->timestamp('reserved_at')->nullable();
                $table->timestamp('released_at')->nullable();
                $table->timestamp('deducted_at')->nullable();
                $table->timestamps();

                $table->foreign('volunteer_assignment_id', 'inv_res_assignment_fk')
                    ->references('id')->on('volunteer_assignments')->cascadeOnDelete();
                $table->foreign('emergency_request_id', 'inv_res_emergency_fk')
                    ->references('id')->on('emergency_requests')->nullOnDelete();
                $table->foreign('shelter_id', 'inv_res_shelter_fk')
                    ->references('shelter_id')->on('shelters')->cascadeOnDelete();
                $table->foreign('resource_id', 'inv_res_resource_fk')
                    ->references('resource_id')->on('resources')->cascadeOnDelete();

                $table->unique(['volunteer_assignment_id', 'resource_id'], 'inv_res_assign_resource_unique');
                $table->index(['shelter_id', 'status'], 'inv_res_shelter_status_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_reservations');

        if (Schema::hasTable('camp_inventories') && Schema::hasColumn('camp_inventories', 'reserved_quantity')) {
            Schema::table('camp_inventories', function (Blueprint $table) {
                $table->dropColumn('reserved_quantity');
            });
        }
    }
};
