<?php

namespace Tests\Feature;

use App\Models\EmergencyRequest;
use App\Models\Organization;
use App\Models\Shelter;
use App\Models\User;
use App\Models\Volunteer;
use App\Models\VolunteerAssignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ResolvedSosHandlingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config()->set('routing.cache_ttl_seconds', 0);
    }

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders()->withToken($token);
    }

    private function seedActors(): array
    {
        $org = Organization::create([
            'name' => 'Bengaluru Relief Org',
            'type' => 'ngo',
            'registration_number' => 'RES-ORG-' . uniqid(),
            'email' => 'org.res@example.org',
            'phone' => '9000010000',
            'area' => 'Bengaluru',
            'status' => 'active',
        ]);

        $otherOrg = Organization::create([
            'name' => 'External Relief Org',
            'type' => 'ngo',
            'registration_number' => 'RES-OTHER-' . uniqid(),
            'email' => 'other.res@example.org',
            'phone' => '9000010001',
            'area' => 'Mysuru',
            'status' => 'active',
        ]);

        $camp = Shelter::create([
            'shelter_name' => 'Highland Heights Recreation Center',
            'camp_type' => 'relief_camp',
            'area' => 'Highland Heights',
            'latitude' => 12.9716,
            'longitude' => 77.5946,
            'capacity' => 300,
            'current_occupancy' => 45,
            'status' => 'OPEN',
            'organization_id' => $org->id,
        ]);

        $otherCamp = Shelter::create([
            'shelter_name' => 'Mysuru Relief Camp',
            'camp_type' => 'relief_camp',
            'area' => 'Mysuru',
            'latitude' => 12.2958,
            'longitude' => 76.6394,
            'capacity' => 200,
            'current_occupancy' => 20,
            'status' => 'OPEN',
            'organization_id' => $otherOrg->id,
        ]);

        $campAdmin = User::create([
            'name' => 'Camp Admin Highland',
            'email' => 'camp.res@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'camp_admin',
            'organization_id' => $org->id,
            'shelter_id' => $camp->shelter_id,
            'is_active' => true,
        ]);

        $otherCampAdmin = User::create([
            'name' => 'Camp Admin Other',
            'email' => 'othercamp.res@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'camp_admin',
            'organization_id' => $otherOrg->id,
            'shelter_id' => $otherCamp->shelter_id,
            'is_active' => true,
        ]);

        $orgUser = User::create([
            'name' => 'Org Coordinator',
            'email' => 'orgcoord.res@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'organization',
            'organization_id' => $org->id,
            'is_active' => true,
        ]);

        $vol1User = User::create([
            'name' => 'Sakshi Kiragi',
            'email' => 'sakshi.res@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'volunteer',
            'organization_id' => $org->id,
            'shelter_id' => $camp->shelter_id,
            'is_active' => true,
        ]);
        $vol1 = Volunteer::create([
            'user_id' => $vol1User->id,
            'volunteer_code' => 'VOL-2026-210001',
            'name' => 'Sakshi Kiragi',
            'phone' => '9480601195',
            'skills' => 'First aid, Medical',
            'organization_id' => $org->id,
            'shelter_id' => $camp->shelter_id,
            'is_available' => true,
            'assignment_status' => 'available',
            'current_latitude' => 12.9235,
            'current_longitude' => 77.5278,
            'location_shared_at' => now()->subMinutes(5),
        ]);
        $vol1User->update(['volunteer_id' => $vol1->volunteer_id]);

        $vol2User = User::create([
            'name' => 'Spoorthi S R',
            'email' => 'spoorthi.res@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'volunteer',
            'organization_id' => $org->id,
            'shelter_id' => $camp->shelter_id,
            'is_active' => true,
        ]);
        $vol2 = Volunteer::create([
            'user_id' => $vol2User->id,
            'volunteer_code' => 'VOL-2026-150001',
            'name' => 'Spoorthi S R',
            'phone' => '9480601196',
            'skills' => 'Food Distribution, Water',
            'organization_id' => $org->id,
            'shelter_id' => $camp->shelter_id,
            'is_available' => true,
            'assignment_status' => 'available',
            'current_latitude' => 12.9310,
            'current_longitude' => 77.5350,
            'location_shared_at' => now()->subMinutes(5),
        ]);
        $vol2User->update(['volunteer_id' => $vol2->volunteer_id]);

        return [
            'org' => $org,
            'otherOrg' => $otherOrg,
            'camp' => $camp,
            'otherCamp' => $otherCamp,
            'campToken' => $campAdmin->createToken('test')->plainTextToken,
            'otherCampToken' => $otherCampAdmin->createToken('test')->plainTextToken,
            'orgToken' => $orgUser->createToken('test')->plainTextToken,
            'campAdmin' => $campAdmin,
            'vol1' => $vol1,
            'vol2' => $vol2,
        ];
    }

    public function test_active_sos_with_none_single_and_multiple_volunteers_preserves_nearby_and_active_responders(): void
    {
        Http::fake([
            'router.project-osrm.org/*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 1200, 'duration' => 240]],
            ], 200),
        ]);

        $fx = $this->seedActors();

        // 1. Active SOS with no volunteer
        $sosUnassigned = EmergencyRequest::create([
            'request_number' => 'DMS-SOS-ACTIVE-NONE',
            'request_type' => 'SOS',
            'emergency_type' => 'Medical',
            'description' => 'Unassigned active SOS',
            'required_resources' => ['medical', 'water'],
            'latitude' => 12.9235,
            'longitude' => 77.5279,
            'location_name' => 'West Bengaluru',
            'shelter_id' => $fx['camp']->shelter_id,
            'organization_id' => $fx['org']->id,
            'priority' => 'Critical',
            'people_affected' => 1,
            'status' => 'pending',
        ]);

        $this->asToken($fx['campToken'])
            ->getJson('/api/camp-admin/sos-requests')
            ->assertStatus(200)
            ->assertJsonPath('sos_requests.0.tracking_code', 'DMS-SOS-ACTIVE-NONE')
            ->assertJsonPath('sos_requests.0.is_terminal', false)
            ->assertJsonCount(0, 'sos_requests.0.assigned_volunteers')
            ->assertJsonPath('sos_requests.0.assigned_volunteer', null);

        $this->asToken($fx['campToken'])
            ->getJson("/api/camp-admin/sos-requests/{$sosUnassigned->id}/nearby-volunteers")
            ->assertStatus(200)
            ->assertJsonPath('recommended_volunteer.volunteer_id', $fx['vol1']->volunteer_id);

        $this->asToken($fx['orgToken'])
            ->getJson("/api/organization/sos-requests/{$sosUnassigned->id}/nearby-volunteers")
            ->assertStatus(200)
            ->assertJsonPath('recommended_volunteer.volunteer_id', $fx['vol1']->volunteer_id);

        // 2. Active SOS with single assigned volunteer
        $this->asToken($fx['campToken'])
            ->postJson("/api/camp-admin/sos-requests/{$sosUnassigned->id}/assign-volunteer", [
                'volunteer_id' => $fx['vol1']->volunteer_id,
                'assistance_category' => 'medical',
                'notes' => 'Primary medical responder',
            ])
            ->assertStatus(201);

        $this->asToken($fx['campToken'])
            ->getJson('/api/camp-admin/sos-requests')
            ->assertStatus(200)
            ->assertJsonPath('sos_requests.0.is_terminal', false)
            ->assertJsonCount(1, 'sos_requests.0.assigned_volunteers')
            ->assertJsonPath('sos_requests.0.assigned_volunteers.0.volunteer_id', $fx['vol1']->volunteer_id);

        // 3. Active SOS with multiple volunteers (and when one finishes while SOS remains active, only active stays in assigned_volunteers)
        $this->asToken($fx['orgToken'])
            ->postJson("/api/organization/sos-requests/{$sosUnassigned->id}/assign-volunteer", [
                'volunteer_id' => $fx['vol2']->volunteer_id,
                'assistance_category' => 'water',
                'notes' => 'Secondary water responder',
            ])
            ->assertStatus(201);

        $this->asToken($fx['orgToken'])
            ->getJson('/api/organization/sos-requests')
            ->assertStatus(200)
            ->assertJsonCount(2, 'sos_requests.0.assigned_volunteers')
            ->assertJsonCount(2, 'sos_requests.0.assignment_history');

        // Mark vol1's assignment completed while SOS stays in_progress
        VolunteerAssignment::where('emergency_request_id', $sosUnassigned->id)
            ->where('volunteer_id', $fx['vol1']->volunteer_id)
            ->update(['status' => 'completed', 'completed_at' => now()]);

        $this->asToken($fx['campToken'])
            ->getJson('/api/camp-admin/sos-requests')
            ->assertStatus(200)
            ->assertJsonCount(1, 'sos_requests.0.assigned_volunteers')
            ->assertJsonPath('sos_requests.0.assigned_volunteers.0.volunteer_id', $fx['vol2']->volunteer_id)
            ->assertJsonCount(2, 'sos_requests.0.assignment_history');
    }

    public function test_resolved_sos_hides_active_responders_preserves_history_and_blocks_nearby_dispatch_and_recommendations(): void
    {
        Http::fake([
            'router.project-osrm.org/*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 1200, 'duration' => 240]],
            ], 200),
        ]);

        $fx = $this->seedActors();

        // Scenario 4: Resolved SOS with completed assignment
        $resolvedSos = EmergencyRequest::create([
            'request_number' => 'DMS-SOS-2026-1014211',
            'request_type' => 'SOS',
            'emergency_type' => 'Aid',
            'description' => 'Aid completed and resolved',
            'latitude' => 12.92350,
            'longitude' => 77.52788,
            'location_name' => 'GPS Distress',
            'shelter_id' => $fx['camp']->shelter_id,
            'organization_id' => $fx['org']->id,
            'assigned_volunteer_id' => $fx['vol1']->volunteer_id,
            'priority' => 'Critical',
            'people_affected' => 1,
            'status' => 'resolved',
        ]);

        VolunteerAssignment::create([
            'volunteer_id' => $fx['vol1']->volunteer_id,
            'emergency_request_id' => $resolvedSos->id,
            'shelter_id' => $fx['camp']->shelter_id,
            'assignment_type' => 'emergency_request',
            'status' => 'completed',
            'notes' => 'Approved and dispatched by Camp Admin (Highland Heights Recreation Center).',
            'assigned_by' => $fx['campAdmin']->id,
            'assigned_at' => now()->subMinutes(40),
            'responded_at' => now()->subMinutes(20),
            'completed_at' => now()->subMinutes(5),
        ]);

        // Scenario 5: Resolved SOS with historical cancelled + completed assignments and no active assignments
        $historicalSos = EmergencyRequest::create([
            'request_number' => 'DMS-SOS-2026-HIST',
            'request_type' => 'SOS',
            'emergency_type' => 'Medical',
            'description' => 'Historical resolved SOS',
            'latitude' => 12.92360,
            'longitude' => 77.52790,
            'location_name' => 'Highland Sector',
            'shelter_id' => $fx['camp']->shelter_id,
            'organization_id' => $fx['org']->id,
            'priority' => 'High',
            'people_affected' => 2,
            'status' => 'resolved',
        ]);

        VolunteerAssignment::create([
            'volunteer_id' => $fx['vol2']->volunteer_id,
            'emergency_request_id' => $historicalSos->id,
            'shelter_id' => $fx['camp']->shelter_id,
            'assignment_type' => 'emergency_request',
            'status' => 'cancelled',
            'rejection_reason' => 'Reassigned to another volunteer',
            'assigned_by' => $fx['campAdmin']->id,
            'assigned_at' => now()->subHour(),
            'completed_at' => now()->subMinutes(50),
        ]);

        VolunteerAssignment::create([
            'volunteer_id' => $fx['vol1']->volunteer_id,
            'emergency_request_id' => $historicalSos->id,
            'shelter_id' => $fx['camp']->shelter_id,
            'assignment_type' => 'emergency_request',
            'status' => 'completed',
            'notes' => 'Completed medical assistance',
            'assigned_by' => $fx['campAdmin']->id,
            'assigned_at' => now()->subMinutes(45),
            'completed_at' => now()->subMinutes(10),
        ]);

        // Camp Admin payload: active responders must be empty while Assignment History retains completed/cancelled records
        $campResp = $this->asToken($fx['campToken'])
            ->getJson('/api/camp-admin/sos-requests')
            ->assertStatus(200);

        $campRows = collect($campResp->json('sos_requests'))->keyBy('id');
        $this->assertTrue($campRows[$resolvedSos->id]['is_terminal']);
        $this->assertTrue($campRows[$resolvedSos->id]['is_resolved']);
        $this->assertSame([], $campRows[$resolvedSos->id]['assigned_volunteers']);
        $this->assertNull($campRows[$resolvedSos->id]['assigned_volunteer']);
        $this->assertCount(1, $campRows[$resolvedSos->id]['assignment_history']);
        $this->assertSame('Sakshi Kiragi', $campRows[$resolvedSos->id]['assignment_history'][0]['volunteer_name']);
        $this->assertSame('completed', $campRows[$resolvedSos->id]['assignment_history'][0]['status']);

        $this->assertSame([], $campRows[$historicalSos->id]['assigned_volunteers']);
        $this->assertCount(2, $campRows[$historicalSos->id]['assignment_history']);

        // Organization Admin payload: active responders empty, Assignment History preserves completed/historical volunteers
        $orgResp = $this->asToken($fx['orgToken'])
            ->getJson('/api/organization/sos-requests')
            ->assertStatus(200);

        $orgRows = collect($orgResp->json('sos_requests'))->keyBy('id');
        $this->assertTrue($orgRows[$resolvedSos->id]['is_terminal']);
        $this->assertTrue($orgRows[$resolvedSos->id]['is_resolved']);
        $this->assertSame([], $orgRows[$resolvedSos->id]['assigned_volunteers']);
        $this->assertCount(1, $orgRows[$resolvedSos->id]['assignment_history']);
        $this->assertSame('Sakshi Kiragi', $orgRows[$resolvedSos->id]['assignment_history'][0]['volunteer_name']);
        $this->assertSame('completed', $orgRows[$resolvedSos->id]['assignment_history'][0]['status']);

        $this->assertSame([], $orgRows[$historicalSos->id]['assigned_volunteers']);
        $this->assertCount(2, $orgRows[$historicalSos->id]['assignment_history']);

        // Resolved SOS cannot run Find Nearby Volunteers, Recommend Camp, or Assign Volunteer
        $this->asToken($fx['campToken'])
            ->getJson("/api/camp-admin/sos-requests/{$resolvedSos->id}/nearby-volunteers")
            ->assertStatus(422);

        $this->asToken($fx['orgToken'])
            ->getJson("/api/organization/sos-requests/{$resolvedSos->id}/nearby-volunteers")
            ->assertStatus(422);

        $this->asToken($fx['campToken'])
            ->getJson("/api/v1/emergency-alerts/{$resolvedSos->id}/nearby-volunteers")
            ->assertStatus(422);

        $this->asToken($fx['campToken'])
            ->postJson('/api/camp-admin/recommendations', [
                'emergency_request_id' => $resolvedSos->id,
                'recommendation_note' => 'Should be blocked on resolved SOS',
            ])
            ->assertStatus(422);

        $this->asToken($fx['campToken'])
            ->postJson("/api/camp-admin/sos-requests/{$resolvedSos->id}/assign-volunteer", [
                'volunteer_id' => $fx['vol2']->volunteer_id,
            ])
            ->assertStatus(422);

        $this->asToken($fx['orgToken'])
            ->postJson("/api/organization/sos-requests/{$resolvedSos->id}/assign-volunteer", [
                'volunteer_id' => $fx['vol2']->volunteer_id,
            ])
            ->assertStatus(422);

        // No OSRM routing calls should have been triggered for resolved SOS lookups
        Http::assertNothingSent();

        // Authorization boundaries remain enforced (other camp admin gets 403)
        $this->asToken($fx['otherCampToken'])
            ->getJson("/api/camp-admin/sos-requests/{$resolvedSos->id}/nearby-volunteers")
            ->assertStatus(403);
    }
}
