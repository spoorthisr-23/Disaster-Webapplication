<?php

namespace Tests\Feature;

use App\Models\CampInventory;
use App\Models\Distribution;
use App\Models\EmergencyRequest;
use App\Models\Organization;
use App\Models\Resource;
use App\Models\Shelter;
use App\Models\SupplyRequest;
use App\Models\SupplyRequestItem;
use App\Models\User;
use App\Models\Volunteer;
use App\Models\VolunteerAssignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class OrganizationCommandHubRedesignTest extends TestCase
{
    use RefreshDatabase;

    private function createTwoOrganizationsScenario(): array
    {
        $org1 = Organization::create([
            'name' => 'Alpha Relief Hub',
            'type' => 'ngo',
            'registration_number' => 'ORG-ALPHA-001',
            'email' => 'alpha@org.test',
            'phone' => '+91-9000011111',
            'area' => 'East Bengaluru',
            'status' => 'active',
        ]);

        $org2 = Organization::create([
            'name' => 'Beta Rescue Network',
            'type' => 'ngo',
            'registration_number' => 'ORG-BETA-002',
            'email' => 'beta@org.test',
            'phone' => '+91-9000022222',
            'area' => 'West Mysuru',
            'status' => 'active',
        ]);

        $org1Admin = User::create([
            'name' => 'Alpha Coordinator',
            'email' => 'alpha.coord@org.test',
            'password' => Hash::make('Secret@123'),
            'role' => 'organization',
            'organization_id' => $org1->id,
            'is_active' => true,
        ]);

        $org2Admin = User::create([
            'name' => 'Beta Coordinator',
            'email' => 'beta.coord@org.test',
            'password' => Hash::make('Secret@123'),
            'role' => 'organization',
            'organization_id' => $org2->id,
            'is_active' => true,
        ]);

        $camp1 = Shelter::create([
            'shelter_name' => 'Alpha Camp One',
            'area' => 'East Bengaluru',
            'capacity' => 200,
            'current_occupancy' => 80,
            'status' => 'OPEN',
            'organization_id' => $org1->id,
        ]);

        $camp2 = Shelter::create([
            'shelter_name' => 'Beta Camp Two',
            'area' => 'West Mysuru',
            'capacity' => 150,
            'current_occupancy' => 40,
            'status' => 'OPEN',
            'organization_id' => $org2->id,
        ]);

        $campAdmin1 = User::create([
            'name' => 'Camp One Admin',
            'email' => 'camp1.admin@org.test',
            'password' => Hash::make('Secret@123'),
            'role' => 'camp_admin',
            'organization_id' => $org1->id,
            'shelter_id' => $camp1->shelter_id,
            'is_active' => true,
        ]);

        $vol1User = User::create([
            'name' => 'Alpha Responder',
            'email' => 'vol1@org.test',
            'password' => Hash::make('Secret@123'),
            'role' => 'volunteer',
            'organization_id' => $org1->id,
            'shelter_id' => $camp1->shelter_id,
            'is_active' => true,
        ]);
        $vol1 = Volunteer::create([
            'user_id' => $vol1User->id,
            'volunteer_code' => 'VOL-ALPHA-1',
            'name' => 'Alpha Responder',
            'phone' => '+91-9888811111',
            'skills' => 'Medical, Rescue',
            'assigned_area' => 'East Bengaluru',
            'organization_id' => $org1->id,
            'shelter_id' => $camp1->shelter_id,
            'preferred_shelter_id' => $camp1->shelter_id,
            'is_available' => true,
            'assignment_status' => 'available',
            'created_at' => now(),
        ]);
        $vol1User->update(['volunteer_id' => $vol1->volunteer_id]);

        $vol2User = User::create([
            'name' => 'Beta Responder',
            'email' => 'vol2@org.test',
            'password' => Hash::make('Secret@123'),
            'role' => 'volunteer',
            'organization_id' => $org2->id,
            'shelter_id' => $camp2->shelter_id,
            'is_active' => true,
        ]);
        $vol2 = Volunteer::create([
            'user_id' => $vol2User->id,
            'volunteer_code' => 'VOL-BETA-2',
            'name' => 'Beta Responder',
            'phone' => '+91-9888822222',
            'skills' => 'Food Supply',
            'assigned_area' => 'West Mysuru',
            'organization_id' => $org2->id,
            'shelter_id' => $camp2->shelter_id,
            'is_available' => true,
            'assignment_status' => 'available',
            'created_at' => now(),
        ]);
        $vol2User->update(['volunteer_id' => $vol2->volunteer_id]);

        $res1 = Resource::create([
            'organization_id' => $org1->id,
            'item_name' => 'Clean Water Pack',
            'category' => 'Water & Hydration',
            'quantity_available' => 500,
            'unit' => 'packs',
            'warehouse_location' => 'Alpha Depot',
            'last_updated' => now(),
        ]);
        $res2 = Resource::create([
            'organization_id' => $org2->id,
            'item_name' => 'Beta Medical Kit',
            'category' => 'Medical Supplies',
            'quantity_available' => 900,
            'unit' => 'kits',
            'warehouse_location' => 'Beta Depot',
            'last_updated' => now(),
        ]);

        CampInventory::create([
            'shelter_id' => $camp1->shelter_id,
            'resource_id' => $res1->resource_id,
            'quantity' => 75,
        ]);

        $sos1 = EmergencyRequest::create([
            'request_number' => 'SOS-ALPHA-001',
            'request_type' => 'SOS',
            'emergency_type' => 'Medical',
            'description' => 'Active emergency at Alpha',
            'location_name' => 'East Bengaluru Sector 2',
            'latitude' => 12.971,
            'longitude' => 77.741,
            'shelter_id' => $camp1->shelter_id,
            'organization_id' => $org1->id,
            'people_affected' => 5,
            'priority' => 'high',
            'status' => 'assigned',
        ]);
        $sosCompleted = EmergencyRequest::create([
            'request_number' => 'SOS-ALPHA-002',
            'request_type' => 'SOS',
            'emergency_type' => 'Rescue',
            'description' => 'Resolved rescue at Alpha',
            'location_name' => 'East Bengaluru Sector 4',
            'shelter_id' => $camp1->shelter_id,
            'organization_id' => $org1->id,
            'people_affected' => 3,
            'priority' => 'medium',
            'status' => 'resolved',
        ]);
        $sos2 = EmergencyRequest::create([
            'request_number' => 'SOS-BETA-001',
            'request_type' => 'SOS',
            'emergency_type' => 'Flood',
            'description' => 'Beta SOS',
            'location_name' => 'West Mysuru',
            'shelter_id' => $camp2->shelter_id,
            'organization_id' => $org2->id,
            'people_affected' => 4,
            'priority' => 'critical',
            'status' => 'pending',
        ]);

        VolunteerAssignment::create([
            'volunteer_id' => $vol1->volunteer_id,
            'emergency_request_id' => $sos1->id,
            'shelter_id' => $camp1->shelter_id,
            'assignment_type' => 'emergency_request',
            'status' => 'assigned',
            'assigned_by' => $org1Admin->id,
            'assigned_at' => now(),
        ]);

        $supply1 = SupplyRequest::create([
            'shelter_id' => $camp1->shelter_id,
            'requested_by' => $campAdmin1->id,
            'priority' => 'high',
            'status' => 'PENDING_REVIEW',
            'notes' => 'Need extra water',
        ]);
        SupplyRequestItem::create([
            'supply_request_id' => $supply1->id,
            'resource_id' => $res1->resource_id,
            'requested_quantity' => 30,
            'reason' => 'Shortage of drinking water',
        ]);

        Distribution::create([
            'request_id' => 'SOS-ALPHA-002',
            'resource_id' => $res1->resource_id,
            'organization_id' => $org1->id,
            'quantity_distributed' => 20,
            'distributed_by_volunteer_id' => $vol1->volunteer_id,
            'delivery_status' => 'completed',
            'distributed_at' => now(),
            'notes' => 'Completed water delivery',
        ]);

        return compact(
            'org1', 'org2', 'org1Admin', 'org2Admin',
            'camp1', 'camp2', 'campAdmin1',
            'vol1', 'vol2', 'res1', 'res2',
            'sos1', 'sosCompleted', 'sos2'
        );
    }

    public function test_dashboard_overview_exposes_8_compact_metrics_and_camp_inventories_scoped_to_org(): void
    {
        $s = $this->createTwoOrganizationsScenario();
        $token = $s['org1Admin']->createToken('web')->plainTextToken;

        $res = $this->withToken($token)->getJson('/api/organization/dashboard');
        $res->assertOk()
            ->assertJsonPath('organization.id', $s['org1']->id)
            ->assertJsonPath('statistics.total_relief_camps', 1)
            ->assertJsonPath('statistics.total_camp_admins', 1)
            ->assertJsonPath('statistics.total_volunteers', 1)
            ->assertJsonPath('statistics.available_volunteers', 1)
            ->assertJsonPath('statistics.active_sos_requests', 1)
            ->assertJsonPath('statistics.active_rescue_assignments', 1)
            ->assertJsonPath('statistics.pending_supply_requests', 1)
            ->assertJsonPath('statistics.available_resources', 500)
            ->assertJsonCount(1, 'camp_inventories')
            ->assertJsonPath('camp_inventories.0.item_name', 'Clean Water Pack');
    }

    public function test_organization_admin_can_register_and_assign_volunteer_camp_with_strict_org_isolation(): void
    {
        $s = $this->createTwoOrganizationsScenario();
        $token1 = $s['org1Admin']->createToken('web')->plainTextToken;

        // 1. Register new volunteer under org1 camp
        $createRes = $this->withToken($token1)->postJson('/api/organization/volunteers', [
            'name' => 'New East Volunteer',
            'email' => 'newvol.east@org.test',
            'password' => 'StrongPass123!',
            'phone' => '+91-9777711111',
            'skills' => 'Water, First Aid',
            'assigned_area' => 'East Bengaluru',
            'preferred_shelter_id' => $s['camp1']->shelter_id,
            'shelter_id' => $s['camp1']->shelter_id,
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('volunteer.organization_id', $s['org1']->id)
            ->assertJsonPath('volunteer.shelter_id', $s['camp1']->shelter_id)
            ->assertJsonPath('volunteer.preferred_shelter_id', $s['camp1']->shelter_id);

        $newVolId = $createRes->json('volunteer.volunteer_id');
        $newVolUserId = $createRes->json('volunteer.user_id');

        $this->assertDatabaseHas('users', [
            'id' => $newVolUserId,
            'shelter_id' => $s['camp1']->shelter_id,
            'organization_id' => $s['org1']->id,
            'volunteer_id' => $newVolId,
        ]);

        // 2. Cross-org camp assignment is blocked (403)
        $this->withToken($token1)->postJson('/api/organization/volunteers', [
            'name' => 'Cross Org Vol',
            'email' => 'cross@org.test',
            'password' => 'StrongPass123!',
            'phone' => '+91-9777722222',
            'shelter_id' => $s['camp2']->shelter_id,
        ])->assertStatus(403);

        // 3. Reassign own volunteer to unlinked (null) then back to camp1 -> preserves availability
        $this->withToken($token1)->patchJson("/api/organization/volunteers/{$newVolId}/camp", [
            'shelter_id' => null,
            'preferred_shelter_id' => $s['camp1']->shelter_id,
        ])->assertOk()->assertJsonPath('volunteer.is_available', true);

        $this->assertDatabaseHas('users', [
            'id' => $newVolUserId,
            'shelter_id' => null,
        ]);

        // 4. Cannot touch org2's volunteer (403)
        $this->withToken($token1)->patchJson("/api/organization/volunteers/{$s['vol2']->volunteer_id}/camp", [
            'shelter_id' => $s['camp1']->shelter_id,
        ])->assertStatus(403);
    }

    public function test_organization_admin_can_create_resource_fetch_scoped_reports_and_update_profile(): void
    {
        $s = $this->createTwoOrganizationsScenario();
        $token1 = $s['org1Admin']->createToken('web')->plainTextToken;

        // 1. Add warehouse resource (verifies fix in storeResource)
        $this->withToken($token1)->postJson('/api/organization/resources', [
            'item_name' => 'Emergency Rain Tarps',
            'category' => 'Shelter Gear',
            'quantity_available' => 120,
            'unit' => 'tarps',
            'warehouse_location' => 'Alpha Depot B',
        ])->assertStatus(201)->assertJsonPath('data.item_name', 'Emergency Rain Tarps');

        // 2. Reports endpoint strictly scoped to org1
        $this->withToken($token1)->getJson('/api/organization/reports')
            ->assertOk()
            ->assertJsonCount(1, 'camp_occupancy')
            ->assertJsonPath('sos_response.total', 2)
            ->assertJsonPath('sos_response.completed', 1)
            ->assertJsonPath('completed_rescue_operations.total_completed', 1)
            ->assertJsonPath('supply_requests_summary.pending_review', 1)
            ->assertJsonPath('resource_distribution.total_units_distributed', 20);

        // 3. Profile read & update (wrong current password rejected 422, valid update succeeds)
        $this->withToken($token1)->getJson('/api/organization/profile')
            ->assertOk()
            ->assertJsonPath('user.email', 'alpha.coord@org.test')
            ->assertJsonPath('organization.name', 'Alpha Relief Hub');

        $this->withToken($token1)->putJson('/api/organization/profile', [
            'name' => 'Alpha Lead Coordinator',
            'current_password' => 'WrongPassword!',
            'new_password' => 'UpdatedPass123!',
            'new_password_confirmation' => 'UpdatedPass123!',
        ])->assertStatus(422);

        $this->withToken($token1)->putJson('/api/organization/profile', [
            'name' => 'Alpha Lead Coordinator',
            'organization_name' => 'Alpha Relief Hub Updated',
            'phone' => '+91-9000099999',
            'area' => 'East Bengaluru Corridor',
            'description' => 'Updated hub description.',
        ])->assertOk()
            ->assertJsonPath('user.name', 'Alpha Lead Coordinator')
            ->assertJsonPath('organization.name', 'Alpha Relief Hub Updated');
    }

    public function test_non_organization_roles_are_forbidden_from_organization_endpoints(): void
    {
        $s = $this->createTwoOrganizationsScenario();
        $campToken = $s['campAdmin1']->createToken('camp')->plainTextToken;
        $volToken = $s['vol1']->user->createToken('vol')->plainTextToken;

        foreach ([$campToken, $volToken] as $token) {
            $this->app['auth']->forgetGuards();
            $this->withToken($token)->getJson('/api/organization/reports')->assertStatus(403);
            $this->withToken($token)->getJson('/api/organization/profile')->assertStatus(403);
            $this->withToken($token)->postJson('/api/organization/volunteers', [])->assertStatus(403);
            $this->withToken($token)->getJson('/api/organization/camps')->assertStatus(403);
        }
    }
}
