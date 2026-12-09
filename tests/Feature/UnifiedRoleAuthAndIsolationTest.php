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

class UnifiedRoleAuthAndIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function seedRoleMatrix(): array
    {
        $orgA = Organization::create([
            'name' => 'Org Alpha',
            'type' => 'ngo',
            'registration_number' => 'AUTH-ORG-A',
            'email' => 'orga@example.org',
            'phone' => '9000010001',
            'area' => 'North Zone',
            'status' => 'active',
        ]);

        $orgB = Organization::create([
            'name' => 'Org Beta',
            'type' => 'ngo',
            'registration_number' => 'AUTH-ORG-B',
            'email' => 'orgb@example.org',
            'phone' => '9000010002',
            'area' => 'South Zone',
            'status' => 'active',
        ]);

        $campA = Shelter::create([
            'shelter_name' => 'Alpha Hall',
            'camp_type' => 'relief_camp',
            'area' => 'North Zone',
            'latitude' => 13.1143,
            'longitude' => 80.2400,
            'capacity' => 200,
            'current_occupancy' => 40,
            'status' => 'OPEN',
            'organization_id' => $orgA->id,
        ]);

        $campB = Shelter::create([
            'shelter_name' => 'Beta Hall',
            'camp_type' => 'relief_camp',
            'area' => 'South Zone',
            'latitude' => 12.9716,
            'longitude' => 77.5946,
            'capacity' => 200,
            'current_occupancy' => 40,
            'status' => 'OPEN',
            'organization_id' => $orgB->id,
        ]);

        $admin = User::create([
            'name' => 'Main Admin',
            'email' => 'admin.auth@example.org',
            'password' => Hash::make('AdminPass#123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $orgUserA = User::create([
            'name' => 'Org A Coord',
            'email' => 'org.auth.a@example.org',
            'password' => Hash::make('OrgPass#123'),
            'role' => 'organization',
            'organization_id' => $orgA->id,
            'is_active' => true,
        ]);

        $orgUserB = User::create([
            'name' => 'Org B Coord',
            'email' => 'org.auth.b@example.org',
            'password' => Hash::make('OrgPass#123'),
            'role' => 'organization',
            'organization_id' => $orgB->id,
            'is_active' => true,
        ]);

        $campHeadA = User::create([
            'name' => 'Camp Head A',
            'email' => 'camp.head.a@example.org',
            'password' => Hash::make('CampPass#123'),
            'role' => 'camp_head',
            'organization_id' => $orgA->id,
            'shelter_id' => $campA->shelter_id,
            'is_active' => true,
        ]);

        $campAdminB = User::create([
            'name' => 'Camp Admin B',
            'email' => 'camp.admin.b@example.org',
            'password' => Hash::make('CampPass#123'),
            'role' => 'camp_admin',
            'organization_id' => $orgB->id,
            'shelter_id' => $campB->shelter_id,
            'is_active' => true,
        ]);

        $volUser = User::create([
            'name' => 'Volunteer Maya',
            'email' => 'vol.maya@example.org',
            'password' => Hash::make('VolPass#123'),
            'role' => 'volunteer',
            'organization_id' => $orgA->id,
            'shelter_id' => $campA->shelter_id,
            'is_active' => true,
        ]);

        $volunteer = Volunteer::create([
            'user_id' => $volUser->id,
            'volunteer_code' => 'VOL-2026-0777',
            'name' => 'Volunteer Maya',
            'phone' => '9876543210',
            'skills' => 'First Aid',
            'organization_id' => $orgA->id,
            'shelter_id' => $campA->shelter_id,
            'is_available' => true,
            'assignment_status' => 'available',
        ]);
        $volUser->update(['volunteer_id' => $volunteer->volunteer_id]);

        return compact(
            'orgA',
            'orgB',
            'campA',
            'campB',
            'admin',
            'orgUserA',
            'orgUserB',
            'campHeadA',
            'campAdminB',
            'volUser',
            'volunteer'
        );
    }

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    public function test_single_login_endpoint_returns_role_specific_redirects_and_preserves_android_auth(): void
    {
        $s = $this->seedRoleMatrix();

        // 1. Admin login -> /admin
        $this->postJson('/api/login', [
            'email' => 'ADMIN.AUTH@EXAMPLE.ORG ',
            'password' => 'AdminPass#123',
        ])->assertStatus(200)
            ->assertJsonPath('redirect_to', '/admin')
            ->assertJsonPath('user.role', 'admin');

        // 2. Organization login -> /organization
        $this->postJson('/api/login', [
            'email' => 'org.auth.a@example.org',
            'password' => 'OrgPass#123',
        ])->assertStatus(200)
            ->assertJsonPath('redirect_to', '/organization')
            ->assertJsonPath('user.role', 'organization')
            ->assertJsonPath('user.organization.id', $s['orgA']->id);

        // 3. Camp Head / Camp Admin login -> /camp-admin
        $this->postJson('/api/login', [
            'email' => 'camp.head.a@example.org',
            'password' => 'CampPass#123',
        ])->assertStatus(200)
            ->assertJsonPath('redirect_to', '/camp-admin')
            ->assertJsonPath('user.role', 'camp_head')
            ->assertJsonPath('user.shelter.shelter_id', $s['campA']->shelter_id);

        $this->postJson('/api/login', [
            'email' => 'camp.admin.b@example.org',
            'password' => 'CampPass#123',
        ])->assertStatus(200)
            ->assertJsonPath('redirect_to', '/camp-admin')
            ->assertJsonPath('user.role', 'camp_admin');

        // 4. Volunteer web login -> /volunteer with volunteer_code and Sanctum token
        $volLogin = $this->postJson('/api/login', [
            'email' => 'vol.maya@example.org',
            'password' => 'VolPass#123',
        ])->assertStatus(200)
            ->assertJsonPath('redirect_to', '/volunteer')
            ->assertJsonPath('user.role', 'volunteer')
            ->assertJsonPath('user.volunteer_code', 'VOL-2026-0777');

        $volToken = $volLogin->json('token');
        $this->asToken($volToken)->getJson('/api/me')
            ->assertStatus(200)
            ->assertJsonPath('redirect_to', '/volunteer')
            ->assertJsonPath('user.volunteer_code', 'VOL-2026-0777');

        // Android volunteer login endpoint remains compatible
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/volunteer/login', [
            'identifier' => 'VOL-2026-0777',
            'password' => 'VolPass#123',
        ])->assertStatus(200)
            ->assertJsonPath('data.volunteer.volunteer_code', 'VOL-2026-0777');

        // Deactivated user blocked
        $s['volUser']->update(['is_active' => false]);
        $this->postJson('/api/login', [
            'email' => 'vol.maya@example.org',
            'password' => 'VolPass#123',
        ])->assertStatus(403);
    }

    public function test_backend_enforces_strict_role_organization_and_camp_isolation_while_public_sos_stays_open(): void
    {
        $s = $this->seedRoleMatrix();

        // Public SOS works with ZERO authentication
        $this->postJson('/api/v1/sos-requests', [
            'client_message_id' => 'public-open-sos-1',
            'emergency_type' => 'Flood',
            'latitude' => 13.1143,
            'longitude' => 80.2400,
        ])->assertStatus(201)->assertJsonPath('data.associated_camp.shelter_id', $s['campA']->shelter_id);

        $sosA = EmergencyRequest::where('client_message_id', 'public-open-sos-1')->firstOrFail();

        $sosB = EmergencyRequest::create([
            'request_number' => 'DMS-SOS-2026-99002',
            'shelter_id' => $s['campB']->shelter_id,
            'organization_id' => $s['orgB']->id,
            'request_type' => 'SOS',
            'priority' => 'high',
            'status' => 'pending',
        ]);

        $sosUnowned = EmergencyRequest::create([
            'request_number' => 'DMS-SOS-2026-99003',
            'shelter_id' => null,
            'organization_id' => null,
            'request_type' => 'SOS',
            'priority' => 'medium',
            'status' => 'pending',
        ]);

        $orgAToken = $s['orgUserA']->createToken('oa')->plainTextToken;
        $campAToken = $s['campHeadA']->createToken('ca')->plainTextToken;
        $volToken = $s['volUser']->createToken('vol')->plainTextToken;

        // Camp Head & Volunteer CANNOT access Organization Portal APIs even when organization_id matches
        foreach ([$campAToken, $volToken] as $nonOrgToken) {
            $this->asToken($nonOrgToken)->getJson('/api/organization/dashboard')->assertStatus(403);
            $this->asToken($nonOrgToken)->getJson('/api/my-shelters')->assertStatus(403);
            $this->asToken($nonOrgToken)->getJson('/api/my-resources')->assertStatus(403);
        }

        // Organization & Volunteer CANNOT access Camp Admin or Main Admin APIs
        $this->asToken($orgAToken)->getJson('/api/camp-admin/overview')->assertStatus(403);
        $this->asToken($orgAToken)->getJson('/api/admin/overview')->assertStatus(403);
        $this->asToken($orgAToken)->getJson('/api/volunteer/dashboard')->assertStatus(403);
        $this->asToken($volToken)->getJson('/api/camp-admin/overview')->assertStatus(403);

        // /api/v1/emergency-alerts isolates Org A from Org B and unowned NULL alerts
        $this->asToken($orgAToken)->getJson('/api/v1/emergency-alerts')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $sosA->id);

        $this->asToken($orgAToken)->getJson("/api/v1/emergency-alerts/{$sosB->id}")->assertStatus(403);
        $this->asToken($orgAToken)->getJson("/api/v1/emergency-alerts/{$sosUnowned->id}")->assertStatus(403);
        $this->asToken($orgAToken)->patchJson("/api/v1/emergency-alerts/{$sosB->id}/status", [
            'status' => 'processing',
        ])->assertStatus(403);

        // Camp Head A sees ONLY Camp A SOS on v1/emergency-alerts and cannot touch Camp B SOS
        $this->asToken($campAToken)->getJson('/api/v1/emergency-alerts')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $sosA->id);
        $this->asToken($campAToken)->getJson("/api/v1/emergency-alerts/{$sosB->id}")->assertStatus(403);
        $this->asToken($campAToken)->patchJson("/api/v1/emergency-alerts/{$sosB->id}/status", [
            'status' => 'processing',
        ])->assertStatus(403);

        // Cross-org /api/assignments rejected (403)
        $this->asToken($orgAToken)->postJson('/api/assignments', [
            'volunteer_id' => $s['volunteer']->volunteer_id,
            'assignment_type' => 'emergency_request',
            'emergency_request_id' => $sosB->id,
        ])->assertStatus(403);
    }
}
