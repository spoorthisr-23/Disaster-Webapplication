<?php

namespace Tests\Feature;

use App\Models\EmergencyRequest;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AndroidSchemaMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_core_tables_have_android_columns_and_new_workflow_tables_exist(): void
    {
        $this->assertTrue(Schema::hasColumns('users', ['role', 'organization_id', 'volunteer_id']));
        $this->assertTrue(Schema::hasColumns('volunteers', [
            'volunteer_id', 'user_id', 'volunteer_code', 'experience_years',
            'current_latitude', 'current_longitude', 'location_shared_at',
        ]));
        $this->assertTrue(Schema::hasColumns('emergency_requests', [
            'request_number', 'client_message_id', 'latitude', 'longitude',
            'assigned_volunteer_id', 'source', 'hop_count', 'captured_at', 'received_at', 'synced_at',
        ]));
        $this->assertTrue(Schema::hasColumns('disaster_events', ['started_at', 'ended_at']));
        $this->assertTrue(Schema::hasColumns('shelters', [
            'camp_type', 'address', 'has_food', 'has_water', 'has_medical',
        ]));

        $this->assertTrue(Schema::hasTable('volunteer_assignments'));
        $this->assertTrue(Schema::hasTable('emergency_request_status_histories'));
        $this->assertTrue(Schema::hasTable('offline_sync_records'));
        $this->assertTrue(Schema::hasTable('volunteer_activity_reports'));
    }

    public function test_anonymous_sos_and_volunteer_user_linking_work_on_migrated_schema(): void
    {
        $user = User::create([
            'name' => 'Asha Volunteer',
            'email' => 'asha@example.org',
            'password' => Hash::make('Secret123!'),
            'role' => 'volunteer',
        ]);

        $volunteer = Volunteer::create([
            'user_id' => $user->id,
            'volunteer_code' => 'VOL-2026-0001',
            'name' => 'Asha Volunteer',
            'phone' => '9876543210',
            'skills' => 'First Aid, Rescue',
            'experience_years' => 3,
            'is_available' => true,
        ]);

        $user->update(['volunteer_id' => $volunteer->volunteer_id]);

        $this->assertSame($volunteer->volunteer_id, $user->fresh()->volunteer?->volunteer_id);
        $this->assertTrue($user->isVolunteer());

        $sos = EmergencyRequest::create([
            'request_number' => 'DMS-SOS-2026-00001',
            'client_message_id' => '550e8400-e29b-41d4-a716-446655440000',
            'request_type' => 'SOS',
            'description' => 'Need urgent rescue',
            'latitude' => 12.9715987,
            'longitude' => 77.5945627,
            'status' => 'submitted',
            'source' => 'android_sos',
            'hop_count' => 0,
            'captured_at' => now()->subMinute(),
            'received_at' => now(),
        ]);

        $this->assertNull($sos->disaster_event_id);
        $this->assertNull($sos->requester_name);
        $this->assertSame('DMS-SOS-2026-00001', $sos->tracking_code);
    }
}
