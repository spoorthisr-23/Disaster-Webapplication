<?php

namespace Tests\Feature;

use App\Models\DisasterEvent;
use App\Models\EmergencyRequest;
use App\Models\Organization;
use App\Models\Shelter;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DisasterEventsSheltersAndAssignmentsTest extends TestCase
{
    use RefreshDatabase;

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    private function createOrgAdmin(): User
    {
        $org = Organization::create([
            'name' => 'Rapid Relief Org',
            'type' => 'ngo',
            'registration_number' => 'REG-REL-100',
            'email' => 'contact@rapidrelief.org',
            'phone' => '9800012345',
            'area' => 'South Zone',
            'status' => 'active',
        ]);

        return User::create([
            'name' => 'Org Coordinator',
            'email' => 'coord@rapidrelief.org',
            'password' => Hash::make('CoordPass#123'),
            'role' => 'organization',
            'organization_id' => $org->id,
        ]);
    }

    private function registerVolunteer(string $email, string $name, ?int $organizationId = null): array
    {
        $payload = [
            'name' => $name,
            'email' => $email,
            'password' => 'VolPass#2026',
            'password_confirmation' => 'VolPass#2026',
            'phone' => '9888877777',
            'skills' => 'First Aid, Rescue',
        ];
        if ($organizationId !== null) {
            $payload['organization_id'] = $organizationId;
        }

        $resp = $this->postJson('/api/volunteer/register', $payload)->assertStatus(201);

        return [
            'token' => $resp->json('data.token'),
            'volunteer_id' => $resp->json('data.volunteer.volunteer_id'),
        ];
    }

    public function test_disaster_events_and_nearby_shelters_endpoints(): void
    {
        $orgUser = $this->createOrgAdmin();
        $vol = $this->registerVolunteer('vol1@example.org', 'Kiran');

        // Volunteer cannot create disaster events (403)
        $this->asToken($vol['token'])
            ->postJson('/api/v1/disaster-events', [
                'title' => 'River Flood',
                'type' => 'flood',
                'severity' => 'high',
                'location_name' => 'River Bank',
            ])->assertStatus(403);

        // Organization admin can create event
        $this->asToken($orgUser->createToken('web')->plainTextToken)
            ->postJson('/api/v1/disaster-events', [
                'title' => 'Cauvery Flood 2026',
                'type' => 'flood',
                'severity' => 'critical',
                'status' => 'active',
                'location_name' => 'South Basin',
                'latitude' => 12.90,
                'longitude' => 77.50,
                'radius_km' => 15,
            ])->assertStatus(201)->assertJsonPath('data.status', 'active');

        $this->getJson('/api/v1/disaster-events?status=active')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data');

        // Nearby shelters Haversine ordering
        $near = Shelter::create([
            'shelter_name' => 'Near Relief Camp',
            'camp_type' => 'relief_camp',
            'area' => 'Zone A',
            'latitude' => 12.9720,
            'longitude' => 77.5950,
            'capacity' => 100,
            'current_occupancy' => 20,
            'status' => 'OPEN',
            'organization_id' => $orgUser->organization_id,
            'has_food' => true,
            'has_water' => true,
            'has_medical' => true,
        ]);

        Shelter::create([
            'shelter_name' => 'Far Relief Camp',
            'camp_type' => 'shelter',
            'area' => 'Zone B',
            'latitude' => 13.0800,
            'longitude' => 77.7000,
            'capacity' => 150,
            'current_occupancy' => 10,
            'status' => 'OPEN',
            'organization_id' => $orgUser->organization_id,
        ]);

        $nearby = $this->getJson('/api/v1/shelters/nearby?lat=12.9716&lng=77.5946&radius_km=50')
            ->assertStatus(200)
            ->assertJsonCount(2, 'data');

        $this->assertSame('Near Relief Camp', $nearby->json('data.0.shelter_name'));

        // Occupancy update respects capacity and toggles FULL
        $orgToken = $orgUser->createToken('org')->plainTextToken;
        $this->asToken($orgToken)
            ->patchJson("/api/v1/shelters/{$near->shelter_id}/occupancy", ['current_occupancy' => 150])
            ->assertStatus(422);

        $this->asToken($orgToken)
            ->patchJson("/api/v1/shelters/{$near->shelter_id}/occupancy", ['current_occupancy' => 100])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'FULL');
    }

    public function test_full_assignment_conflict_prevention_lifecycle_camps_and_reports(): void
    {
        $orgUser = $this->createOrgAdmin();
        $orgToken = $orgUser->createToken('org-admin')->plainTextToken;

        $camp = Shelter::create([
            'shelter_name' => 'Alpha Medical Camp',
            'camp_type' => 'relief_camp',
            'area' => 'East Sector',
            'latitude' => 12.9716,
            'longitude' => 77.5946,
            'capacity' => 80,
            'current_occupancy' => 10,
            'status' => 'OPEN',
            'organization_id' => $orgUser->organization_id,
        ]);

        $volA = $this->registerVolunteer('vola@example.org', 'Volunteer A', $orgUser->organization_id);
        $volB = $this->registerVolunteer('volb@example.org', 'Volunteer B', $orgUser->organization_id);

        $sos1 = $this->postJson('/api/emergency-alerts', [
            'client_message_id' => 'sos-assign-001',
            'alert_type' => 'SOS',
            'message' => 'Medical evacuation needed',
            'latitude' => 12.9716,
            'longitude' => 77.5946,
        ])->assertStatus(201);

        $sos2 = $this->postJson('/api/emergency-alerts', [
            'client_message_id' => 'sos-assign-002',
            'alert_type' => 'SOS',
            'message' => 'Rooftop rescue needed',
            'latitude' => 12.9800,
            'longitude' => 77.6000,
        ])->assertStatus(201);

        $req1 = EmergencyRequest::where('request_number', $sos1->json('data.tracking_code'))->firstOrFail();
        $req2 = EmergencyRequest::where('request_number', $sos2->json('data.tracking_code'))->firstOrFail();

        // Assign Volunteer A to SOS 1
        $assign1 = $this->asToken($orgToken)
            ->postJson('/api/assignments', [
                'volunteer_id' => $volA['volunteer_id'],
                'assignment_type' => 'emergency_request',
                'emergency_request_id' => $req1->id,
                'notes' => 'Dispatch immediately',
            ])->assertStatus(201)->assertJsonPath('data.status', 'assigned');

        $assignmentId = $assign1->json('data.id');

        // Conflict guard prevents double-assigning busy Volunteer A or SOS 1
        $this->asToken($orgToken)
            ->postJson('/api/assignments', [
                'volunteer_id' => $volA['volunteer_id'],
                'assignment_type' => 'emergency_request',
                'emergency_request_id' => $req2->id,
            ])->assertStatus(409);

        // Volunteer B cannot accept Volunteer A's assignment (403)
        $this->asToken($volB['token'])
            ->patchJson("/api/assignments/{$assignmentId}/accept")
            ->assertStatus(403);

        // Volunteer A views, accepts, progresses, completes, and files report
        $this->asToken($volA['token'])
            ->getJson('/api/volunteer/assignments')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        $this->asToken($volA['token'])
            ->patchJson("/api/assignments/{$assignmentId}/accept")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'accepted');

        $this->asToken($volA['token'])
            ->patchJson("/api/assignments/{$assignmentId}/status", ['status' => 'in_progress'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'in_progress');

        $this->asToken($volA['token'])
            ->patchJson("/api/assignments/{$assignmentId}/status", ['status' => 'completed', 'note' => 'Victim rescued'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'completed');

        $this->assertSame('resolved', $req1->fresh()->status);

        $this->asToken($volA['token'])
            ->postJson('/api/volunteer/reports', [
                'assignment_id' => $assignmentId,
                'emergency_request_id' => $req1->id,
                'summary' => 'Evacuated victim safely to nearby medical camp.',
                'people_assisted' => 2,
                'resources_used' => 'First aid kit, stretcher',
            ])->assertStatus(201)->assertJsonPath('data.people_assisted', 2);

        // Track timeline shows submitted -> assigned -> accepted -> in_progress -> resolved
        $track = $this->getJson("/api/emergency-alerts/track/{$req1->request_number}")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'resolved');
        $this->assertCount(5, $track->json('data.status_history'));

        // Relief camp assignment & Volunteer B rejection flow
        $this->asToken($orgToken)
            ->postJson('/api/assignments', [
                'volunteer_id' => $volA['volunteer_id'],
                'assignment_type' => 'relief_camp',
                'shelter_id' => $camp->shelter_id,
            ])->assertStatus(201);

        $this->asToken($volA['token'])
            ->getJson('/api/volunteer/camps')
            ->assertStatus(200)
            ->assertJsonPath('data.0.shelter_name', 'Alpha Medical Camp');

        $assignB = $this->asToken($orgToken)
            ->postJson('/api/assignments', [
                'volunteer_id' => $volB['volunteer_id'],
                'assignment_type' => 'emergency_request',
                'emergency_request_id' => $req2->id,
            ])->assertStatus(201);

        $this->asToken($volB['token'])
            ->patchJson("/api/assignments/{$assignB->json('data.id')}/reject", [
                'rejection_reason' => 'Vehicle breakdown en route',
            ])->assertStatus(200)->assertJsonPath('data.status', 'rejected');

        $this->assertSame('pending', $req2->fresh()->status);
        $this->assertTrue((bool) Volunteer::find($volB['volunteer_id'])->is_available);
    }
}
