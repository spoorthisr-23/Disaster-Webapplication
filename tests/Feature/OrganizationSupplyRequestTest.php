<?php

namespace Tests\Feature;

use App\Models\CampInventory;
use App\Models\CampInventoryMovement;
use App\Models\Organization;
use App\Models\Resource;
use App\Models\Shelter;
use App\Models\SupplyRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class OrganizationSupplyRequestTest extends TestCase
{
    use RefreshDatabase;

    private function seedSupplyScenario(): array
    {
        $orgA = Organization::create([
            'name' => 'Alpha Relief Org',
            'type' => 'ngo',
            'registration_number' => 'ALPHA-SUP-01',
            'email' => 'alpha-sup@example.org',
            'phone' => '9000011111',
            'area' => 'North Zone',
            'status' => 'active',
        ]);

        $orgB = Organization::create([
            'name' => 'Beta Relief Org',
            'type' => 'ngo',
            'registration_number' => 'BETA-SUP-02',
            'email' => 'beta-sup@example.org',
            'phone' => '9000022222',
            'area' => 'South Zone',
            'status' => 'active',
        ]);

        $campA = Shelter::create([
            'shelter_name' => 'North Community Camp',
            'camp_type' => 'relief_camp',
            'area' => 'North Zone',
            'capacity' => 300,
            'current_occupancy' => 80,
            'status' => 'OPEN',
            'organization_id' => $orgA->id,
        ]);

        $campB = Shelter::create([
            'shelter_name' => 'South Harbor Camp',
            'camp_type' => 'relief_camp',
            'area' => 'South Zone',
            'capacity' => 250,
            'current_occupancy' => 40,
            'status' => 'OPEN',
            'organization_id' => $orgB->id,
        ]);

        $unownedCamp = Shelter::create([
            'shelter_name' => 'Highland Unowned Camp',
            'camp_type' => 'shelter',
            'area' => 'Highland',
            'capacity' => 200,
            'current_occupancy' => 30,
            'status' => 'OPEN',
            'organization_id' => null,
        ]);

        $orgAdminA = User::create([
            'name' => 'Org Admin A',
            'email' => 'orgA@example.org',
            'password' => Hash::make('Secret#123'),
            'role' => 'organization',
            'organization_id' => $orgA->id,
            'is_active' => true,
        ]);

        $orgAdminB = User::create([
            'name' => 'Org Admin B',
            'email' => 'orgB@example.org',
            'password' => Hash::make('Secret#123'),
            'role' => 'organization',
            'organization_id' => $orgB->id,
            'is_active' => true,
        ]);

        $mainAdmin = User::create([
            'name' => 'Main Admin',
            'email' => 'main@example.org',
            'password' => Hash::make('Secret#123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $campHeadA = User::create([
            'name' => 'Camp Head A',
            'email' => 'campA@example.org',
            'password' => Hash::make('Secret#123'),
            'role' => 'camp_head',
            'organization_id' => $orgA->id,
            'shelter_id' => $campA->shelter_id,
            'is_active' => true,
        ]);

        $campHeadB = User::create([
            'name' => 'Camp Head B',
            'email' => 'campB@example.org',
            'password' => Hash::make('Secret#123'),
            'role' => 'camp_head',
            'organization_id' => $orgB->id,
            'shelter_id' => $campB->shelter_id,
            'is_active' => true,
        ]);

        $campHeadUnowned = User::create([
            'name' => 'Camp Head Unowned',
            'email' => 'campU@example.org',
            'password' => Hash::make('Secret#123'),
            'role' => 'camp_admin',
            'shelter_id' => $unownedCamp->shelter_id,
            'is_active' => true,
        ]);

        $volunteerUser = User::create([
            'name' => 'Vol User',
            'email' => 'vol@example.org',
            'password' => Hash::make('Secret#123'),
            'role' => 'volunteer',
            'organization_id' => $orgA->id,
            'shelter_id' => $campA->shelter_id,
            'is_active' => true,
        ]);

        $waterA = Resource::create([
            'item_name' => 'Drinking Water Pack (10L)',
            'category' => 'water',
            'quantity_available' => 200,
            'unit' => 'packs',
            'warehouse_location' => 'North Depot',
            'organization_id' => $orgA->id,
        ]);

        $medB = Resource::create([
            'item_name' => 'Trauma Kits',
            'category' => 'medical',
            'quantity_available' => 150,
            'unit' => 'kits',
            'warehouse_location' => 'South Depot',
            'organization_id' => $orgB->id,
        ]);

        return compact(
            'orgA',
            'orgB',
            'campA',
            'campB',
            'unownedCamp',
            'orgAdminA',
            'orgAdminB',
            'mainAdmin',
            'campHeadA',
            'campHeadB',
            'campHeadUnowned',
            'volunteerUser',
            'waterA',
            'medB'
        );
    }

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_role_guard_and_cross_organization_isolation_on_supply_requests(): void
    {
        $s = $this->seedSupplyScenario();

        $headAToken = $s['campHeadA']->createToken('ca')->plainTextToken;
        $headBToken = $s['campHeadB']->createToken('cb')->plainTextToken;
        $headUToken = $s['campHeadUnowned']->createToken('cu')->plainTextToken;
        $orgAToken = $s['orgAdminA']->createToken('oa')->plainTextToken;
        $orgBToken = $s['orgAdminB']->createToken('ob')->plainTextToken;
        $adminToken = $s['mainAdmin']->createToken('ad')->plainTextToken;
        $volToken = $s['volunteerUser']->createToken('vo')->plainTextToken;

        // Unauthenticated blocked (401)
        $this->getJson('/api/organization/supply-requests')->assertStatus(401);

        // Camp A, Camp B, and Unowned Camp each submit a supply request
        $reqA = $this->asToken($headAToken)->postJson('/api/camp-admin/supply-requests', [
            'resource_id' => $s['waterA']->resource_id,
            'requested_quantity' => 50,
            'urgency' => 'high',
            'reason' => 'Shortage of Water Pack',
        ])->assertStatus(201)->json('supply_request');

        $reqB = $this->asToken($headBToken)->postJson('/api/camp-admin/supply-requests', [
            'resource_id' => $s['medB']->resource_id,
            'requested_quantity' => 25,
            'urgency' => 'critical',
            'reason' => 'Need medical kits at South camp',
        ])->assertStatus(201)->json('supply_request');

        $reqUnowned = $this->asToken($headUToken)->postJson('/api/camp-admin/supply-requests', [
            'resource_id' => $s['waterA']->resource_id,
            'requested_quantity' => 15,
            'urgency' => 'medium',
            'reason' => 'Unowned camp request',
        ])->assertStatus(201)->json('supply_request');

        // Admin, Camp Admin, Volunteer, and deactivated Org users blocked from Org supply actions (403)
        $inactiveOrg = User::create([
            'name' => 'Inactive Org A',
            'email' => 'inactive-orgA@example.org',
            'password' => Hash::make('Secret#123'),
            'role' => 'organization',
            'organization_id' => $s['orgA']->id,
            'is_active' => false,
        ]);
        $inactiveOrgToken = $inactiveOrg->createToken('io')->plainTextToken;

        foreach ([$adminToken, $headAToken, $volToken, $inactiveOrgToken] as $nonOrgToken) {
            $this->asToken($nonOrgToken)->getJson('/api/organization/supply-requests')->assertStatus(403);
            $this->asToken($nonOrgToken)->postJson("/api/organization/supply-requests/{$reqA['id']}/approve")->assertStatus(403);
            $this->asToken($nonOrgToken)->postJson("/api/organization/supply-requests/{$reqA['id']}/fulfill")->assertStatus(403);
        }

        // Org A sees ONLY Camp A's supply request (neither Camp B nor Unowned Camp leaks)
        $this->asToken($orgAToken)->getJson('/api/organization/supply-requests')
            ->assertStatus(200)
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.pending_review', 1)
            ->assertJsonCount(1, 'supply_requests')
            ->assertJsonPath('supply_requests.0.id', $reqA['id']);

        // Org A cannot view, approve, reject, or fulfill Org B's or Unowned Camp's requests (403)
        foreach ([$reqB['id'], $reqUnowned['id']] as $foreignId) {
            $this->asToken($orgAToken)->getJson("/api/organization/supply-requests/{$foreignId}")->assertStatus(403);
            $this->asToken($orgAToken)->postJson("/api/organization/supply-requests/{$foreignId}/approve")->assertStatus(403);
            $this->asToken($orgAToken)->postJson("/api/organization/supply-requests/{$foreignId}/reject", [
                'rejection_reason' => 'Unauthorized cross-org attempt',
            ])->assertStatus(403);
            $this->asToken($orgAToken)->postJson("/api/organization/supply-requests/{$foreignId}/fulfill")->assertStatus(403);
        }

        // Org B sees ONLY Camp B's request
        $this->asToken($orgBToken)->getJson('/api/organization/supply-requests')
            ->assertStatus(200)
            ->assertJsonCount(1, 'supply_requests')
            ->assertJsonPath('supply_requests.0.id', $reqB['id']);
    }

    public function test_approve_fulfill_inventory_update_duplicate_guard_and_admin_pending_counter(): void
    {
        $s = $this->seedSupplyScenario();

        $headAToken = $s['campHeadA']->createToken('ca')->plainTextToken;
        $orgAToken = $s['orgAdminA']->createToken('oa')->plainTextToken;
        $adminToken = $s['mainAdmin']->createToken('ad')->plainTextToken;

        // Seed existing camp inventory of 10 packs at Camp A
        CampInventory::create([
            'shelter_id' => $s['campA']->shelter_id,
            'resource_id' => $s['waterA']->resource_id,
            'quantity' => 10,
        ]);

        // Camp Admin submits request #1 (50 packs)
        $createRes = $this->asToken($headAToken)->postJson('/api/camp-admin/supply-requests', [
            'resource_id' => $s['waterA']->resource_id,
            'requested_quantity' => 50,
            'urgency' => 'high',
            'reason' => 'Shortage of Water Pack',
        ])->assertStatus(201);

        $srId = $createRes->json('supply_request.id');
        $itemId = $createRes->json('supply_request.items.0.id');

        // Main Admin counter accurately reflects PENDING_REVIEW as pending
        $this->asToken($adminToken)->getJson('/api/admin/resources')
            ->assertStatus(200)
            ->assertJsonPath('summary.pending_requests_count', 1)
            ->assertJsonPath('summary.fulfilled_requests_count', 0);

        // Cannot fulfill before approval (422)
        $this->asToken($orgAToken)->postJson("/api/organization/supply-requests/{$srId}/fulfill")
            ->assertStatus(422);

        // Organization Admin inspects request details & approves partial quantity (40 instead of 50)
        $this->asToken($orgAToken)->getJson("/api/organization/supply-requests/{$srId}")
            ->assertStatus(200)
            ->assertJsonPath('supply_request.shelter_name', 'North Community Camp')
            ->assertJsonPath('supply_request.items.0.camp_current_stock', 10);

        $this->asToken($orgAToken)->postJson("/api/organization/supply-requests/{$srId}/approve", [
            'items' => [
                ['id' => $itemId, 'approved_quantity' => 40],
            ],
        ])
            ->assertStatus(200)
            ->assertJsonPath('supply_request.status', 'APPROVED')
            ->assertJsonPath('supply_request.items.0.approved_quantity', 40)
            ->assertJsonPath('supply_request.reviewed_by', 'Org Admin A');

        // Approved is NOT prematurely counted as fulfilled in Main Admin oversight
        $this->asToken($adminToken)->getJson('/api/admin/resources')
            ->assertStatus(200)
            ->assertJsonPath('summary.pending_requests_count', 0)
            ->assertJsonPath('summary.fulfilled_requests_count', 0);

        // Duplicate approve and rejecting already-approved request are blocked (422)
        $this->asToken($orgAToken)->postJson("/api/organization/supply-requests/{$srId}/approve")->assertStatus(422);
        $this->asToken($orgAToken)->postJson("/api/organization/supply-requests/{$srId}/reject", [
            'rejection_reason' => 'Too late to reject',
        ])->assertStatus(422);

        // Fulfill approved request -> updates CampInventory (+40 => 50), records movement, decrements org Resource (200 - 40 => 160)
        $this->asToken($orgAToken)->postJson("/api/organization/supply-requests/{$srId}/fulfill")
            ->assertStatus(200)
            ->assertJsonPath('supply_request.status', 'FULFILLED')
            ->assertJsonPath('supply_request.items.0.camp_current_stock', 50);

        $this->assertDatabaseHas('camp_inventories', [
            'shelter_id' => $s['campA']->shelter_id,
            'resource_id' => $s['waterA']->resource_id,
            'quantity' => 50,
        ]);

        $this->assertDatabaseHas('camp_inventory_movements', [
            'shelter_id' => $s['campA']->shelter_id,
            'resource_id' => $s['waterA']->resource_id,
            'user_id' => $s['orgAdminA']->id,
            'movement_type' => 'received',
            'quantity' => 40,
        ]);

        $this->assertDatabaseHas('resources', [
            'resource_id' => $s['waterA']->resource_id,
            'quantity_available' => 160,
        ]);

        // Duplicate fulfillment attempt MUST fail (422) and NEVER double-increment inventory
        $this->asToken($orgAToken)->postJson("/api/organization/supply-requests/{$srId}/fulfill")
            ->assertStatus(422);

        $this->assertSame(
            50,
            (int) CampInventory::where('shelter_id', $s['campA']->shelter_id)
                ->where('resource_id', $s['waterA']->resource_id)
                ->value('quantity')
        );
        $this->assertSame(1, CampInventoryMovement::count());

        // Camp Admin portal reflects fulfilled request and new inventory level
        $this->asToken($headAToken)->getJson('/api/camp-admin/resources')
            ->assertStatus(200)
            ->assertJsonPath('inventories.0.quantity', 50)
            ->assertJsonPath('movements.0.movement_type', 'received');

        // Main Admin oversight now shows fulfilled_requests_count = 1
        $this->asToken($adminToken)->getJson('/api/admin/resources')
            ->assertStatus(200)
            ->assertJsonPath('summary.pending_requests_count', 0)
            ->assertJsonPath('summary.fulfilled_requests_count', 1);
    }

    public function test_rejection_workflow_validates_reason_and_blocks_further_transitions(): void
    {
        $s = $this->seedSupplyScenario();

        $headAToken = $s['campHeadA']->createToken('ca')->plainTextToken;
        $orgAToken = $s['orgAdminA']->createToken('oa')->plainTextToken;

        $srId = $this->asToken($headAToken)->postJson('/api/camp-admin/supply-requests', [
            'resource_id' => $s['waterA']->resource_id,
            'requested_quantity' => 30,
            'urgency' => 'medium',
            'reason' => 'Extra backup reserve',
        ])->assertStatus(201)->json('supply_request.id');

        // Missing rejection reason rejected (422)
        $this->asToken($orgAToken)->postJson("/api/organization/supply-requests/{$srId}/reject", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['rejection_reason']);

        // Valid rejection transitions to REJECTED
        $this->asToken($orgAToken)->postJson("/api/organization/supply-requests/{$srId}/reject", [
            'rejection_reason' => 'Camp currently has sufficient buffer stock.',
        ])
            ->assertStatus(200)
            ->assertJsonPath('supply_request.status', 'REJECTED')
            ->assertJsonPath('supply_request.rejection_reason', 'Camp currently has sufficient buffer stock.');

        // Rejected request cannot be approved or fulfilled
        $this->asToken($orgAToken)->postJson("/api/organization/supply-requests/{$srId}/approve")->assertStatus(422);
        $this->asToken($orgAToken)->postJson("/api/organization/supply-requests/{$srId}/fulfill")->assertStatus(422);
        $this->assertSame(0, CampInventory::count());
    }
}
