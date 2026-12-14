<?php

namespace Tests\Feature;

use App\Models\DisasterEvent;
use App\Models\Distribution;
use App\Models\EmergencyRequest;
use App\Models\Organization;
use App\Models\ReliefRequest;
use App\Models\Resource;
use App\Models\Shelter;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function seedActors(): array
    {
        $org = Organization::create([
            'name' => 'Red Cross Relief',
            'type' => 'ngo',
            'registration_number' => 'RC-2026-01',
            'email' => 'rc@example.org',
            'phone' => '9000010000',
            'area' => 'Central Zone',
            'status' => 'active',
        ]);

        $admin = User::create([
            'name' => 'HQ Admin',
            'email' => 'admin@example.org',
            'password' => Hash::make('AdminPass#123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $orgUser = User::create([
            'name' => 'Org Coordinator',
            'email' => 'org@example.org',
            'password' => Hash::make('OrgPass#123'),
            'role' => 'organization',
            'organization_id' => $org->id,
            'is_active' => true,
        ]);

        $shelter = Shelter::create([
            'shelter_name' => 'Central High School Camp',
            'camp_type' => 'relief_camp',
            'area' => 'Central Zone',
            'capacity' => 200,
            'current_occupancy' => 80,
            'status' => 'OPEN',
            'organization_id' => $org->id,
        ]);

        $campAdmin = User::create([
            'name' => 'Camp Head Asha',
            'email' => 'camphead@example.org',
            'password' => Hash::make('CampPass#123'),
            'role' => 'camp_head',
            'shelter_id' => $shelter->shelter_id,
            'is_active' => true,
        ]);

        $volunteerUser = User::create([
            'name' => 'Vol Arjun',
            'email' => 'arjun@example.org',
            'password' => Hash::make('VolPass#123'),
            'role' => 'volunteer',
            'is_active' => true,
        ]);

        $volunteer = Volunteer::create([
            'user_id' => $volunteerUser->id,
            'volunteer_code' => 'VOL-2026-0001',
            'name' => 'Vol Arjun',
            'phone' => '9111122222',
            'skills' => 'Water Rescue, First Aid',
            'assigned_area' => 'Central Zone',
            'organization_id' => $org->id,
            'is_available' => true,
            'assignment_status' => 'available',
        ]);

        return compact('org', 'admin', 'orgUser', 'shelter', 'campAdmin', 'volunteerUser', 'volunteer');
    }

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_admin_routes_enforce_role_based_access_control(): void
    {
        $actors = $this->seedActors();

        // 1. Unauthenticated blocked (401)
        $this->getJson('/api/admin/overview')->assertStatus(401);

        // 2. Non-admin roles blocked (403)
        foreach ([$actors['orgUser'], $actors['campAdmin'], $actors['volunteerUser']] as $nonAdmin) {
            $token = $nonAdmin->createToken('test')->plainTextToken;
            $this->asToken($token)->getJson('/api/admin/overview')->assertStatus(403);
            $this->asToken($token)->postJson('/api/admin/disasters', [])->assertStatus(403);
        }

        // 3. Admin allowed (200)
        $adminToken = $actors['admin']->createToken('admin')->plainTextToken;
        $this->asToken($adminToken)
            ->getJson('/api/admin/overview')
            ->assertStatus(200)
            ->assertJsonPath('metrics.total_organizations', 1)
            ->assertJsonPath('metrics.total_volunteers', 1)
            ->assertJsonPath('metrics.total_camps', 1);
    }

    public function test_admin_can_manage_organizations_users_and_block_deactivated_login(): void
    {
        $actors = $this->seedActors();
        $adminToken = $actors['admin']->createToken('admin')->plainTextToken;

        // Organization status toggle & details
        $this->asToken($adminToken)
            ->getJson('/api/admin/organizations')
            ->assertStatus(200)
            ->assertJsonCount(1, 'organizations');

        $this->asToken($adminToken)
            ->getJson("/api/admin/organizations/{$actors['org']->id}")
            ->assertStatus(200)
            ->assertJsonPath('organization.name', 'Red Cross Relief');

        $this->asToken($adminToken)
            ->patchJson("/api/admin/organizations/{$actors['org']->id}/status", ['status' => 'suspended'])
            ->assertStatus(200)
            ->assertJsonPath('organization.status', 'suspended');

        // User management: cannot deactivate self
        $this->asToken($adminToken)
            ->patchJson("/api/admin/users/{$actors['admin']->id}/status", ['is_active' => false])
            ->assertStatus(422);

        // Deactivate org user and verify login is blocked (403)
        $this->asToken($adminToken)
            ->patchJson("/api/admin/users/{$actors['orgUser']->id}/status", ['is_active' => false])
            ->assertStatus(200)
            ->assertJsonPath('user.is_active', false);

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/login', [
            'email' => 'org@example.org',
            'password' => 'OrgPass#123',
        ])->assertStatus(403);

        // Reactivate & verify role assignment
        $this->asToken($adminToken)
            ->patchJson("/api/admin/users/{$actors['orgUser']->id}/status", ['is_active' => true])
            ->assertStatus(200);

        $this->asToken($adminToken)
            ->patchJson("/api/admin/users/{$actors['campAdmin']->id}/role", ['role' => 'camp_head', 'shelter_id' => $actors['shelter']->shelter_id])
            ->assertStatus(200);
    }

    public function test_admin_disasters_sos_rescue_coordination_camps_resources_reports_and_logs(): void
    {
        $actors = $this->seedActors();
        $adminToken = $actors['admin']->createToken('admin')->plainTextToken;

        // Create & update disaster event
        $evtRes = $this->asToken($adminToken)
            ->postJson('/api/admin/disasters', [
                'title' => 'Coastal Cyclone 2026',
                'type' => 'cyclone',
                'severity' => 'critical',
                'location_name' => 'East Coast',
                'description' => 'Severe cyclonic surge',
            ])->assertStatus(201);
        $eventId = $evtRes->json('disaster.id');

        $this->asToken($adminToken)
            ->putJson("/api/admin/disasters/{$eventId}", ['severity' => 'high', 'status' => 'active'])
            ->assertStatus(200)
            ->assertJsonPath('disaster.severity', 'high');

        // Seed SOS, Resources, Distribution, ReliefRequest
        $sos1 = EmergencyRequest::create([
            'request_number' => 'DMS-SOS-2026-00101',
            'disaster_event_id' => $eventId,
            'request_type' => 'SOS',
            'description' => 'Flooded street rescue',
            'location_name' => 'East Coast Harbor',
            'people_affected' => 4,
            'priority' => 'high',
            'status' => 'submitted',
            'source' => 'android_sos',
        ]);

        $sos2 = EmergencyRequest::create([
            'request_number' => 'DMS-SOS-2026-00102',
            'disaster_event_id' => $eventId,
            'request_type' => 'Rescue',
            'description' => 'Bridge trapped family',
            'location_name' => 'North Pier',
            'people_affected' => 3,
            'priority' => 'medium',
            'status' => 'pending',
        ]);

        $resource = Resource::create([
            'item_name' => 'Drinking Water Bottles',
            'category' => 'water',
            'quantity_available' => 25, // shortage <= 50
            'unit' => 'cases',
            'warehouse_location' => 'Central Depot',
            'organization_id' => $actors['org']->id,
        ]);

        Distribution::create([
            'request_id' => $sos1->request_number,
            'resource_id' => $resource->resource_id,
            'quantity_distributed' => 10,
            'distributed_by_volunteer_id' => $actors['volunteer']->volunteer_id,
            'organization_id' => $actors['org']->id,
            'delivery_status' => 'completed',
        ]);

        ReliefRequest::create([
            'request_id' => 'REL-1001',
            'citizen_name' => 'Sita Devi',
            'phone' => '9888811111',
            'area' => 'East Coast',
            'urgency_level' => 'high',
            'resource_type_needed' => 'Drinking Water',
            'quantity_needed' => 20,
            'status' => 'pending',
        ]);

        // Main Admin SOS & Rescue Coordination endpoints are removed (delegated to Organization / Camp Admin)
        $this->asToken($adminToken)->getJson('/api/admin/sos-requests')->assertStatus(404);
        $this->asToken($adminToken)->getJson('/api/admin/rescue-coordination')->assertStatus(404);
        $patchRemoved = $this->asToken($adminToken)->patchJson("/api/admin/sos-requests/{$sos1->id}", ['priority' => 'critical']);
        $this->assertTrue(in_array($patchRemoved->status(), [404, 405], true));
        $assignRemoved = $this->asToken($adminToken)->postJson('/api/admin/rescue-coordination/assign', [
            'volunteer_id' => $actors['volunteer']->volunteer_id,
            'emergency_request_id' => $sos1->id,
        ]);
        $this->assertTrue(in_array($assignRemoved->status(), [404, 405], true));

        // Organization Admin performs rescue dispatch (not Main Admin)
        $sos1->update(['organization_id' => $actors['org']->id]);
        $orgToken = $actors['orgUser']->createToken('org')->plainTextToken;
        $this->asToken($orgToken)
            ->postJson("/api/organization/sos-requests/{$sos1->id}/assign-volunteer", [
                'volunteer_id' => $actors['volunteer']->volunteer_id,
                'notes' => 'Dispatched by Organization Admin',
            ])->assertStatus(201);

        // Camps monitoring (includes assigned camp_head)
        $this->asToken($adminToken)
            ->getJson('/api/admin/camps')
            ->assertStatus(200)
            ->assertJsonPath('camps.0.available_capacity', 120)
            ->assertJsonPath('camps.0.camp_admins.0.email', 'camphead@example.org');

        // Resources monitoring (identifies shortage & pending requests)
        $this->asToken($adminToken)
            ->getJson('/api/admin/resources?shortages_only=1')
            ->assertStatus(200)
            ->assertJsonPath('summary.shortage_items_count', 1)
            ->assertJsonPath('summary.pending_requests_count', 1);

        // Reports & analytics
        $this->asToken($adminToken)
            ->getJson('/api/admin/reports')
            ->assertStatus(200)
            ->assertJsonPath('rescue_summary.total', 2)
            ->assertJsonPath('volunteer_assignments.total_assignments', 1);

        // Activity logs include admin actions
        $this->asToken($adminToken)
            ->getJson('/api/admin/activity-logs?category=admin')
            ->assertStatus(200)
            ->assertJsonPath('logs.0.category', 'admin');
    }

    public function test_admin_can_create_users_of_any_role_and_enforces_validation(): void
    {
        $actors = $this->seedActors();
        $adminToken = $actors['admin']->createToken('admin')->plainTextToken;
        $orgToken = $actors['orgUser']->createToken('org')->plainTextToken;
        $campToken = $actors['campAdmin']->createToken('camp')->plainTextToken;

        // Unauthenticated & non-admin users are rejected
        $this->postJson('/api/admin/users', [])->assertStatus(401);
        $this->asToken($orgToken)->postJson('/api/admin/users', [])->assertStatus(403);
        $this->asToken($campToken)->postJson('/api/admin/users', [])->assertStatus(403);

        // 1. Create Admin user (clears org/shelter bindings)
        $this->asToken($adminToken)
            ->postJson('/api/admin/users', [
                'name' => 'Second Admin',
                'email' => 'ADMIN2@EXAMPLE.ORG ',
                'password' => 'AdminPass#123',
                'role' => 'admin',
                'organization_id' => $actors['org']->id,
                'shelter_id' => $actors['shelter']->shelter_id,
            ])
            ->assertStatus(201)
            ->assertJsonPath('user.email', 'admin2@example.org')
            ->assertJsonPath('user.role', 'admin')
            ->assertJsonPath('user.organization_id', null)
            ->assertJsonPath('user.shelter_id', null);

        // 2. Create Organization user
        $this->asToken($adminToken)
            ->postJson('/api/admin/users', [
                'name' => 'Org Ops Manager',
                'email' => 'org.ops@example.org',
                'password' => 'OrgPass#1234',
                'role' => 'organization',
                'organization_id' => $actors['org']->id,
            ])
            ->assertStatus(201)
            ->assertJsonPath('user.role', 'organization')
            ->assertJsonPath('user.organization_id', $actors['org']->id)
            ->assertJsonPath('user.organization_name', 'Red Cross Relief');

        // 3. Create Camp Admin user (inherits organization_id from shelter)
        $this->asToken($adminToken)
            ->postJson('/api/admin/users', [
                'name' => 'Camp Admin Alpha',
                'email' => 'camp.alpha@example.org',
                'password' => 'CampPass#1234',
                'role' => 'camp_admin',
                'shelter_id' => $actors['shelter']->shelter_id,
            ])
            ->assertStatus(201)
            ->assertJsonPath('user.role', 'camp_admin')
            ->assertJsonPath('user.shelter_id', $actors['shelter']->shelter_id)
            ->assertJsonPath('user.organization_id', $actors['org']->id);

        // Verify new Camp Admin can log in and access camp portal
        $this->app['auth']->forgetGuards();
        $campLogin = $this->postJson('/api/login', [
            'email' => 'camp.alpha@example.org',
            'password' => 'CampPass#1234',
        ])->assertStatus(200);
        $this->asToken($campLogin->json('token'))
            ->getJson('/api/camp-admin/overview')
            ->assertStatus(200)
            ->assertJsonPath('camp.shelter_id', $actors['shelter']->shelter_id);

        // 4. Create Camp Head user
        $this->app['auth']->forgetGuards();
        $this->asToken($adminToken)
            ->postJson('/api/admin/users', [
                'name' => 'Camp Head Beta',
                'email' => 'camp.beta@example.org',
                'password' => 'CampPass#5678',
                'role' => 'camp_head',
                'shelter_id' => $actors['shelter']->shelter_id,
            ])
            ->assertStatus(201)
            ->assertJsonPath('user.role', 'camp_head')
            ->assertJsonPath('user.shelter_name', $actors['shelter']->shelter_name);

        // 5. Create Volunteer user (auto-provisions Volunteer record & VOL code)
        $volRes = $this->asToken($adminToken)
            ->postJson('/api/admin/users', [
                'name' => 'Field Medic Ravi',
                'email' => 'medic.ravi@example.org',
                'password' => 'VolPass#1234',
                'role' => 'volunteer',
                'organization_id' => $actors['org']->id,
                'shelter_id' => $actors['shelter']->shelter_id,
                'phone' => '+919876500001',
                'skills' => 'Trauma First Aid, Ambulance',
                'experience_years' => 4,
                'assigned_area' => 'North Zone',
            ])
            ->assertStatus(201)
            ->assertJsonPath('user.role', 'volunteer');

        $this->assertNotNull($volRes->json('user.volunteer_id'));
        $this->assertStringStartsWith('VOL-', (string) $volRes->json('user.volunteer_code'));

        // Verify volunteer can authenticate via volunteer login endpoint
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/volunteer/login', [
            'identifier' => 'medic.ravi@example.org',
            'password' => 'VolPass#1234',
        ])->assertStatus(200);

        // Validation: duplicate email and missing volunteer phone rejected
        $this->app['auth']->forgetGuards();
        $this->asToken($adminToken)
            ->postJson('/api/admin/users', [
                'name' => 'Dup Admin',
                'email' => 'admin2@example.org',
                'password' => 'AdminPass#123',
                'role' => 'admin',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->asToken($adminToken)
            ->postJson('/api/admin/users', [
                'name' => 'No Phone Volunteer',
                'email' => 'nophone@example.org',
                'password' => 'VolPass#1234',
                'role' => 'volunteer',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['phone']);
    }

    public function test_admin_can_create_organization_and_optional_coordinator(): void
    {
        $actors = $this->seedActors();
        $adminToken = $actors['admin']->createToken('admin')->plainTextToken;

        // 1. Create organization without coordinator account
        $orgOnly = $this->asToken($adminToken)
            ->postJson('/api/admin/organizations', [
                'name' => 'Mercy Medical Corps',
                'type' => 'hospital',
                'registration_number' => 'HOSP-2026-88',
                'email' => 'ops@mercymedical.org',
                'phone' => '+91-9876511111',
                'area' => 'West Zone',
                'status' => 'active',
                'description' => 'Emergency trauma and field hospital unit',
            ])
            ->assertStatus(201)
            ->assertJsonPath('organization.name', 'Mercy Medical Corps')
            ->assertJsonPath('organization.type', 'hospital')
            ->assertJsonPath('organization.registration_number', 'HOSP-2026-88')
            ->assertJsonPath('organization.status', 'active')
            ->assertJsonPath('coordinator_user', null);

        $orgOnlyId = $orgOnly->json('organization.id');
        $this->assertDatabaseHas('organizations', [
            'id' => $orgOnlyId,
            'registration_number' => 'HOSP-2026-88',
            'email' => 'ops@mercymedical.org',
        ]);
        $this->assertDatabaseHas('admin_activity_logs', [
            'action' => 'organization_created',
            'entity_type' => 'organization',
            'entity_id' => (string) $orgOnlyId,
        ]);

        // 2. Create organization with initial coordinator account
        $withCoord = $this->asToken($adminToken)
            ->postJson('/api/admin/organizations', [
                'name' => 'Coastal Rescue Alliance',
                'type' => 'rescue_agency',
                'registration_number' => 'RES-2026-99',
                'email' => 'contact@coastalrescue.org',
                'phone' => '+91-9876522222',
                'area' => 'Coastal District',
                'status' => 'pending_verification',
                'create_coordinator' => true,
                'coordinator_name' => 'Capt. Vikram Rao',
                'coordinator_email' => 'vikram@coastalrescue.org',
                'coordinator_password' => 'RescuePass#123',
            ])
            ->assertStatus(201)
            ->assertJsonPath('organization.status', 'pending_verification')
            ->assertJsonPath('coordinator_user.role', 'organization')
            ->assertJsonPath('coordinator_user.email', 'vikram@coastalrescue.org');

        $coastalOrgId = $withCoord->json('organization.id');
        $this->assertSame($coastalOrgId, $withCoord->json('coordinator_user.organization_id'));

        // Coordinator can log in via /api/login and access org dashboard
        $this->app['auth']->forgetGuards();
        $coordLogin = $this->postJson('/api/login', [
            'email' => 'vikram@coastalrescue.org',
            'password' => 'RescuePass#123',
        ])
            ->assertStatus(200)
            ->assertJsonPath('user.role', 'organization')
            ->assertJsonPath('user.organization_id', $coastalOrgId);

        $this->asToken($coordLogin->json('token'))
            ->getJson('/api/organization/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('organization.id', $coastalOrgId);
    }

    public function test_admin_create_organization_enforces_authorization_and_uniqueness(): void
    {
        $actors = $this->seedActors();
        $adminToken = $actors['admin']->createToken('admin')->plainTextToken;
        $orgToken = $actors['orgUser']->createToken('org')->plainTextToken;
        $campToken = $actors['campAdmin']->createToken('camp')->plainTextToken;
        $volToken = $actors['volunteerUser']->createToken('vol')->plainTextToken;

        $payload = [
            'name' => 'Unauthorized Org',
            'type' => 'ngo',
            'registration_number' => 'NGO-UNAUTH-01',
            'email' => 'unauth@example.org',
            'phone' => '9999999999',
            'area' => 'North Zone',
        ];

        $this->postJson('/api/admin/organizations', $payload)->assertStatus(401);
        $this->asToken($orgToken)->postJson('/api/admin/organizations', $payload)->assertStatus(403);
        $this->asToken($campToken)->postJson('/api/admin/organizations', $payload)->assertStatus(403);
        $this->asToken($volToken)->postJson('/api/admin/organizations', $payload)->assertStatus(403);

        // Duplicate registration_number, organization email, and coordinator email rejected
        $this->app['auth']->forgetGuards();
        $this->asToken($adminToken)
            ->postJson('/api/admin/organizations', [
                'name' => 'Duplicate Org',
                'type' => 'ngo',
                'registration_number' => 'RC-2026-01',
                'email' => 'rc@example.org',
                'phone' => '9000010000',
                'area' => 'Central Zone',
                'create_coordinator' => true,
                'coordinator_name' => 'Dup Coord',
                'coordinator_email' => 'org@example.org',
                'coordinator_password' => 'CoordPass#123',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['registration_number', 'email', 'coordinator_email']);
    }
}
