<?php

namespace Tests\Feature;

use App\Models\CampInventory;
use App\Models\EmergencyRequest;
use App\Models\InventoryReservation;
use App\Models\Organization;
use App\Models\Resource;
use App\Models\Shelter;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AvailabilityAndInventoryReservationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake([
            'router.project-osrm.org/route/v1/*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => 2200, 'duration' => 300]],
            ], 200),
        ]);
    }

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders()->withToken($token);
    }

    private function seedScenario(): array
    {
        $org = Organization::create([
            'name' => 'Resilient Relief Ops',
            'type' => 'ngo',
            'registration_number' => 'RES-OPS-01',
            'email' => 'ops@resilient.org',
            'phone' => '9000030001',
            'area' => 'Bengaluru East',
            'status' => 'active',
        ]);

        $campA = Shelter::create([
            'shelter_name' => 'Kadugodi Hub',
            'camp_type' => 'relief_camp',
            'area' => 'Kadugodi',
            'latitude' => 12.9970,
            'longitude' => 77.7550,
            'capacity' => 200,
            'current_occupancy' => 40,
            'status' => 'OPEN',
            'organization_id' => $org->id,
        ]);

        $campB = Shelter::create([
            'shelter_name' => 'Hoodi Hub',
            'camp_type' => 'relief_camp',
            'area' => 'Hoodi',
            'latitude' => 12.9910,
            'longitude' => 77.7100,
            'capacity' => 150,
            'current_occupancy' => 20,
            'status' => 'OPEN',
            'organization_id' => $org->id,
        ]);

        $orgUser = User::create([
            'name' => 'Org Coordinator',
            'email' => 'coord@resilient.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'organization',
            'organization_id' => $org->id,
            'is_active' => true,
        ]);

        $campAdminA = User::create([
            'name' => 'Camp Admin A',
            'email' => 'campa@resilient.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'camp_admin',
            'organization_id' => $org->id,
            'shelter_id' => $campA->shelter_id,
            'is_active' => true,
        ]);

        $volUser = User::create([
            'name' => 'Arjun Responder',
            'email' => 'arjun@resilient.org',
            'password' => Hash::make('VolPass#123'),
            'role' => 'volunteer',
            'organization_id' => $org->id,
            'shelter_id' => null,
            'is_active' => true,
        ]);

        $vol = Volunteer::create([
            'user_id' => $volUser->id,
            'volunteer_code' => 'VOL-RES-001',
            'name' => 'Arjun Responder',
            'phone' => '+919900030001',
            'skills' => 'Medical, Water, Rescue',
            'organization_id' => $org->id,
            'shelter_id' => null,
            'current_latitude' => 12.9960,
            'current_longitude' => 77.7520,
            'location_shared_at' => now()->subMinutes(5),
            'is_available' => true,
            'assignment_status' => 'available',
            'created_at' => now(),
        ]);
        $volUser->update(['volunteer_id' => $vol->volunteer_id]);

        $water = Resource::create([
            'organization_id' => $org->id,
            'item_name' => 'Drinking Water Pack (10L)',
            'category' => 'water',
            'quantity_available' => 100,
            'unit' => 'packs',
            'warehouse_location' => 'Depot East',
        ]);

        $medical = Resource::create([
            'organization_id' => $org->id,
            'item_name' => 'Trauma First Aid Kit',
            'category' => 'medical',
            'quantity_available' => 50,
            'unit' => 'kits',
            'warehouse_location' => 'Depot East',
        ]);

        $campAWater = CampInventory::create([
            'shelter_id' => $campA->shelter_id,
            'resource_id' => $water->resource_id,
            'quantity' => 10,
            'reserved_quantity' => 0,
        ]);

        $campAMedical = CampInventory::create([
            'shelter_id' => $campA->shelter_id,
            'resource_id' => $medical->resource_id,
            'quantity' => 3,
            'reserved_quantity' => 0,
        ]);

        CampInventory::create([
            'shelter_id' => $campB->shelter_id,
            'resource_id' => $water->resource_id,
            'quantity' => 80,
            'reserved_quantity' => 0,
        ]);

        $sos1 = EmergencyRequest::create([
            'request_number' => 'DMS-RES-SOS-001',
            'request_type' => 'SOS',
            'emergency_type' => 'Water & Medical',
            'required_resources' => ['water', 'medical'],
            'location_name' => 'Whitefield Sector',
            'latitude' => 12.9700,
            'longitude' => 77.7500,
            'shelter_id' => $campA->shelter_id,
            'organization_id' => $org->id,
            'people_affected' => 5,
            'priority' => 'critical',
            'status' => 'pending',
        ]);

        $sos2 = EmergencyRequest::create([
            'request_number' => 'DMS-RES-SOS-002',
            'request_type' => 'SOS',
            'emergency_type' => 'Water',
            'required_resources' => ['water'],
            'location_name' => 'Kadugodi Gate',
            'latitude' => 12.9965,
            'longitude' => 77.7555,
            'shelter_id' => $campA->shelter_id,
            'organization_id' => $org->id,
            'people_affected' => 4,
            'priority' => 'high',
            'status' => 'pending',
        ]);

        return compact(
            'org',
            'campA',
            'campB',
            'orgUser',
            'campAdminA',
            'volUser',
            'vol',
            'water',
            'medical',
            'campAWater',
            'campAMedical',
            'sos1',
            'sos2'
        );
    }

    public function test_relief_camp_affiliation_keeps_volunteer_available_and_isolated_until_emergency_dispatch(): void
    {
        $s = $this->seedScenario();
        $orgToken = $s['orgUser']->createToken('org')->plainTextToken;
        $volToken = $s['volUser']->createToken('vol')->plainTextToken;
        $campAToken = $s['campAdminA']->createToken('ca')->plainTextToken;

        // 1. Place volunteer at Camp A via relief_camp assignment
        $campAssign = $this->asToken($orgToken)->postJson('/api/assignments', [
            'volunteer_id' => $s['vol']->volunteer_id,
            'assignment_type' => 'relief_camp',
            'shelter_id' => $s['campA']->shelter_id,
            'notes' => 'Assigned to Kadugodi Hub',
        ])->assertStatus(201)->json('data');

        // Volunteer MUST remain available and assigned to Camp A (not marked unavailable/busy)
        $volFresh = $s['vol']->fresh();
        $this->assertTrue((bool) $volFresh->is_available);
        $this->assertSame('available', $volFresh->assignment_status);
        $this->assertSame($s['campA']->shelter_id, (int) $volFresh->shelter_id);
        $this->assertSame($s['org']->id, (int) $volFresh->organization_id);

        // Volunteer accepts the relief camp affiliation -> still available for SOS dispatch!
        $this->asToken($volToken)
            ->patchJson("/api/assignments/{$campAssign['id']}/accept")
            ->assertStatus(200);
        $this->assertTrue((bool) $s['vol']->fresh()->is_available);
        $this->assertSame('available', $s['vol']->fresh()->assignment_status);

        // 2. Camp Admin A discovers volunteer on nearby-volunteers and dispatches to SOS 1
        $nearby = $this->asToken($campAToken)
            ->getJson("/api/camp-admin/sos-requests/{$s['sos1']->id}/nearby-volunteers")
            ->assertStatus(200);
        $this->assertCount(1, $nearby->json('volunteers'));

        $sosAssign = $this->asToken($campAToken)
            ->postJson("/api/camp-admin/sos-requests/{$s['sos1']->id}/assign-volunteer", [
                'volunteer_id' => $s['vol']->volunteer_id,
                'assistance_category' => 'water',
            ])->assertStatus(201)->json('assignment');

        // While handling active SOS duty, volunteer is marked busy and excluded from SOS 2
        $this->assertFalse((bool) $s['vol']->fresh()->is_available);
        $this->asToken($campAToken)
            ->postJson("/api/camp-admin/sos-requests/{$s['sos2']->id}/assign-volunteer", [
                'volunteer_id' => $s['vol']->volunteer_id,
            ])->assertStatus(409);

        // Completing the relief_camp assignment while SOS duty is active MUST NOT clear SOS busy state
        $this->asToken($volToken)
            ->patchJson("/api/assignments/{$campAssign['id']}/status", ['status' => 'completed'])
            ->assertStatus(200);
        $this->assertFalse((bool) $s['vol']->fresh()->is_available);

        // Completing the SOS duty restores volunteer eligibility and preserves shelter_id/org
        $this->asToken($volToken)
            ->patchJson("/api/assignments/{$sosAssign['id']}/accept")
            ->assertStatus(200);
        $this->asToken($volToken)
            ->patchJson("/api/assignments/{$sosAssign['id']}/status", ['status' => 'completed'])
            ->assertStatus(200);

        $restored = $s['vol']->fresh();
        $this->assertTrue((bool) $restored->is_available);
        $this->assertSame('available', $restored->assignment_status);
        $this->assertSame($s['campA']->shelter_id, (int) $restored->shelter_id);
        $this->assertSame($s['org']->id, (int) $restored->organization_id);
    }

    public function test_inventory_reservation_release_and_deduction_prevent_negative_or_duplicate_stock_changes(): void
    {
        $s = $this->seedScenario();
        $orgToken = $s['orgUser']->createToken('org')->plainTextToken;
        $volToken = $s['volUser']->createToken('vol')->plainTextToken;
        $campAToken = $s['campAdminA']->createToken('ca')->plainTextToken;

        // Place volunteer at Camp A
        $s['vol']->update(['shelter_id' => $s['campA']->shelter_id]);

        // 1. Dispatch volunteer to SOS 1 (water: 5 requested from 10 in stock) -> reserves 5 units
        $assign1 = $this->asToken($campAToken)
            ->postJson("/api/camp-admin/sos-requests/{$s['sos1']->id}/assign-volunteer", [
                'volunteer_id' => $s['vol']->volunteer_id,
                'assistance_category' => 'water',
            ])->assertStatus(201)->json('assignment');

        $campAWater = $s['campAWater']->fresh();
        $this->assertSame(10, $campAWater->quantity);
        $this->assertSame(5, $campAWater->reserved_quantity);
        $this->assertSame(5, $campAWater->availableQuantity());

        $this->assertDatabaseHas('inventory_reservations', [
            'volunteer_assignment_id' => $assign1['id'],
            'resource_id' => $s['water']->resource_id,
            'reserved_quantity' => 5,
            'status' => 'reserved',
        ]);

        // Camp Admin A resources endpoint reflects reserved vs available stock and omits Camp B inventory
        $campRes = $this->asToken($campAToken)
            ->getJson('/api/camp-admin/resources')
            ->assertStatus(200);
        $this->assertCount(2, $campRes->json('inventories'));
        $waterRow = collect($campRes->json('inventories'))->firstWhere('resource_id', $s['water']->resource_id);
        $this->assertSame(10, $waterRow['quantity']);
        $this->assertSame(5, $waterRow['reserved_quantity']);
        $this->assertSame(5, $waterRow['available_quantity']);

        // Rejecting assignment releases the reservation cleanly back to available stock
        $this->asToken($volToken)
            ->patchJson("/api/assignments/{$assign1['id']}/reject", [
                'rejection_reason' => 'Vehicle maintenance required',
            ])->assertStatus(200);

        $campAWater = $s['campAWater']->fresh();
        $this->assertSame(10, $campAWater->quantity);
        $this->assertSame(0, $campAWater->reserved_quantity);
        $this->assertDatabaseHas('inventory_reservations', [
            'volunteer_assignment_id' => $assign1['id'],
            'status' => 'released',
        ]);

        // 2. Re-assign for 'medical' where requested=5 exceeds Camp A stock=3 -> reserves max 3 safely (never negative!)
        $assign2 = $this->asToken($campAToken)
            ->postJson("/api/camp-admin/sos-requests/{$s['sos1']->id}/assign-volunteer", [
                'volunteer_id' => $s['vol']->volunteer_id,
                'assistance_category' => 'medical',
            ])->assertStatus(201)->json('assignment');

        $campAMed = $s['campAMedical']->fresh();
        $this->assertSame(3, $campAMed->quantity);
        $this->assertSame(3, $campAMed->reserved_quantity);
        $this->assertSame(0, $campAMed->availableQuantity());

        // Complete duty -> deducts physical stock (3 -> 0) and clears reservation (3 -> 0)
        $this->asToken($volToken)->patchJson("/api/assignments/{$assign2['id']}/accept")->assertStatus(200);
        $this->asToken($volToken)->patchJson("/api/assignments/{$assign2['id']}/status", [
            'status' => 'completed',
        ])->assertStatus(200);

        $campAMed = $s['campAMedical']->fresh();
        $this->assertSame(0, $campAMed->quantity);
        $this->assertSame(0, $campAMed->reserved_quantity);
        $this->assertDatabaseHas('inventory_reservations', [
            'volunteer_assignment_id' => $assign2['id'],
            'status' => 'deducted',
        ]);
        // Duplicate status call cannot trigger duplicate deduction (422)
        $this->asToken($volToken)->patchJson("/api/assignments/{$assign2['id']}/status", [
            'status' => 'completed',
        ])->assertStatus(422);

        // 3. Organization distribution rejects over-stock (422) and duplicate completed deductions (409)
        $this->asToken($orgToken)->postJson('/api/organization/distributions', [
            'request_id' => $s['sos2']->request_number,
            'resource_id' => $s['water']->resource_id,
            'quantity_distributed' => 999,
            'delivery_status' => 'completed',
        ])->assertStatus(422);

        $this->asToken($orgToken)->postJson('/api/organization/distributions', [
            'request_id' => $s['sos2']->request_number,
            'resource_id' => $s['water']->resource_id,
            'quantity_distributed' => 15,
            'distributed_by_volunteer_id' => $s['vol']->volunteer_id,
            'delivery_status' => 'completed',
        ])->assertStatus(201);
        $this->assertSame(85, $s['water']->fresh()->quantity_available);

        // Duplicate completed distribution for identical request+resource rejected (409), stock untouched
        $this->asToken($orgToken)->postJson('/api/organization/distributions', [
            'request_id' => $s['sos2']->request_number,
            'resource_id' => $s['water']->resource_id,
            'quantity_distributed' => 15,
            'delivery_status' => 'completed',
        ])->assertStatus(409);
        $this->assertSame(85, $s['water']->fresh()->quantity_available);
    }
}
