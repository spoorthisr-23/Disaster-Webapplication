<?php

namespace Tests\Feature;

use App\Models\CampInventory;
use App\Models\Organization;
use App\Models\Resource;
use App\Models\Shelter;
use App\Models\User;
use App\Models\Volunteer;
use App\Models\VolunteerTask;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MultiCampAdminIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function seedOrganizations(): array
    {
        $orgA = Organization::create([
            'name' => 'Red Cross Relief Hub',
            'type' => 'ngo',
            'registration_number' => 'MC-ORG-A',
            'email' => 'orga.mc@example.org',
            'phone' => '9000011101',
            'area' => 'North District',
            'status' => 'active',
        ]);

        $orgB = Organization::create([
            'name' => 'Coastal Care Trust',
            'type' => 'ngo',
            'registration_number' => 'MC-ORG-B',
            'email' => 'orgb.mc@example.org',
            'phone' => '9000011102',
            'area' => 'South Coast',
            'status' => 'active',
        ]);

        $admin = User::create([
            'name' => 'System Admin',
            'email' => 'sysadmin.mc@example.org',
            'password' => Hash::make('AdminPass#123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $orgUserA = User::create([
            'name' => 'Org A Coordinator',
            'email' => 'orgA.mc@example.org',
            'password' => Hash::make('OrgPass#123'),
            'role' => 'organization',
            'organization_id' => $orgA->id,
            'is_active' => true,
        ]);

        $orgUserB = User::create([
            'name' => 'Org B Coordinator',
            'email' => 'orgB.mc@example.org',
            'password' => Hash::make('OrgPass#123'),
            'role' => 'organization',
            'organization_id' => $orgB->id,
            'is_active' => true,
        ]);

        return compact('orgA', 'orgB', 'admin', 'orgUserA', 'orgUserB');
    }

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_org_admin_creates_multiple_camps_and_independent_camp_admins_with_strict_shelter_isolation(): void
    {
        $s = $this->seedOrganizations();
        $orgAToken = $s['orgUserA']->createToken('oa')->plainTextToken;
        $adminToken = $s['admin']->createToken('adm')->plainTextToken;

        // 1. Org A creates Camp 1 (North District) and Camp 2 (Highland Heights)
        $camp1Res = $this->asToken($orgAToken)->postJson('/api/organization/camps', [
            'shelter_name' => 'North District Community Hall',
            'camp_type' => 'relief_camp',
            'area' => 'North District',
            'latitude' => 13.1143,
            'longitude' => 80.2400,
            'capacity' => 300,
            'current_occupancy' => 100,
            'has_food' => true,
            'has_water' => true,
            'has_medical' => true,
        ])->assertStatus(201);
        $camp1Id = $camp1Res->json('camp.shelter_id');

        $camp2Res = $this->asToken($orgAToken)->postJson('/api/organization/camps', [
            'shelter_name' => 'Highland Heights Recreation Center',
            'camp_type' => 'relief_camp',
            'area' => 'Highland Heights',
            'latitude' => 12.9716,
            'longitude' => 77.5946,
            'capacity' => 400,
            'current_occupancy' => 50,
            'has_food' => true,
            'has_water' => true,
            'has_medical' => true,
        ])->assertStatus(201);
        $camp2Id = $camp2Res->json('camp.shelter_id');

        // Foreign Org B camp & unowned camp cannot be edited or assigned by Org A (403)
        $foreignCamp = Shelter::create([
            'shelter_name' => 'Org B Sanctuary',
            'area' => 'South Coast',
            'capacity' => 150,
            'current_occupancy' => 10,
            'status' => 'OPEN',
            'organization_id' => $s['orgB']->id,
        ]);
        $unownedCamp = Shelter::create([
            'shelter_name' => 'Central Unowned Gym',
            'area' => 'Central',
            'capacity' => 200,
            'current_occupancy' => 0,
            'status' => 'OPEN',
            'organization_id' => null,
        ]);

        $this->asToken($orgAToken)->putJson("/api/organization/camps/{$foreignCamp->shelter_id}", [
            'shelter_name' => 'Hijack Attempt',
        ])->assertStatus(403);
        $this->asToken($orgAToken)->putJson("/api/organization/camps/{$unownedCamp->shelter_id}", [
            'shelter_name' => 'Silent Claim Attempt',
        ])->assertStatus(403);

        // Existing Camp Admin 1 preserved on Camp 1 + Org A creates independent Camp Admin 2 for Camp 2
        User::create([
            'name' => 'Existing Camp Head 1',
            'email' => 'camp.head.1@example.org',
            'password' => Hash::make('CampHead@123'),
            'role' => 'camp_head',
            'organization_id' => $s['orgA']->id,
            'shelter_id' => $camp1Id,
            'is_active' => true,
        ]);

        $createCampAdmin2 = $this->asToken($orgAToken)->postJson('/api/organization/camp-admins', [
            'name' => 'Highland Heights Camp Admin',
            'email' => 'camp.highland.2@example.org',
            'password' => 'CampPass#2026',
            'role' => 'camp_admin',
            'shelter_id' => $camp2Id,
        ])->assertStatus(201)
            ->assertJsonPath('camp_admin.shelter_id', $camp2Id)
            ->assertJsonPath('camp_admin.organization_id', $s['orgA']->id);

        $campAdmin2Id = $createCampAdmin2->json('camp_admin.id');

        // Org A cannot assign Camp Admin to Org B's camp or unowned camp (403)
        foreach ([$foreignCamp->shelter_id, $unownedCamp->shelter_id] as $forbiddenShelterId) {
            $this->asToken($orgAToken)->postJson('/api/organization/camp-admins', [
                'name' => 'Forbidden Camp Admin',
                'email' => "forbidden.{$forbiddenShelterId}@example.org",
                'password' => 'CampPass#2026',
                'shelter_id' => $forbiddenShelterId,
            ])->assertStatus(403);
        }

        // Non-org role (Admin) blocked from Org operational camp-admin routes (403), but can explicitly assign camp ownership
        $this->asToken($adminToken)->postJson('/api/organization/camp-admins', [
            'name' => 'Bypass Attempt',
            'email' => 'bypass@example.org',
            'password' => 'CampPass#2026',
            'shelter_id' => $camp1Id,
        ])->assertStatus(403);

        $this->asToken($adminToken)->patchJson("/api/admin/camps/{$unownedCamp->shelter_id}/organization", [
            'organization_id' => $s['orgA']->id,
        ])->assertStatus(200)->assertJsonPath('camp.organization_id', $s['orgA']->id);

        // 2. Seed camp-scoped Volunteers, Inventory, Tasks, and GPS-matched SOS alerts
        $vol1 = Volunteer::create([
            'volunteer_code' => 'VOL-2026-1001',
            'name' => 'Camp 1 Volunteer',
            'phone' => '9111111101',
            'skills' => 'Medical',
            'organization_id' => $s['orgA']->id,
            'shelter_id' => $camp1Id,
            'is_available' => true,
            'assignment_status' => 'available',
        ]);
        $vol2 = Volunteer::create([
            'volunteer_code' => 'VOL-2026-1002',
            'name' => 'Camp 2 Volunteer',
            'phone' => '9111111102',
            'skills' => 'Rescue',
            'organization_id' => $s['orgA']->id,
            'shelter_id' => $camp2Id,
            'is_available' => true,
            'assignment_status' => 'available',
        ]);

        $resWater = Resource::create([
            'item_name' => 'Drinking Water Pack',
            'category' => 'water',
            'quantity_available' => 500,
            'unit' => 'packs',
            'warehouse_location' => 'Depot A',
            'organization_id' => $s['orgA']->id,
        ]);
        $resMed = Resource::create([
            'item_name' => 'Medical Trauma Kit',
            'category' => 'medical',
            'quantity_available' => 120,
            'unit' => 'kits',
            'warehouse_location' => 'Depot B',
            'organization_id' => $s['orgA']->id,
        ]);
        CampInventory::create(['shelter_id' => $camp1Id, 'resource_id' => $resWater->resource_id, 'quantity' => 85]);
        CampInventory::create(['shelter_id' => $camp2Id, 'resource_id' => $resMed->resource_id, 'quantity' => 30]);

        VolunteerTask::create([
            'shelter_id' => $camp1Id,
            'volunteer_id' => $vol1->volunteer_id,
            'title' => 'Camp 1 Triage Shift',
            'status' => 'PENDING',
        ]);
        VolunteerTask::create([
            'shelter_id' => $camp2Id,
            'volunteer_id' => $vol2->volunteer_id,
            'title' => 'Camp 2 Rescue Briefing',
            'status' => 'PENDING',
        ]);

        // Public SOS 1 near North District (Camp 1) -> notifies Camp Admin 1 only
        $sos1Code = $this->postJson('/api/v1/sos-requests', [
            'client_message_id' => 'mc-sos-camp1',
            'emergency_type' => 'Medical',
            'latitude' => 13.1145,
            'longitude' => 80.2405,
            'required_resources' => ['medical', 'water'],
        ])->assertStatus(201)->assertJsonPath('data.associated_camp.shelter_id', $camp1Id)->json('data.tracking_code');

        // Public SOS 2 near Highland Heights (Camp 2) -> notifies Camp Admin 2 only
        $sos2Code = $this->postJson('/api/v1/sos-requests', [
            'client_message_id' => 'mc-sos-camp2',
            'emergency_type' => 'Flood Rescue',
            'latitude' => 12.9718,
            'longitude' => 77.5948,
            'required_resources' => ['rescue'],
        ])->assertStatus(201)->assertJsonPath('data.associated_camp.shelter_id', $camp2Id)->json('data.tracking_code');

        // 3. Common login endpoint authenticates both Camp Admins independently -> /camp-admin
        $this->app['auth']->forgetGuards();
        $login1 = $this->postJson('/api/login', [
            'email' => 'camp.head.1@example.org',
            'password' => 'CampHead@123',
        ])->assertStatus(200)
            ->assertJsonPath('redirect_to', '/camp-admin')
            ->assertJsonPath('user.shelter_id', $camp1Id);
        $token1 = $login1->json('token');

        $this->app['auth']->forgetGuards();
        $login2 = $this->postJson('/api/login', [
            'email' => 'camp.highland.2@example.org',
            'password' => 'CampPass#2026',
        ])->assertStatus(200)
            ->assertJsonPath('redirect_to', '/camp-admin')
            ->assertJsonPath('user.shelter_id', $camp2Id);
        $token2 = $login2->json('token');

        // 4. Camp Admin 1 sees ONLY Camp 1 SOS, notifications, volunteers, resources, and activities
        $this->asToken($token1)->getJson('/api/camp-admin/sos-requests')
            ->assertStatus(200)
            ->assertJsonPath('camp.shelter_id', $camp1Id)
            ->assertJsonCount(1, 'sos_requests')
            ->assertJsonPath('sos_requests.0.tracking_code', $sos1Code);

        $this->asToken($token1)->getJson('/api/camp-admin/volunteers')
            ->assertStatus(200)
            ->assertJsonCount(1, 'volunteers')
            ->assertJsonPath('volunteers.0.volunteer_code', 'VOL-2026-1001')
            ->assertJsonCount(1, 'tasks')
            ->assertJsonPath('tasks.0.title', 'Camp 1 Triage Shift');

        $this->asToken($token1)->getJson('/api/camp-admin/resources')
            ->assertStatus(200)
            ->assertJsonCount(1, 'inventories')
            ->assertJsonPath('inventories.0.item_name', 'Drinking Water Pack');

        $this->asToken($token1)->getJson('/api/camp-admin/notifications')
            ->assertStatus(200)
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('notifications.0.tracking_code', $sos1Code);

        // 5. Camp Admin 2 sees ONLY Camp 2 SOS, notifications, volunteers, resources, and activities
        $this->asToken($token2)->getJson('/api/camp-admin/sos-requests')
            ->assertStatus(200)
            ->assertJsonPath('camp.shelter_id', $camp2Id)
            ->assertJsonCount(1, 'sos_requests')
            ->assertJsonPath('sos_requests.0.tracking_code', $sos2Code);

        $this->asToken($token2)->getJson('/api/camp-admin/volunteers')
            ->assertStatus(200)
            ->assertJsonCount(1, 'volunteers')
            ->assertJsonPath('volunteers.0.volunteer_code', 'VOL-2026-1002')
            ->assertJsonCount(1, 'tasks')
            ->assertJsonPath('tasks.0.title', 'Camp 2 Rescue Briefing');

        $this->asToken($token2)->getJson('/api/camp-admin/resources')
            ->assertStatus(200)
            ->assertJsonCount(1, 'inventories')
            ->assertJsonPath('inventories.0.item_name', 'Medical Trauma Kit');

        $this->asToken($token2)->getJson('/api/camp-admin/notifications')
            ->assertStatus(200)
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('notifications.0.tracking_code', $sos2Code);

        // Cross-camp mutation by Camp Admin 1 against Camp 2 SOS & Volunteer blocked (403)
        $sos2Row = \App\Models\EmergencyRequest::where('request_number', $sos2Code)->firstOrFail();
        $this->asToken($token1)->patchJson("/api/camp-admin/sos-requests/{$sos2Row->id}/status", [
            'status' => 'processing',
        ])->assertStatus(403);
        $this->asToken($token1)->postJson("/api/camp-admin/volunteers/{$vol2->volunteer_id}/tasks", [
            'title' => 'Cross-camp task attempt',
        ])->assertStatus(403);

        // 6. Org Admin reassigns Camp Admin 2 -> Camp 1, then deactivates Camp Admin 2
        $this->asToken($orgAToken)->patchJson("/api/organization/camp-admins/{$campAdmin2Id}/camp", [
            'shelter_id' => $camp1Id,
        ])->assertStatus(200)->assertJsonPath('camp_admin.shelter_id', $camp1Id);

        $this->asToken($token2)->getJson('/api/camp-admin/overview')
            ->assertStatus(200)
            ->assertJsonPath('camp.shelter_id', $camp1Id);

        $this->asToken($orgAToken)->patchJson("/api/organization/camp-admins/{$campAdmin2Id}/status", [
            'is_active' => false,
        ])->assertStatus(200)->assertJsonPath('camp_admin.is_active', false);

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/login', [
            'email' => 'camp.highland.2@example.org',
            'password' => 'CampPass#2026',
        ])->assertStatus(403);
    }
}
