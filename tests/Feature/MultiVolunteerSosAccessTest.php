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

class MultiVolunteerSosAccessTest extends TestCase
{
    use RefreshDatabase;

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders()->withToken($token);
    }

    private function seedMultiVolunteerScenario(): array
    {
        $orgA = Organization::create([
            'name' => 'Alpha Relief Hub',
            'type' => 'ngo',
            'registration_number' => 'MV-ORG-A',
            'email' => 'orga.mv@example.org',
            'phone' => '9000011001',
            'area' => 'Bengaluru East',
            'status' => 'active',
        ]);

        $orgB = Organization::create([
            'name' => 'Beta Coast Guard',
            'type' => 'ngo',
            'registration_number' => 'MV-ORG-B',
            'email' => 'orgb.mv@example.org',
            'phone' => '9000011002',
            'area' => 'Coastal Sector',
            'status' => 'active',
        ]);

        $campA1 = Shelter::create([
            'shelter_name' => 'Kadugodi Relief Camp',
            'camp_type' => 'relief_camp',
            'area' => 'Kadugodi',
            'latitude' => 12.9970,
            'longitude' => 77.7550,
            'capacity' => 150,
            'current_occupancy' => 45,
            'status' => 'OPEN',
            'organization_id' => $orgA->id,
        ]);

        $campA2 = Shelter::create([
            'shelter_name' => 'Hoodi Relief Camp',
            'camp_type' => 'relief_camp',
            'area' => 'Hoodi',
            'latitude' => 12.9910,
            'longitude' => 77.7100,
            'capacity' => 120,
            'current_occupancy' => 30,
            'status' => 'OPEN',
            'organization_id' => $orgA->id,
        ]);

        $campB = Shelter::create([
            'shelter_name' => 'Beta Harbour Camp',
            'camp_type' => 'relief_camp',
            'area' => 'Coastal Sector',
            'latitude' => 13.0827,
            'longitude' => 80.2707,
            'capacity' => 100,
            'current_occupancy' => 20,
            'status' => 'OPEN',
            'organization_id' => $orgB->id,
        ]);

        $orgUserB = User::create([
            'name' => 'Org B Admin',
            'email' => 'orgb.mv.user@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'organization',
            'organization_id' => $orgB->id,
            'is_active' => true,
        ]);

        $campAdminA1 = User::create([
            'name' => 'Camp Admin A1',
            'email' => 'campa1.mv@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'camp_admin',
            'organization_id' => $orgA->id,
            'shelter_id' => $campA1->shelter_id,
            'is_active' => true,
        ]);

        $campAdminA2 = User::create([
            'name' => 'Camp Admin A2',
            'email' => 'campa2.mv@example.org',
            'password' => Hash::make('Secret@123'),
            'role' => 'camp_admin',
            'organization_id' => $orgA->id,
            'shelter_id' => $campA2->shelter_id,
            'is_active' => true,
        ]);

        $makeVol = function (array $attrs): array {
            $user = User::create([
                'name' => $attrs['name'],
                'email' => $attrs['email'],
                'password' => Hash::make('VolPass#123'),
                'role' => 'volunteer',
                'organization_id' => $attrs['organization_id'],
                'shelter_id' => $attrs['shelter_id'],
                'is_active' => true,
            ]);
            $vol = Volunteer::create([
                'user_id' => $user->id,
                'volunteer_code' => $attrs['code'],
                'name' => $attrs['name'],
                'phone' => $attrs['phone'],
                'skills' => $attrs['skills'],
                'assigned_area' => 'Bengaluru East',
                'organization_id' => $attrs['organization_id'],
                'shelter_id' => $attrs['shelter_id'],
                'current_latitude' => $attrs['lat'],
                'current_longitude' => $attrs['lng'],
                'location_shared_at' => now()->subMinutes(5),
                'is_available' => true,
                'assignment_status' => 'available',
                'created_at' => now(),
            ]);
            $user->update(['volunteer_id' => $vol->volunteer_id]);

            return ['user' => $user->fresh(), 'volunteer' => $vol->fresh()];
        };

        $volPrimary = $makeVol([
            'name' => 'Dr. Kavya Medic',
            'email' => 'vol1.mv@example.org',
            'code' => 'VOL-MV-001',
            'phone' => '+919900010001',
            'skills' => 'Medical, Trauma Triage',
            'organization_id' => $orgA->id,
            'shelter_id' => $campA1->shelter_id,
            'lat' => 12.9960,
            'lng' => 77.7520,
        ]);

        $volSecondary = $makeVol([
            'name' => 'Vikram Water Ops',
            'email' => 'vol2.mv@example.org',
            'code' => 'VOL-MV-002',
            'phone' => '+919900010002',
            'skills' => 'Water, Logistics',
            'organization_id' => $orgA->id,
            'shelter_id' => $campA1->shelter_id,
            'lat' => 12.9715,
            'lng' => 77.7480,
        ]);

        $volUnassigned = $makeVol([
            'name' => 'Unassigned Bystander Vol',
            'email' => 'vol3.mv@example.org',
            'code' => 'VOL-MV-003',
            'phone' => '+919900010003',
            'skills' => 'Food',
            'organization_id' => $orgA->id,
            'shelter_id' => $campA1->shelter_id,
            'lat' => 12.9950,
            'lng' => 77.7530,
        ]);

        $volOtherOrg = $makeVol([
            'name' => 'Org B Responder',
            'email' => 'volb.mv@example.org',
            'code' => 'VOL-MV-999',
            'phone' => '+919900019999',
            'skills' => 'Medical, Water',
            'organization_id' => $orgB->id,
            'shelter_id' => $campB->shelter_id,
            'lat' => 13.0830,
            'lng' => 80.2710,
        ]);

        $sos = EmergencyRequest::create([
            'request_number' => 'DMS-SOS-2026-55001',
            'client_message_id' => 'mv-sos-001',
            'request_type' => 'SOS',
            'emergency_type' => 'Medical & Water',
            'description' => 'Multi-need distress in Whitefield',
            'required_resources' => ['medical', 'water'],
            'location_name' => 'Whitefield Corridor Junction',
            'latitude' => 12.9698,
            'longitude' => 77.7499,
            'shelter_id' => $campA1->shelter_id,
            'organization_id' => $orgA->id,
            'people_affected' => 6,
            'priority' => 'critical',
            'status' => 'pending',
            'source' => 'android_sos',
        ]);

        return compact(
            'orgA',
            'orgB',
            'campA1',
            'campA2',
            'campB',
            'orgUserB',
            'campAdminA1',
            'campAdminA2',
            'volPrimary',
            'volSecondary',
            'volUnassigned',
            'volOtherOrg',
            'sos'
        );
    }

    public function test_primary_and_secondary_assigned_volunteers_can_access_sos_while_unassigned_and_cross_tenant_actors_are_denied(): void
    {
        $s = $this->seedMultiVolunteerScenario();
        $campAdminA1Token = $s['campAdminA1']->createToken('ca1')->plainTextToken;
        $campAdminA2Token = $s['campAdminA2']->createToken('ca2')->plainTextToken;
        $orgBToken = $s['orgUserB']->createToken('ob')->plainTextToken;

        $vol1Token = $s['volPrimary']['user']->createToken('v1')->plainTextToken;
        $vol2Token = $s['volSecondary']['user']->createToken('v2')->plainTextToken;
        $volUnassignedToken = $s['volUnassigned']['user']->createToken('v3')->plainTextToken;
        $volOtherOrgToken = $s['volOtherOrg']['user']->createToken('vb')->plainTextToken;

        // Camp Admin A1 assigns primary (medical) and secondary (water) volunteers
        $this->asToken($campAdminA1Token)
            ->postJson("/api/camp-admin/sos-requests/{$s['sos']->id}/assign-volunteer", [
                'volunteer_id' => $s['volPrimary']['volunteer']->volunteer_id,
                'assistance_category' => 'medical',
                'notes' => 'Bring trauma kit',
            ])->assertStatus(201);

        $secondAssign = $this->asToken($campAdminA1Token)
            ->postJson("/api/camp-admin/sos-requests/{$s['sos']->id}/assign-volunteer", [
                'volunteer_id' => $s['volSecondary']['volunteer']->volunteer_id,
                'assistance_category' => 'water',
                'notes' => 'Deliver 20L water packs',
            ])->assertStatus(201);

        $secondAssignmentId = (int) $secondAssign->json('assignment.id');

        // assigned_volunteer_id still references only the primary volunteer
        $this->assertSame(
            $s['volPrimary']['volunteer']->volunteer_id,
            (int) $s['sos']->fresh()->assigned_volunteer_id
        );

        // 1. Primary assigned volunteer accesses list, single alert detail, and duty endpoints
        $this->asToken($vol1Token)
            ->getJson('/api/v1/emergency-alerts')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $s['sos']->id);

        $this->asToken($vol1Token)
            ->getJson("/api/v1/emergency-alerts/{$s['sos']->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.tracking_code', $s['sos']->request_number)
            ->assertJsonPath('data.location_name', 'Whitefield Corridor Junction')
            ->assertJsonCount(2, 'data.assigned_volunteers');

        // 2. Secondary co-assigned volunteer ALSO accesses list, alert detail, duty info, and status updates
        $this->asToken($vol2Token)
            ->getJson('/api/v1/emergency-alerts')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $s['sos']->id);

        $vol2Detail = $this->asToken($vol2Token)
            ->getJson("/api/v1/emergency-alerts/{$s['sos']->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.tracking_code', $s['sos']->request_number)
            ->assertJsonPath('data.required_resources.1', 'water')
            ->assertJsonCount(2, 'data.assigned_volunteers');
        $this->assertEqualsWithDelta(12.9698, (float) $vol2Detail->json('data.latitude'), 0.0001);
        $this->assertStringContainsString('12.9698', (string) $vol2Detail->json('data.navigation_url'));

        $this->asToken($vol2Token)
            ->getJson('/api/volunteer/assignments')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.assistance_category', 'water')
            ->assertJsonPath('data.0.emergency_request.tracking_code', $s['sos']->request_number);

        $this->asToken($vol2Token)
            ->patchJson("/api/v1/emergency-alerts/{$s['sos']->id}/status", [
                'status' => 'accepted',
                'note' => 'Secondary responder accepted water dispatch.',
            ])->assertStatus(200)->assertJsonPath('data.status', 'accepted');

        // 3. Public SOS tracking exposes multiple assigned volunteers without PII
        $trackRes = $this->flushHeaders()
            ->getJson("/api/v1/sos-requests/{$s['sos']->request_number}")
            ->assertStatus(200)
            ->assertJsonPath('data.responder_assigned', true)
            ->assertJsonPath('data.assigned_volunteer_code', 'VOL-MV-001')
            ->assertJsonCount(2, 'data.assigned_volunteers')
            ->assertJsonPath('data.assigned_volunteers.0.volunteer_code', 'VOL-MV-001')
            ->assertJsonPath('data.assigned_volunteers.0.assistance_category', 'medical')
            ->assertJsonPath('data.assigned_volunteers.1.volunteer_code', 'VOL-MV-002')
            ->assertJsonPath('data.assigned_volunteers.1.assistance_category', 'water');
        $this->assertSame(['VOL-MV-001', 'VOL-MV-002'], $trackRes->json('data.assigned_volunteer_codes'));
        $this->assertArrayNotHasKey('name', $trackRes->json('data.assigned_volunteers.0'));
        $this->assertArrayNotHasKey('phone', $trackRes->json('data.assigned_volunteers.0'));

        // 4. Unassigned same-camp volunteer receives 403 and sees no alerts in list
        $this->asToken($volUnassignedToken)
            ->getJson('/api/v1/emergency-alerts')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');

        $this->asToken($volUnassignedToken)
            ->getJson("/api/v1/emergency-alerts/{$s['sos']->id}")
            ->assertStatus(403);

        $this->asToken($volUnassignedToken)
            ->patchJson("/api/v1/emergency-alerts/{$s['sos']->id}/status", [
                'status' => 'in_progress',
            ])->assertStatus(403);

        // 5. Cross-organization and cross-camp access denied (403)
        $this->asToken($volOtherOrgToken)
            ->getJson("/api/v1/emergency-alerts/{$s['sos']->id}")
            ->assertStatus(403);

        $this->asToken($orgBToken)
            ->getJson('/api/v1/emergency-alerts')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
        $this->asToken($orgBToken)
            ->getJson("/api/v1/emergency-alerts/{$s['sos']->id}")
            ->assertStatus(403);
        $this->asToken($orgBToken)
            ->patchJson("/api/v1/emergency-alerts/{$s['sos']->id}/status", ['status' => 'in_progress'])
            ->assertStatus(403);

        $this->asToken($campAdminA2Token)
            ->getJson('/api/v1/emergency-alerts')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
        $this->asToken($campAdminA2Token)
            ->getJson("/api/v1/emergency-alerts/{$s['sos']->id}")
            ->assertStatus(403);
        $this->asToken($campAdminA2Token)
            ->patchJson("/api/v1/emergency-alerts/{$s['sos']->id}/status", ['status' => 'in_progress'])
            ->assertStatus(403);

        // 6. Once secondary volunteer rejects their assignment, they immediately lose access (403)
        $this->asToken($vol2Token)
            ->patchJson("/api/assignments/{$secondAssignmentId}/reject", [
                'rejection_reason' => 'Vehicle flat tire',
            ])->assertStatus(200);

        $this->asToken($vol2Token)
            ->getJson("/api/v1/emergency-alerts/{$s['sos']->id}")
            ->assertStatus(403);
        $this->asToken($vol2Token)
            ->patchJson("/api/v1/emergency-alerts/{$s['sos']->id}/status", ['status' => 'in_progress'])
            ->assertStatus(403);
    }
}
