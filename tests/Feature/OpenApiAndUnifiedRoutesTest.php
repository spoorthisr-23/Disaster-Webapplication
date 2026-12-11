<?php

namespace Tests\Feature;

use App\Models\DisasterEvent;
use App\Models\EmergencyRequest;
use App\Models\Organization;
use App\Models\Shelter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class OpenApiAndUnifiedRoutesTest extends TestCase
{
    use RefreshDatabase;

    public function test_openapi_ui_and_json_spec_are_served_and_valid(): void
    {
        $this->get('/docs/api')->assertStatus(200);

        $jsonResponse = $this->getJson('/docs/api.json')->assertStatus(200);
        $spec = $jsonResponse->json();

        $this->assertIsArray($spec);
        $this->assertStringStartsWith('3.1', (string) ($spec['openapi'] ?? ''));
        $this->assertSame('Disaster Relief Open API', $spec['info']['title'] ?? null);
        $serverUrls = array_column($spec['servers'] ?? [], 'url');
        $this->assertContains('https://webapp.wasmer.app/api', $serverUrls);
        $this->assertArrayHasKey('/v1/shelters', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/v1/disaster-events', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/emergency-alerts', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/v1/sos-requests', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/v1/sos-requests/{trackingCode}', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/v1/sos-requests/{trackingCode}/cancel', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/camp-admin/sos-requests', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/camp-admin/sos-requests/{id}/status', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/camp-admin/notifications', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/camp-admin/notifications/{notificationId}/read', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/camp-admin/notifications/read-all', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/camp-admin/sos-requests/{id}/nearby-volunteers', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/camp-admin/sos-requests/{id}/assign-volunteer', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/camp-admin/volunteers/{id}', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/camp-admin/assignments', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/v1/volunteers/nearby', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/v1/emergency-alerts/{id}/nearby-volunteers', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/volunteer/notifications', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/volunteer/dashboard', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/volunteer/assignments', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/volunteer/assignments/{id}/start-duty', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/assignments/{id}/accept', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/assignments/{id}/reject', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/assignments/{id}/status', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/volunteer/login', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/organization/shelter-requests', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/organization/camps', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/organization/camps/{id}', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/organization/camp-admins', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/organization/camp-admins/{id}/camp', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/organization/camp-admins/{id}/status', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/organization/supply-requests', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/organization/supply-requests/{id}', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/organization/supply-requests/{id}/approve', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/organization/supply-requests/{id}/reject', $spec['paths'] ?? []);
        $this->assertArrayHasKey('/organization/supply-requests/{id}/fulfill', $spec['paths'] ?? []);
    }

    public function test_organization_shelter_requests_route_is_handled_by_laravel_with_auth(): void
    {
        $this->postJson('/api/organization/shelter-requests', [
            'requested_capacity' => 50,
        ])->assertStatus(401);

        $org = Organization::create([
            'name' => 'Coastal Relief NGO',
            'type' => 'ngo',
            'registration_number' => 'REG-ORG-901',
            'email' => 'org901@example.org',
            'phone' => '+91-9000000901',
            'area' => 'Coastal Sector',
            'status' => 'active',
        ]);

        $user = User::create([
            'name' => 'Coastal Coordinator',
            'email' => 'coord901@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'organization',
            'organization_id' => $org->id,
        ]);

        DisasterEvent::create([
            'title' => 'Cyclone Alert',
            'slug' => 'cyclone-alert-901',
            'type' => 'Cyclone',
            'severity' => 'High',
            'status' => 'active',
            'location_name' => 'Coastal Sector',
        ]);

        $shelter = Shelter::create([
            'shelter_name' => 'Harbor Hall',
            'area' => 'Coastal Sector',
            'capacity' => 100,
            'current_occupancy' => 80,
            'status' => 'OPEN',
            'organization_id' => $org->id,
        ]);

        $token = $user->createToken('web')->plainTextToken;

        $resp = $this->withToken($token)->postJson('/api/organization/shelter-requests', [
            'request_type' => 'shelter_expansion',
            'shelter_id' => $shelter->shelter_id,
            'shelter_name' => $shelter->shelter_name,
            'requested_capacity' => 40,
            'area' => 'Coastal Sector',
            'reason' => 'Overflow from coastal evacuation.',
        ]);

        $resp->assertStatus(201)
            ->assertJsonPath('request.status', 'pending_approval')
            ->assertJsonPath('request.organization_id', $org->id)
            ->assertJsonPath('request.people_affected', 40);

        $this->withToken($token)
            ->getJson('/api/organization/dashboard')
            ->assertStatus(200)
            ->assertJsonCount(1, 'shelter_requests');
    }

    public function test_legacy_emergency_request_tracking_returns_expected_portal_payload(): void
    {
        $event = DisasterEvent::create([
            'title' => 'Flood Event',
            'slug' => 'flood-event-track',
            'type' => 'Flood',
            'severity' => 'High',
            'status' => 'active',
            'location_name' => 'River Zone',
        ]);

        $shelter = Shelter::create([
            'shelter_name' => 'River Gym',
            'area' => 'River Zone',
            'capacity' => 200,
            'current_occupancy' => 20,
            'status' => 'OPEN',
        ]);

        $req = EmergencyRequest::create([
            'request_number' => 'REQ-TEST-101',
            'disaster_event_id' => $event->id,
            'request_type' => 'Rescue',
            'description' => 'Need boat rescue.',
            'location_name' => 'River Bank',
            'shelter_id' => $shelter->shelter_id,
            'people_affected' => 4,
            'priority' => 'high',
            'status' => 'in_progress',
            'requester_name' => 'Ravi',
            'requester_phone' => '+91-9999999999',
        ]);

        $this->getJson("/api/emergency-requests/track/{$req->request_number}")
            ->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.request_number', 'REQ-TEST-101')
            ->assertJsonPath('data.current_step', 3)
            ->assertJsonPath('data.shelter_name', 'River Gym');

        $this->getJson('/api/emergency-requests/track/REQ-UNKNOWN-999')
            ->assertStatus(404)
            ->assertJsonPath('status', 'error');
    }

    public function test_cors_allows_configured_origin_and_blocks_wildcard(): void
    {
        $allowed = $this->withHeaders([
            'Origin' => 'https://webapp.wasmer.app',
            'Access-Control-Request-Method' => 'GET',
        ])->options('/api/v1/shelters');

        $allowed->assertHeader('Access-Control-Allow-Origin', 'https://webapp.wasmer.app');

        $disallowed = $this->withHeaders([
            'Origin' => 'https://untrusted-origin.example',
            'Access-Control-Request-Method' => 'GET',
        ])->options('/api/v1/shelters');

        $this->assertNotSame('*', $disallowed->headers->get('Access-Control-Allow-Origin'));
        $this->assertNull($disallowed->headers->get('Access-Control-Allow-Origin'));
    }
}
