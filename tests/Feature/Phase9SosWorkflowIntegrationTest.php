<?php

namespace Tests\Feature;

use App\Models\CampInventory;
use App\Models\EmergencyRequest;
use App\Models\Organization;
use App\Models\Resource;
use App\Models\Shelter;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase9SosWorkflowIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config()->set('routing.cache_ttl_seconds', 0);
        config()->set('resource_collection.base_prep_minutes', 5.0);
        config()->set('resource_collection.per_item_minutes', 2.0);
        config()->set('resource_collection.per_unit_minutes', 0.5);
    }

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders()->withToken($token);
    }

    private function seedCampEnvironment(): array
    {
        $org = Organization::create([
            'name' => 'Phase 9 Relief Alliance',
            'type' => 'ngo',
            'registration_number' => 'PH9-ORG-' . uniqid(),
            'email' => 'org.ph9@example.org',
            'phone' => '+919000090000',
            'area' => 'Bengaluru Metro',
            'status' => 'active',
        ]);

        $camp = Shelter::create([
            'shelter_name' => 'Highland Heights Relief Camp',
            'camp_type' => 'relief_camp',
            'area' => 'Bengaluru East',
            'latitude' => 12.9850,
            'longitude' => 77.6100,
            'capacity' => 300,
            'current_occupancy' => 40,
            'status' => 'OPEN',
            'has_food' => true,
            'has_water' => true,
            'has_medical' => true,
            'organization_id' => $org->id,
        ]);

        $campAdmin = User::create([
            'name' => 'Camp Admin Highland',
            'email' => 'campadmin.ph9@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'camp_admin',
            'organization_id' => $org->id,
            'shelter_id' => $camp->shelter_id,
            'is_active' => true,
        ]);

        return compact('org', 'camp', 'campAdmin');
    }

    private function createVolunteer(array $attrs): array
    {
        $vol = Volunteer::create([
            'name' => $attrs['name'],
            'phone' => $attrs['phone'] ?? ('+9198000' . random_int(10000, 99999)),
            'skills' => $attrs['skills'] ?? 'Medical First Aid, Water Distribution',
            'experience_years' => $attrs['experience_years'] ?? 5,
            'assigned_area' => 'Bengaluru East',
            'organization_id' => $attrs['organization_id'],
            'shelter_id' => $attrs['shelter_id'],
            'is_available' => $attrs['is_available'] ?? true,
            'assignment_status' => $attrs['assignment_status'] ?? 'available',
            'current_latitude' => $attrs['lat'] ?? null,
            'current_longitude' => $attrs['lng'] ?? null,
            'location_shared_at' => $attrs['shared_at'] ?? null,
            'created_at' => now(),
        ]);

        $vol->forceFill(['volunteer_code' => 'VOL-2026-' . $vol->volunteer_id])->save();

        $user = User::create([
            'name' => $attrs['name'],
            'email' => $attrs['email'],
            'password' => Hash::make('Secret@123'),
            'role' => 'volunteer',
            'organization_id' => $attrs['organization_id'],
            'shelter_id' => $attrs['shelter_id'],
            'volunteer_id' => $vol->volunteer_id,
            'is_active' => $attrs['is_active'] ?? true,
        ]);

        $vol->forceFill(['user_id' => $user->id])->save();

        return ['volunteer' => $vol->fresh(), 'user' => $user];
    }

    public function test_complete_sos_end_to_end_workflow_from_citizen_intake_to_completion(): void
    {
        $env = $this->seedCampEnvironment();
        $org = $env['org'];
        $camp = $env['camp'];

        // Seed camp stock for water + medical resources
        $water = Resource::create([
            'item_name' => 'Drinking Water Pack (10L)',
            'category' => 'Water & Hydration',
            'quantity_available' => 500,
            'unit' => 'packs',
            'organization_id' => $org->id,
            'warehouse_location' => 'Depot A',
            'last_updated' => now(),
        ]);
        $medical = Resource::create([
            'item_name' => 'Trauma First Aid Kit',
            'category' => 'Medical Supplies',
            'quantity_available' => 200,
            'unit' => 'kits',
            'organization_id' => $org->id,
            'warehouse_location' => 'Medical Depot',
            'last_updated' => now(),
        ]);
        CampInventory::create(['shelter_id' => $camp->shelter_id, 'resource_id' => $water->resource_id, 'quantity' => 50]);
        CampInventory::create(['shelter_id' => $camp->shelter_id, 'resource_id' => $medical->resource_id, 'quantity' => 30]);

        // Volunteer A at camp: 6m road + handling-only collection => lowest total delivery time
        $volFastestTotal = $this->createVolunteer([
            'name' => 'Dr. Elena Fastest',
            'email' => 'elena.ph9@example.org',
            'organization_id' => $org->id,
            'shelter_id' => $camp->shelter_id,
            'lat' => 12.9850,
            'lng' => 77.6100,
            'shared_at' => now()->subMinutes(4),
        ]);

        // Volunteer B away from camp: faster direct road (4m) but must travel 8m to camp for supplies => higher total delivery time
        $volSlowerTotal = $this->createVolunteer([
            'name' => 'Ravi CloserRoad',
            'email' => 'ravi.ph9@example.org',
            'organization_id' => $org->id,
            'shelter_id' => $camp->shelter_id,
            'lat' => 12.9720,
            'lng' => 77.5950,
            'shared_at' => now()->subMinutes(4),
        ]);

        Http::fake([
            'router.project-osrm.org/route/v1/driving/77.610000,12.985000;77.594600,12.971600*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 2800, 'duration' => 360]],
            ], 200),
            'router.project-osrm.org/route/v1/driving/77.595000,12.972000;77.594600,12.971600*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 1200, 'duration' => 240]],
            ], 200),
            'router.project-osrm.org/route/v1/driving/77.595000,12.972000;77.610000,12.985000*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 3600, 'duration' => 480]],
            ], 200),
        ]);

        // 1-2. Affected person submits SOS with GPS coordinates, resources & count
        $sosIntake = $this->postJson('/api/v1/sos-requests', [
            'client_message_id' => 'phase9-e2e-sos-001',
            'emergency_type' => 'Medical & Water',
            'message' => 'Flash flooding near Indiranagar Metro.',
            'latitude' => 12.9716,
            'longitude' => 77.5946,
            'location_name' => 'Indiranagar Metro Gate 2',
            'priority' => 'critical',
            'people_affected' => 4,
            'required_resources' => ['water', 'medical'],
            'captured_at' => now()->toIso8601String(),
        ])
            ->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.latitude', 12.9716)
            ->assertJsonPath('data.longitude', 77.5946)
            ->assertJsonPath('data.associated_camp.shelter_id', $camp->shelter_id);

        $trackingCode = (string) $sosIntake->json('data.tracking_code');
        $this->assertStringStartsWith('DMS-SOS-', $trackingCode);

        $campToken = $env['campAdmin']->createToken('ca-ph9')->plainTextToken;

        // 3. Camp Admin receives SOS request & unread notification
        $sosList = $this->asToken($campToken)
            ->getJson('/api/camp-admin/sos-requests')
            ->assertStatus(200)
            ->assertJsonPath('sos_requests.0.tracking_code', $trackingCode)
            ->assertJsonPath('sos_requests.0.latitude', 12.9716)
            ->assertJsonPath('sos_requests.0.longitude', 77.5946)
            ->assertJsonPath('unread_notifications_count', 1);

        $sosId = (int) $sosList->json('sos_requests.0.id');

        $this->asToken($campToken)
            ->getJson('/api/camp-admin/notifications?unread_only=1')
            ->assertStatus(200)
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('notifications.0.tracking_code', $trackingCode);

        // 4-7. Nearby eligible volunteers identified, OSRM road travel & resource collection calculated, ranked by total delivery time
        $nearbyRes = $this->asToken($campToken)
            ->getJson("/api/camp-admin/sos-requests/{$sosId}/nearby-volunteers")
            ->assertStatus(200)
            ->assertJsonPath('criteria.ranking_strategy', 'smart_total_delivery_time')
            ->assertJsonPath('resource_collection.status', 'available')
            ->assertJsonPath('recommended_volunteer.volunteer_id', $volFastestTotal['volunteer']->volunteer_id);

        $vols = $nearbyRes->json('volunteers');
        $this->assertCount(2, $vols);
        $this->assertSame($volFastestTotal['volunteer']->volunteer_id, $vols[0]['volunteer_id']);
        $this->assertSame($volSlowerTotal['volunteer']->volunteer_id, $vols[1]['volunteer_id']);
        $this->assertLessThan(
            $vols[1]['total_estimated_delivery_time_seconds'],
            $vols[0]['total_estimated_delivery_time_seconds']
        );
        $this->assertNotNull($vols[0]['road_distance_km']);
        $this->assertNotNull($vols[0]['road_travel_time_minutes']);
        $this->assertNotNull($vols[0]['resource_collection_time_minutes']);

        // 8-9. Camp Admin assigns the top-ranked volunteer
        $assignRes = $this->asToken($campToken)
            ->postJson("/api/camp-admin/sos-requests/{$sosId}/assign-volunteer", [
                'volunteer_id' => $volFastestTotal['volunteer']->volunteer_id,
                'notes' => 'Carry trauma kit and 4 water packs.',
            ])
            ->assertStatus(201)
            ->assertJsonPath('sos_request.status', 'assigned')
            ->assertJsonPath('assignment.status', 'assigned')
            ->assertJsonCount(1, 'sos_request.assignment_history');

        $assignmentId = (int) $assignRes->json('assignment.id');

        // 10. Assigned volunteer receives notification & uniform dashboard/assignments payloads with victim GPS
        $volToken = $volFastestTotal['user']->createToken('vol-ph9')->plainTextToken;

        $this->asToken($volToken)
            ->getJson('/api/volunteer/notifications?unread_only=1')
            ->assertStatus(200)
            ->assertJsonPath('data.unread_count', 1)
            ->assertJsonPath('data.notifications.0.assignment_id', $assignmentId)
            ->assertJsonPath('data.notifications.0.tracking_code', $trackingCode)
            ->assertJsonPath('data.notifications.0.latitude', 12.9716)
            ->assertJsonPath('data.notifications.0.longitude', 77.5946)
            ->assertJsonPath('data.notifications.0.navigation_url', 'https://www.google.com/maps/dir/?api=1&destination=12.9716,77.5946');

        $this->asToken($volToken)
            ->getJson('/api/volunteer/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('data.assignments.0.id', $assignmentId)
            ->assertJsonPath('data.assignments.0.emergency_request.tracking_code', $trackingCode)
            ->assertJsonPath('data.assignments.0.emergency_request.navigation_url', 'https://www.google.com/maps/dir/?api=1&destination=12.9716,77.5946');

        $this->asToken($volToken)
            ->getJson('/api/volunteer/assignments')
            ->assertStatus(200)
            ->assertJsonPath('data.0.id', $assignmentId)
            ->assertJsonPath('data.0.emergency_request.tracking_code', $trackingCode);

        // Volunteer accepts -> starts duty -> completes rescue; status & availability sync cleanly
        $this->asToken($volToken)
            ->patchJson("/api/assignments/{$assignmentId}/accept")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'accepted');

        $this->asToken($volToken)
            ->postJson("/api/volunteer/assignments/{$assignmentId}/start-duty", [
                'note' => 'Arrived at Indiranagar Metro Gate 2.',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'in_progress');

        $this->asToken($volToken)
            ->patchJson("/api/assignments/{$assignmentId}/status", [
                'status' => 'completed',
                'note' => 'Families evacuated and supplies delivered.',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'completed');

        $this->assertDatabaseHas('volunteers', [
            'volunteer_id' => $volFastestTotal['volunteer']->volunteer_id,
            'is_available' => true,
            'assignment_status' => 'available',
            'current_activity' => null,
        ]);

        // Public SOS tracking reflects resolved state & complete transition history
        $trackRes = $this->getJson("/api/v1/sos-requests/{$trackingCode}")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'resolved')
            ->assertJsonPath('data.responder_assigned', true)
            ->assertJsonPath('data.assigned_volunteer_code', $volFastestTotal['volunteer']->volunteer_code);

        $toStatuses = array_column($trackRes->json('data.status_history') ?? [], 'to_status');
        $this->assertSame(['pending', 'assigned', 'accepted', 'in_progress', 'resolved'], $toStatuses);
    }

    public function test_sos_workflow_handles_invalid_coords_unavailable_volunteers_missing_resources_routing_failures_and_duplicate_attempts(): void
    {
        $env = $this->seedCampEnvironment();
        $org = $env['org'];
        $camp = $env['camp'];
        $campToken = $env['campAdmin']->createToken('ca-neg')->plainTextToken;

        // Seed 1 eligible volunteer + 3 ineligible volunteers (unavailable flag, offline status, deactivated user)
        $volEligible = $this->createVolunteer([
            'name' => 'Eligible Responder',
            'email' => 'elig.ph9@example.org',
            'organization_id' => $org->id,
            'shelter_id' => $camp->shelter_id,
            'lat' => 12.9850,
            'lng' => 77.6100,
            'shared_at' => now()->subMinutes(5),
        ]);
        $volUnavailable = $this->createVolunteer([
            'name' => 'Unavailable Flag Vol',
            'email' => 'unavail.ph9@example.org',
            'organization_id' => $org->id,
            'shelter_id' => $camp->shelter_id,
            'is_available' => false,
            'lat' => 12.9850,
            'lng' => 77.6100,
            'shared_at' => now()->subMinutes(5),
        ]);
        $volOffline = $this->createVolunteer([
            'name' => 'Offline Status Vol',
            'email' => 'offline.ph9@example.org',
            'organization_id' => $org->id,
            'shelter_id' => $camp->shelter_id,
            'is_available' => true,
            'assignment_status' => 'offline',
            'lat' => 12.9850,
            'lng' => 77.6100,
            'shared_at' => now()->subMinutes(5),
        ]);
        $volDisabled = $this->createVolunteer([
            'name' => 'Deactivated User Vol',
            'email' => 'disabled.ph9@example.org',
            'organization_id' => $org->id,
            'shelter_id' => $camp->shelter_id,
            'is_available' => true,
            'is_active' => false,
        ]);

        // 1. Invalid coordinates rejected cleanly (SOS intake, volunteer location share, nearby query, SOS without GPS)
        $this->postJson('/api/v1/sos-requests', [
            'client_message_id' => 'invalid-coords-001',
            'latitude' => 95.123,
            'longitude' => -200.5,
            'priority' => 'high',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['latitude', 'longitude']);

        $volToken = $volEligible['user']->createToken('vol-loc')->plainTextToken;
        $this->asToken($volToken)
            ->patchJson('/api/volunteer/location', [
                'latitude' => -91.0,
                'longitude' => 77.5946,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['latitude']);

        $noCoordsSos = EmergencyRequest::create([
            'request_number' => 'DMS-SOS-2026-99001',
            'request_type' => 'SOS',
            'emergency_type' => 'Rescue',
            'shelter_id' => $camp->shelter_id,
            'organization_id' => $org->id,
            'priority' => 'high',
            'status' => 'pending',
        ]);

        $this->asToken($campToken)
            ->getJson("/api/camp-admin/sos-requests/{$noCoordsSos->id}/nearby-volunteers")
            ->assertStatus(422);

        // Submit valid SOS with required resources that have NO stock in CampInventory -> missing resources check
        $validIntake = $this->postJson('/api/v1/sos-requests', [
            'client_message_id' => 'phase9-edge-sos-001',
            'emergency_type' => 'Medical & Food',
            'latitude' => 12.9716,
            'longitude' => 77.5946,
            'priority' => 'critical',
            'required_resources' => ['medical', 'food'],
        ])->assertStatus(201);

        $trackingCode = (string) $validIntake->json('data.tracking_code');

        // Idempotent duplicate SOS retry returns 200 without creating a second SOS record
        $this->postJson('/api/v1/sos-requests', [
            'client_message_id' => 'phase9-edge-sos-001',
            'emergency_type' => 'Medical & Food',
            'latitude' => 12.9716,
            'longitude' => 77.5946,
            'priority' => 'critical',
            'required_resources' => ['medical', 'food'],
        ])
            ->assertStatus(200)
            ->assertJsonPath('data.duplicate', true)
            ->assertJsonPath('data.tracking_code', $trackingCode);

        $sosId = (int) EmergencyRequest::where('request_number', $trackingCode)->value('id');

        // Query nearby with invalid coordinates param -> 422
        $this->asToken($campToken)
            ->getJson("/api/camp-admin/sos-requests/{$sosId}/nearby-volunteers?lat=120")
            ->assertStatus(422);

        // 2-4. Unavailable volunteers excluded, missing resources handled, OSRM routing failure returns route_unavailable
        Http::fake([
            'router.project-osrm.org/*' => function () {
                throw new ConnectionException('Simulated OSRM outage');
            },
        ]);

        $nearbyFailRes = $this->asToken($campToken)
            ->getJson("/api/camp-admin/sos-requests/{$sosId}/nearby-volunteers")
            ->assertStatus(200)
            ->assertJsonPath('criteria.excluded_unavailable', 3)
            ->assertJsonPath('criteria.route_unavailable_count', 1)
            ->assertJsonPath('resource_collection.status', 'unavailable')
            ->assertJsonPath('recommended_volunteer', null);

        $this->assertCount(1, $nearbyFailRes->json('volunteers'));
        $this->assertSame($volEligible['volunteer']->volunteer_id, $nearbyFailRes->json('volunteers.0.volunteer_id'));
        $this->assertSame('route_unavailable', $nearbyFailRes->json('volunteers.0.route_status'));
        $this->assertNull($nearbyFailRes->json('volunteers.0.road_distance_km'));
        $this->assertNull($nearbyFailRes->json('volunteers.0.estimated_travel_time_minutes'));
        $this->assertSame('unavailable', $nearbyFailRes->json('volunteers.0.resource_availability_status'));
        $this->assertSame('estimate_unavailable', $nearbyFailRes->json('volunteers.0.delivery_estimate_status'));

        // Assigning unavailable/offline/disabled volunteers directly is rejected (422)
        foreach ([$volUnavailable, $volOffline, $volDisabled] as $badVol) {
            $this->asToken($campToken)
                ->postJson("/api/camp-admin/sos-requests/{$sosId}/assign-volunteer", [
                    'volunteer_id' => $badVol['volunteer']->volunteer_id,
                ])
                ->assertStatus(422);
        }

        // Camp Admin still retains final decision and can manually assign eligible volunteer despite routing/stock unavailability
        $this->asToken($campToken)
            ->postJson("/api/camp-admin/sos-requests/{$sosId}/assign-volunteer", [
                'volunteer_id' => $volEligible['volunteer']->volunteer_id,
                'notes' => 'Manual dispatch despite OSRM outage.',
            ])
            ->assertStatus(201)
            ->assertJsonPath('sos_request.status', 'assigned');

        // 5. Duplicate assignment attempts rejected with 409 Conflict (same SOS and busy volunteer on another SOS)
        $volSpare = $this->createVolunteer([
            'name' => 'Spare Volunteer',
            'email' => 'spare.ph9@example.org',
            'organization_id' => $org->id,
            'shelter_id' => $camp->shelter_id,
        ]);

        $this->asToken($campToken)
            ->postJson("/api/camp-admin/sos-requests/{$sosId}/assign-volunteer", [
                'volunteer_id' => $volSpare['volunteer']->volunteer_id,
            ])
            ->assertStatus(409);

        $this->asToken($campToken)
            ->postJson("/api/camp-admin/sos-requests/{$noCoordsSos->id}/assign-volunteer", [
                'volunteer_id' => $volEligible['volunteer']->volunteer_id,
            ])
            ->assertStatus(409);
    }
}
