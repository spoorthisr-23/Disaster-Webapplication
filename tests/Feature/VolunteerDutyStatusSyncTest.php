<?php

namespace Tests\Feature;

use App\Models\EmergencyRequest;
use App\Models\Organization;
use App\Models\Shelter;
use App\Models\User;
use App\Models\Volunteer;
use App\Models\VolunteerAssignment;
use App\Notifications\VolunteerDutyAssignedNotification;
use App\Services\VolunteerDispatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class VolunteerDutyStatusSyncTest extends TestCase
{
    use RefreshDatabase;

    private function seedVolunteerTeamScenario(): array
    {
        $org = Organization::create([
            'name' => 'Red Cross Karnataka',
            'type' => 'ngo',
            'registration_number' => 'ORG-SYNC-01',
            'email' => 'sync@redcross.test',
            'phone' => '+91-9000000101',
            'area' => 'Bengaluru',
            'status' => 'active',
        ]);

        $camp = Shelter::create([
            'shelter_name' => 'North District Community Hall',
            'area' => 'Bengaluru East',
            'latitude' => 12.9970,
            'longitude' => 77.7550,
            'capacity' => 200,
            'current_occupancy' => 40,
            'status' => 'OPEN',
            'organization_id' => $org->id,
        ]);

        $campAdmin = User::create([
            'name' => 'Camp Admin One',
            'email' => 'camp1@redcross.test',
            'password' => Hash::make('Secret@123'),
            'role' => 'camp_admin',
            'organization_id' => $org->id,
            'shelter_id' => $camp->shelter_id,
            'is_active' => true,
        ]);

        $vol1User = User::create([
            'name' => 'Volunteer One',
            'email' => 'vol1@redcross.test',
            'password' => Hash::make('Secret@123'),
            'role' => 'volunteer',
            'organization_id' => $org->id,
            'shelter_id' => $camp->shelter_id,
            'is_active' => true,
        ]);
        $vol1 = Volunteer::create([
            'user_id' => $vol1User->id,
            'volunteer_code' => 'VOL-SYNC-1',
            'name' => 'Volunteer One',
            'phone' => '9800000001',
            'skills' => 'medical',
            'assigned_area' => 'Bengaluru',
            'is_available' => true,
            'assignment_status' => 'available',
            'organization_id' => $org->id,
            'shelter_id' => $camp->shelter_id,
        ]);
        $vol1User->update(['volunteer_id' => $vol1->volunteer_id]);

        $vol2User = User::create([
            'name' => 'Volunteer Two',
            'email' => 'vol2@redcross.test',
            'password' => Hash::make('Secret@123'),
            'role' => 'volunteer',
            'organization_id' => $org->id,
            'shelter_id' => $camp->shelter_id,
            'is_active' => true,
        ]);
        $vol2 = Volunteer::create([
            'user_id' => $vol2User->id,
            'volunteer_code' => 'VOL-SYNC-2',
            'name' => 'Volunteer Two',
            'phone' => '9800000002',
            'skills' => 'water, rescue',
            'assigned_area' => 'Bengaluru',
            'is_available' => true,
            'assignment_status' => 'available',
            'organization_id' => $org->id,
            'shelter_id' => $camp->shelter_id,
        ]);
        $vol2User->update(['volunteer_id' => $vol2->volunteer_id]);

        $sos = EmergencyRequest::create([
            'request_number' => 'DMS-SOS-SYNC-001',
            'client_message_id' => 'sync-sos-001',
            'request_type' => 'SOS',
            'emergency_type' => 'Medical & Water Emergency',
            'priority' => 'critical',
            'description' => 'Need triage and clean water',
            'location_name' => 'Whitefield Main Rd',
            'latitude' => 12.9698,
            'longitude' => 77.7499,
            'people_affected' => 3,
            'required_resources' => ['medical', 'water'],
            'status' => 'pending',
            'organization_id' => $org->id,
            'shelter_id' => $camp->shelter_id,
        ]);

        return compact('org', 'camp', 'campAdmin', 'vol1User', 'vol1', 'vol2User', 'vol2', 'sos');
    }

    public function test_notifications_return_live_assignment_status_and_start_duty_is_idempotent(): void
    {
        $ctx = $this->seedVolunteerTeamScenario();
        $dispatch = app(VolunteerDispatchService::class);

        $assignment = $dispatch->assignVolunteerToEmergency(
            $ctx['vol1'],
            $ctx['sos'],
            $ctx['campAdmin'],
            'Dispatching medical volunteer',
            $ctx['camp'],
            'medical'
        );

        $volToken = $ctx['vol1User']->createToken('android')->plainTextToken;

        // 1. Initially assigned
        $resAssigned = $this->withToken($volToken)->getJson('/api/volunteer/notifications')
            ->assertOk()
            ->assertJsonPath('data.notifications.0.assignment_id', $assignment->id)
            ->assertJsonPath('data.notifications.0.status', 'assigned')
            ->assertJsonPath('data.notifications.0.assignment_status', 'assigned')
            ->assertJsonPath('data.notifications.0.tracking_code', 'DMS-SOS-SYNC-001')
            ->assertJsonPath('data.notifications.0.sos_status', 'assigned');

        $notifId = $resAssigned->json('data.notifications.0.id');

        // 2. Volunteer starts duty -> notification dynamically shows in_progress (even though notifications.data snapshot had 'assigned')
        $this->withToken($volToken)->postJson("/api/volunteer/assignments/{$assignment->id}/start-duty", [
            'note' => 'On the way to victim',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress');

        $this->withToken($volToken)->getJson('/api/volunteer/notifications')
            ->assertOk()
            ->assertJsonPath('data.notifications.0.status', 'in_progress')
            ->assertJsonPath('data.notifications.0.assignment_status', 'in_progress')
            ->assertJsonPath('data.notifications.0.sos_status', 'in_progress')
            ->assertJsonPath('data.notifications.0.responded_at', fn ($v) => ! empty($v));

        // Single notification mark-read also returns live status
        $this->withToken($volToken)->postJson("/api/volunteer/notifications/{$notifId}/read")
            ->assertOk()
            ->assertJsonPath('data.notification.status', 'in_progress')
            ->assertJsonPath('data.notification.is_unread', false);

        // 3. Repeated Start Duty request while already in_progress succeeds idempotently (200 OK instead of 422)
        $this->withToken($volToken)->postJson("/api/volunteer/assignments/{$assignment->id}/start-duty")
            ->assertOk()
            ->assertJsonPath('message', 'Emergency duty already in progress.')
            ->assertJsonPath('data.status', 'in_progress');

        // 4. Complete duty -> notification reflects 'completed'; Start Duty on completed returns 422
        $this->withToken($volToken)->patchJson("/api/assignments/{$assignment->id}/status", [
            'status' => 'completed',
            'note' => 'Medical triage finished',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');

        $this->withToken($volToken)->getJson('/api/volunteer/notifications')
            ->assertOk()
            ->assertJsonPath('data.notifications.0.status', 'completed')
            ->assertJsonPath('data.notifications.0.assignment_status', 'completed')
            ->assertJsonPath('data.notifications.0.completed_at', fn ($v) => ! empty($v));

        $this->withToken($volToken)->postJson("/api/volunteer/assignments/{$assignment->id}/start-duty")
            ->assertStatus(422)
            ->assertJsonPath('message', "Cannot start duty for assignment in 'completed' state.");
    }

    public function test_notifications_batch_fetch_assignments_without_n_plus_one_and_preserves_multi_volunteer_isolation(): void
    {
        $ctx = $this->seedVolunteerTeamScenario();
        $dispatch = app(VolunteerDispatchService::class);

        // Assign two co-volunteers on the multi-need SOS
        $a1 = $dispatch->assignVolunteerToEmergency($ctx['vol1'], $ctx['sos'], $ctx['campAdmin'], 'Medical', $ctx['camp'], 'medical');
        $a2 = $dispatch->assignVolunteerToEmergency($ctx['vol2'], $ctx['sos'], $ctx['campAdmin'], 'Water', $ctx['camp'], 'water');

        // Create 3 more SOS alerts + notifications for Volunteer 1 (after completing previous ones) so Volunteer 1 has 4 notifications
        $a1->update(['status' => 'completed', 'completed_at' => now()]);
        Volunteer::where('volunteer_id', $ctx['vol1']->volunteer_id)->update(['is_available' => true, 'assignment_status' => 'available']);

        $extraIds = [];
        foreach (range(2, 4) as $idx) {
            $sosExtra = EmergencyRequest::create([
                'request_number' => "DMS-SOS-SYNC-00{$idx}",
                'client_message_id' => "sync-sos-00{$idx}",
                'request_type' => 'SOS',
                'emergency_type' => 'Medical',
                'priority' => 'high',
                'location_name' => "Sector {$idx}",
                'latitude' => 12.97 + ($idx * 0.005),
                'longitude' => 77.75,
                'people_affected' => 1,
                'status' => 'pending',
                'organization_id' => $ctx['org']->id,
                'shelter_id' => $ctx['camp']->shelter_id,
            ]);
            $ax = $dispatch->assignVolunteerToEmergency($ctx['vol1']->fresh(), $sosExtra, $ctx['campAdmin'], "Note {$idx}", $ctx['camp']);
            $extraIds[] = $ax->id;
            if ($idx < 4) {
                $ax->update(['status' => 'completed', 'completed_at' => now()]);
                Volunteer::where('volunteer_id', $ctx['vol1']->volunteer_id)->update(['is_available' => true, 'assignment_status' => 'available']);
            } else {
                $ax->update(['status' => 'in_progress', 'responded_at' => now()]);
            }
        }

        // Verify Volunteer 1 batch query does NOT execute N+1 queries against volunteer_assignments
        $vol1Token = $ctx['vol1User']->createToken('v1')->plainTextToken;
        DB::flushQueryLog();
        DB::enableQueryLog();

        $res1 = $this->withToken($vol1Token)->getJson('/api/volunteer/notifications')->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $assignmentSelects = collect($queries)->filter(
            fn (array $q) => str_contains($q['query'], 'from "volunteer_assignments"') || str_contains($q['query'], 'from `volunteer_assignments`')
        );
        $this->assertCount(1, $assignmentSelects, 'Expected exactly 1 batched query on volunteer_assignments');
        $this->assertCount(4, $res1->json('data.notifications'));

        // Verify Volunteer 2's notification remains 'assigned' while Volunteer 1's first notification is 'completed'
        $vol2Token = $ctx['vol2User']->createToken('v2')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($vol2Token)->getJson('/api/volunteer/notifications')
            ->assertOk()
            ->assertJsonPath('data.notifications.0.assignment_id', $a2->id)
            ->assertJsonPath('data.notifications.0.status', 'assigned');

        // Verify deleted assignment falls back cleanly without throwing errors
        VolunteerAssignment::where('id', $extraIds[0])->delete();
        $this->app['auth']->forgetGuards();
        $this->withToken($vol1Token)->getJson('/api/volunteer/notifications')
            ->assertOk()
            ->assertJsonCount(4, 'data.notifications');
    }

    public function test_cancelled_assignment_cannot_be_restarted_and_shows_cancelled_in_notifications(): void
    {
        $ctx = $this->seedVolunteerTeamScenario();
        $dispatch = app(VolunteerDispatchService::class);
        $assignment = $dispatch->assignVolunteerToEmergency($ctx['vol1'], $ctx['sos'], $ctx['campAdmin'], null, $ctx['camp']);

        $volToken = $ctx['vol1User']->createToken('v1')->plainTextToken;

        $this->withToken($volToken)->patchJson("/api/assignments/{$assignment->id}/status", [
            'status' => 'cancelled',
            'note' => 'Unable to reach site',
        ])->assertOk();

        $this->withToken($volToken)->getJson('/api/volunteer/notifications')
            ->assertOk()
            ->assertJsonPath('data.notifications.0.status', 'cancelled');

        $this->withToken($volToken)->postJson("/api/volunteer/assignments/{$assignment->id}/start-duty")
            ->assertStatus(422)
            ->assertJsonPath('message', "Cannot start duty for assignment in 'cancelled' state.");
    }
}
