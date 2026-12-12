<?php

namespace Tests\Feature;

use App\Models\EmergencyRequest;
use App\Models\Organization;
use App\Models\Shelter;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MainAdminGovernanceRedesignTest extends TestCase
{
    use RefreshDatabase;

    private function seedPlatform(): array
    {
        $admin = User::create([
            'name' => 'Platform Governor',
            'email' => 'governor@platform.test',
            'password' => Hash::make('AdminPass123!'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $orgA = Organization::create([
            'name' => 'Org Alpha Relief',
            'type' => 'ngo',
            'registration_number' => 'GOV-ORG-A',
            'email' => 'alpha@gov.test',
            'phone' => '+91-9000010001',
            'area' => 'Bengaluru East',
            'status' => 'pending_verification',
        ]);

        $orgB = Organization::create([
            'name' => 'Org Beta Medical',
            'type' => 'hospital',
            'registration_number' => 'GOV-ORG-B',
            'email' => 'beta@gov.test',
            'phone' => '+91-9000020002',
            'area' => 'Mysuru',
            'status' => 'active',
        ]);

        $orgUser = User::create([
            'name' => 'Org Coordinator A',
            'email' => 'orgA@gov.test',
            'password' => Hash::make('OrgPass123!'),
            'role' => 'organization',
            'organization_id' => $orgA->id,
            'is_active' => true,
        ]);

        $camp = Shelter::create([
            'shelter_name' => 'Old Central Shelter',
            'area' => 'Central Zone',
            'capacity' => 100,
            'current_occupancy' => 20,
            'status' => 'OPEN',
        ]);

        $campAdmin = User::create([
            'name' => 'Camp Admin Central',
            'email' => 'camp.central@gov.test',
            'password' => Hash::make('CampPass123!'),
            'role' => 'camp_admin',
            'shelter_id' => $camp->shelter_id,
            'is_active' => true,
        ]);

        $volUserA = User::create([
            'name' => 'Vol Alpha',
            'email' => 'vol.a@gov.test',
            'password' => Hash::make('VolPass123!'),
            'role' => 'volunteer',
            'organization_id' => $orgA->id,
            'is_active' => true,
        ]);
        $volA = Volunteer::create([
            'user_id' => $volUserA->id,
            'volunteer_code' => 'VOL-GOV-A1',
            'name' => 'Vol Alpha',
            'phone' => '+91-9111100001',
            'skills' => 'Medical',
            'assigned_area' => 'Bengaluru East',
            'organization_id' => $orgA->id,
            'is_available' => true,
            'assignment_status' => 'available',
        ]);
        $volUserA->update(['volunteer_id' => $volA->volunteer_id]);

        $volUserB = User::create([
            'name' => 'Vol Beta',
            'email' => 'vol.b@gov.test',
            'password' => Hash::make('VolPass123!'),
            'role' => 'volunteer',
            'organization_id' => $orgB->id,
            'is_active' => true,
        ]);
        $volB = Volunteer::create([
            'user_id' => $volUserB->id,
            'volunteer_code' => 'VOL-GOV-B2',
            'name' => 'Vol Beta',
            'phone' => '+91-9111100002',
            'skills' => 'Rescue',
            'assigned_area' => 'Mysuru',
            'organization_id' => $orgB->id,
            'is_available' => true,
            'assignment_status' => 'available',
        ]);
        $volUserB->update(['volunteer_id' => $volB->volunteer_id]);

        return compact('admin', 'orgA', 'orgB', 'orgUser', 'camp', 'campAdmin', 'volUserA', 'volA', 'volUserB', 'volB');
    }

    public function test_main_admin_can_register_and_update_relief_camps_and_assign_organization(): void
    {
        $p = $this->seedPlatform();
        $token = $p['admin']->createToken('admin')->plainTextToken;

        // 1. Register new camp with GPS coordinates & organization
        $createRes = $this->withToken($token)->postJson('/api/admin/camps', [
            'shelter_name' => 'Whitefield Relief Hub',
            'camp_type' => 'relief_camp',
            'area' => 'Whitefield',
            'address' => 'Main ITPL Road, Bengaluru',
            'latitude' => 12.9698,
            'longitude' => 77.7499,
            'capacity' => 250,
            'current_occupancy' => 35,
            'status' => 'OPEN',
            'organization_id' => $p['orgA']->id,
            'contact_person' => 'Meera Nair',
            'contact_phone' => '+91-9888877777',
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('camp.shelter_name', 'Whitefield Relief Hub')
            ->assertJsonPath('camp.organization_id', $p['orgA']->id)
            ->assertJsonPath('camp.latitude', 12.9698)
            ->assertJsonPath('camp.longitude', 77.7499);

        $newCampId = $createRes->json('camp.shelter_id');

        // 2. Reject invalid occupancy > capacity (422) and partial GPS coordinates (422)
        $this->withToken($token)->putJson("/api/admin/camps/{$newCampId}", [
            'capacity' => 50,
            'current_occupancy' => 80,
        ])->assertStatus(422);

        $this->withToken($token)->putJson("/api/admin/camps/{$newCampId}", [
            'latitude' => 13.0001,
            'longitude' => null,
        ])->assertStatus(422);

        // 3. Valid camp update changes GPS, district, capacity, status, and reassigns org
        $sos = EmergencyRequest::create([
            'request_number' => 'SOS-GOV-001',
            'request_type' => 'SOS',
            'emergency_type' => 'Flood',
            'shelter_id' => $p['camp']->shelter_id,
            'people_affected' => 5,
            'priority' => 'high',
            'status' => 'pending',
        ]);

        $this->withToken($token)->putJson("/api/admin/camps/{$p['camp']->shelter_id}", [
            'area' => 'Bengaluru Central Updated',
            'latitude' => 12.9716,
            'longitude' => 77.5946,
            'capacity' => 120,
            'current_occupancy' => 120,
            'organization_id' => $p['orgB']->id,
        ])->assertOk()
            ->assertJsonPath('camp.area', 'Bengaluru Central Updated')
            ->assertJsonPath('camp.status', 'FULL')
            ->assertJsonPath('camp.organization_id', $p['orgB']->id);

        // Camp admin & unowned SOS inherited orgB
        $this->assertDatabaseHas('users', [
            'id' => $p['campAdmin']->id,
            'organization_id' => $p['orgB']->id,
        ]);
        $this->assertDatabaseHas('emergency_requests', [
            'id' => $sos->id,
            'organization_id' => $p['orgB']->id,
        ]);

        // Activity logs recorded camp_created and camp_updated
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'camp_created', 'entity_id' => (string) $newCampId]);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'camp_updated', 'entity_id' => (string) $p['camp']->shelter_id]);
    }

    public function test_main_admin_can_approve_verify_organizations_and_monitor_volunteers_across_orgs(): void
    {
        $p = $this->seedPlatform();
        $token = $p['admin']->createToken('admin')->plainTextToken;

        // Approve pending_verification organization -> active
        $this->withToken($token)->patchJson("/api/admin/organizations/{$p['orgA']->id}/status", [
            'status' => 'active',
        ])->assertOk()->assertJsonPath('organization.status', 'active');

        // Monitor volunteers across all organizations
        $this->withToken($token)->getJson('/api/admin/volunteers')
            ->assertOk()
            ->assertJsonCount(2, 'volunteers');

        // Filter volunteers by orgB
        $this->withToken($token)->getJson("/api/admin/volunteers?organization_id={$p['orgB']->id}")
            ->assertOk()
            ->assertJsonCount(1, 'volunteers')
            ->assertJsonPath('volunteers.0.volunteer_code', 'VOL-GOV-B2');

        // Suspend volunteer user account via Admin governance endpoint
        $this->withToken($token)->patchJson("/api/admin/users/{$p['volUserA']->id}/status", [
            'is_active' => false,
        ])->assertOk()->assertJsonPath('user.is_active', false);

        $this->withToken($token)->getJson("/api/admin/volunteers?organization_id={$p['orgA']->id}")
            ->assertOk()
            ->assertJsonPath('volunteers.0.user_is_active', false);
    }

    public function test_non_admin_roles_cannot_access_new_admin_governance_endpoints(): void
    {
        $p = $this->seedPlatform();

        foreach ([$p['orgUser'], $p['campAdmin'], $p['volUserA']] as $actor) {
            $token = $actor->createToken('test')->plainTextToken;
            $this->app['auth']->forgetGuards();
            $this->withToken($token)->postJson('/api/admin/camps', [])->assertStatus(403);
            $this->withToken($token)->putJson("/api/admin/camps/{$p['camp']->shelter_id}", [])->assertStatus(403);
            $this->withToken($token)->getJson('/api/admin/volunteers')->assertStatus(403);
        }
    }
}
