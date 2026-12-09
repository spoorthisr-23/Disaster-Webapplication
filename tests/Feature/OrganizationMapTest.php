<?php

namespace Tests\Feature;

use App\Models\DisasterEvent;
use App\Models\EmergencyRequest;
use App\Models\Organization;
use App\Models\Resource;
use App\Models\Shelter;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrganizationMapTest extends TestCase
{
    use RefreshDatabase;

    public function test_organization_dashboard_requires_authentication(): void
    {
        $this->getJson('/api/organization/dashboard')
            ->assertStatus(401);
    }

    public function test_map_data_is_strictly_scoped_partitioned_and_pii_sanitized(): void
    {
        $orgA = Organization::create([
            'name' => 'Org Alpha Relief',
            'type' => 'ngo',
            'registration_number' => 'REG-ALPHA-01',
            'email' => 'alpha@relief.org',
            'phone' => '111-111-1111',
            'area' => 'Coastal Zone',
            'status' => 'active',
        ]);

        $orgB = Organization::create([
            'name' => 'Org Beta Relief',
            'type' => 'hospital',
            'registration_number' => 'REG-BETA-02',
            'email' => 'beta@relief.org',
            'phone' => '222-222-2222',
            'area' => 'Mountain Ridge',
            'status' => 'active',
        ]);

        $campA = Shelter::create([
            'shelter_name' => 'Alpha Relief Camp',
            'area' => 'Coastal Zone',
            'latitude' => 13.0800,
            'longitude' => 80.2700,
            'capacity' => 200,
            'current_occupancy' => 75,
            'status' => 'OPEN',
            'organization_id' => $orgA->id,
            'contact_person' => 'Secret Manager',
            'contact_phone' => '999-SECRET-01',
        ]);

        $closedCampA = Shelter::create([
            'shelter_name' => 'Alpha Evacuation Center',
            'area' => 'Coastal Zone',
            'latitude' => null,
            'longitude' => null,
            'capacity' => 100,
            'current_occupancy' => 0,
            'status' => 'CLOSED',
            'organization_id' => $orgA->id,
        ]);

        $shelterA = Shelter::create([
            'shelter_name' => 'St. Jude Shelter',
            'area' => 'Coastal Zone',
            'latitude' => 13.0604,
            'longitude' => 80.2810,
            'capacity' => 300,
            'current_occupancy' => 300,
            'status' => 'FULL',
            'organization_id' => $orgA->id,
        ]);

        // Foreign Org B shelter must NOT leak to Org A
        Shelter::create([
            'shelter_name' => 'Beta Base Camp',
            'area' => 'Mountain Ridge',
            'latitude' => 11.5000,
            'longitude' => 76.5000,
            'capacity' => 120,
            'current_occupancy' => 20,
            'status' => 'OPEN',
            'organization_id' => $orgB->id,
        ]);

        Resource::create([
            'item_name' => 'Water Packs',
            'category' => 'Water',
            'quantity_available' => 450,
            'unit' => 'packs',
            'warehouse_location' => 'Depot Coastal 1',
            'organization_id' => $orgA->id,
        ]);

        $eventA = DisasterEvent::create([
            'title' => 'Coastal Flood',
            'slug' => 'coastal-flood-test',
            'type' => 'Flood',
            'severity' => 'High',
            'status' => 'active',
            'location_name' => 'Coastal Zone',
            'latitude' => 13.0900,
            'longitude' => 80.2600,
            'radius_km' => 15,
            'affected_population' => 2500,
        ]);

        DisasterEvent::create([
            'title' => 'Mountain Landslide',
            'slug' => 'mountain-landslide-test',
            'type' => 'Landslide',
            'severity' => 'Critical',
            'status' => 'active',
            'location_name' => 'Mountain Ridge',
            'latitude' => 11.4000,
            'longitude' => 76.4000,
        ]);

        EmergencyRequest::create([
            'request_number' => 'REQ-ALPHA-99',
            'disaster_event_id' => $eventA->id,
            'request_type' => 'Medical',
            'location_name' => 'Coastal Sector 2',
            'shelter_id' => $campA->shelter_id,
            'organization_id' => $orgA->id,
            'people_affected' => 4,
            'priority' => 'high',
            'status' => 'pending',
            'requester_name' => 'Private Citizen Name',
            'requester_phone' => '9876543210',
        ]);

        Volunteer::create([
            'name' => 'Nurse Maya',
            'phone' => '888-PRIVATE-99',
            'skills' => 'First Aid',
            'assigned_area' => 'Coastal Zone',
            'organization_id' => $orgA->id,
            'shelter_id' => $campA->shelter_id,
            'is_available' => true,
            'assignment_status' => 'assigned',
        ]);

        $orgAUser = User::factory()->create([
            'role' => 'organization',
            'organization_id' => $orgA->id,
        ]);

        Sanctum::actingAs($orgAUser);

        $response = $this->getJson('/api/organization/dashboard')
            ->assertOk();

        $mapData = $response->json('map_data');

        // 1. Non-overlapping partition: 2 camps, 1 shelter (Org B excluded)
        $this->assertCount(2, $mapData['camps']);
        $this->assertCount(1, $mapData['shelters']);

        $activeCamp = collect($mapData['camps'])->firstWhere('shelter_id', $campA->shelter_id);
        $this->assertSame('Alpha Relief Camp', $activeCamp['camp_name']);
        $this->assertSame(125, $activeCamp['available_capacity']);
        $this->assertSame('Active', $activeCamp['activity_status']);
        $this->assertArrayNotHasKey('contact_phone', $activeCamp);

        $inactiveCamp = collect($mapData['camps'])->firstWhere('shelter_id', $closedCampA->shelter_id);
        $this->assertNull($inactiveCamp['latitude']);
        $this->assertNull($inactiveCamp['longitude']);
        $this->assertSame('Inactive', $inactiveCamp['activity_status']);

        $mappedShelter = $mapData['shelters'][0];
        $this->assertSame($shelterA->shelter_id, $mappedShelter['shelter_id']);
        $this->assertSame(0, $mappedShelter['available_capacity']);

        // 2. Resources remain honest text-only (no fabricated coordinates)
        $this->assertCount(1, $mapData['resources']);
        $this->assertNull($mapData['resources'][0]['latitude']);
        $this->assertSame('Depot Coastal 1', $mapData['resources'][0]['warehouse_location']);

        // 3. Disaster events & SOS scoped to Org A and stripped of PII
        $this->assertCount(1, $mapData['disaster_events']);
        $this->assertSame('Coastal Flood', $mapData['disaster_events'][0]['title']);

        $this->assertCount(1, $mapData['sos_requests']);
        $sos = $mapData['sos_requests'][0];
        $this->assertSame('REQ-ALPHA-99', $sos['request_number']);
        $this->assertSame('shelter', $sos['coordinate_source']);
        $this->assertArrayNotHasKey('requester_name', $sos);
        $this->assertArrayNotHasKey('requester_phone', $sos);

        // 4. Volunteers linked to mapped shelter without phone PII
        $this->assertCount(1, $mapData['volunteers']);
        $vol = $mapData['volunteers'][0];
        $this->assertSame('assigned_shelter', $vol['coordinate_source']);
        $this->assertArrayNotHasKey('phone', $vol);
    }

    public function test_organization_can_view_camp_and_volunteer_details_and_foreign_org_is_blocked(): void
    {
        $orgA = Organization::create([
            'name' => 'Org Alpha Detail',
            'type' => 'ngo',
            'registration_number' => 'REG-DET-01',
            'email' => 'det-a@relief.org',
            'phone' => '111-222-3333',
            'area' => 'Central Zone',
            'status' => 'active',
        ]);

        $orgB = Organization::create([
            'name' => 'Org Beta Detail',
            'type' => 'ngo',
            'registration_number' => 'REG-DET-02',
            'email' => 'det-b@relief.org',
            'phone' => '444-555-6666',
            'area' => 'South Zone',
            'status' => 'active',
        ]);

        $campA = Shelter::create([
            'shelter_name' => 'Alpha Relief Camp',
            'camp_type' => 'relief_camp',
            'area' => 'Central Zone',
            'address' => '12 Relief Rd',
            'latitude' => 13.08,
            'longitude' => 80.27,
            'capacity' => 200,
            'current_occupancy' => 50,
            'status' => 'OPEN',
            'organization_id' => $orgA->id,
            'contact_person' => 'Camp Lead A',
            'contact_phone' => '9990001111',
            'has_food' => true,
            'has_water' => true,
            'has_medical' => true,
        ]);

        $campB = Shelter::create([
            'shelter_name' => 'Beta Relief Camp',
            'area' => 'South Zone',
            'capacity' => 150,
            'current_occupancy' => 10,
            'status' => 'OPEN',
            'organization_id' => $orgB->id,
        ]);

        $orgUserA = User::create([
            'name' => 'Org Coordinator A',
            'email' => 'orga.det@relief.org',
            'password' => 'secret123',
            'role' => 'organization',
            'organization_id' => $orgA->id,
        ]);

        User::create([
            'name' => 'Camp Head A',
            'email' => 'campheada@relief.org',
            'password' => 'secret123',
            'role' => 'camp_head',
            'organization_id' => $orgA->id,
            'shelter_id' => $campA->shelter_id,
        ]);

        $volUserA = User::create([
            'name' => 'Medic A',
            'email' => 'medica@relief.org',
            'password' => 'secret123',
            'role' => 'volunteer',
            'organization_id' => $orgA->id,
            'shelter_id' => $campA->shelter_id,
        ]);

        $volA = Volunteer::create([
            'user_id' => $volUserA->id,
            'volunteer_code' => 'VOL-2026-5001',
            'name' => 'Medic A',
            'phone' => '+91-9876543210',
            'skills' => 'First Aid, Triage',
            'experience_years' => 5,
            'assigned_area' => 'Central Zone',
            'organization_id' => $orgA->id,
            'shelter_id' => $campA->shelter_id,
            'is_available' => true,
            'assignment_status' => 'available',
        ]);

        $volB = Volunteer::create([
            'volunteer_code' => 'VOL-2026-5002',
            'name' => 'Medic B',
            'phone' => '+91-9000099999',
            'skills' => 'Logistics',
            'assigned_area' => 'South Zone',
            'organization_id' => $orgB->id,
            'shelter_id' => $campB->shelter_id,
            'is_available' => true,
            'assignment_status' => 'available',
        ]);

        Sanctum::actingAs($orgUserA);

        // Authorized Camp & Volunteer Details
        $this->getJson("/api/organization/camps/{$campA->shelter_id}")
            ->assertStatus(200)
            ->assertJsonPath('camp.shelter_name', 'Alpha Relief Camp')
            ->assertJsonPath('camp.address', '12 Relief Rd')
            ->assertJsonPath('camp_admins.0.email', 'campheada@relief.org')
            ->assertJsonPath('volunteers.0.volunteer_code', 'VOL-2026-5001');

        $this->getJson("/api/organization/volunteers/{$volA->volunteer_id}")
            ->assertStatus(200)
            ->assertJsonPath('volunteer.volunteer_code', 'VOL-2026-5001')
            ->assertJsonPath('volunteer.email', 'medica@relief.org')
            ->assertJsonPath('volunteer.shelter.shelter_name', 'Alpha Relief Camp');

        // Foreign Organization records blocked (403)
        $this->getJson("/api/organization/camps/{$campB->shelter_id}")->assertStatus(403);
        $this->getJson("/api/organization/volunteers/{$volB->volunteer_id}")->assertStatus(403);

        // Non-org / Volunteer role blocked (403)
        Sanctum::actingAs($volUserA);
        $this->getJson("/api/organization/camps/{$campA->shelter_id}")->assertStatus(403);
        $this->getJson("/api/organization/volunteers/{$volA->volunteer_id}")->assertStatus(403);
    }
}
