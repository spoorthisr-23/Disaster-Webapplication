<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\VolunteerResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class VolunteerAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_volunteer_can_register_and_login_using_email_volunteer_code_or_id(): void
    {
        $registerResponse = $this->postJson('/api/volunteer/register', [
            'name' => 'Rohan Kumar',
            'email' => 'rohan@example.org',
            'password' => 'SecurePass#2026',
            'password_confirmation' => 'SecurePass#2026',
            'phone' => '9988776655',
            'skills' => 'Search & Rescue, First Aid',
            'experience_years' => 4,
            'assigned_area' => 'North Zone',
        ]);

        $registerResponse->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'token',
                    'token_type',
                    'volunteer' => [
                        'user_id', 'volunteer_id', 'volunteer_code', 'name', 'email', 'role',
                    ],
                ],
                'errors',
            ]);

        $volunteerId = $registerResponse->json('data.volunteer.volunteer_id');
        $volunteerCode = $registerResponse->json('data.volunteer.volunteer_code');
        $this->assertStringStartsWith('VOL-', $volunteerCode);

        // Login via email
        $this->postJson('/api/volunteer/login', [
            'identifier' => 'rohan@example.org',
            'password' => 'SecurePass#2026',
        ])->assertStatus(200)->assertJsonPath('success', true);

        // Login via volunteer_code (case-insensitive)
        $this->postJson('/api/volunteer/login', [
            'identifier' => strtolower($volunteerCode),
            'password' => 'SecurePass#2026',
        ])->assertStatus(200)->assertJsonPath('data.volunteer.volunteer_code', $volunteerCode);

        // Login via numeric volunteer_id
        $this->postJson('/api/volunteer/login', [
            'identifier' => (string) $volunteerId,
            'password' => 'SecurePass#2026',
        ])->assertStatus(200)->assertJsonPath('data.volunteer.volunteer_id', $volunteerId);

        // Reject invalid password
        $this->postJson('/api/volunteer/login', [
            'identifier' => $volunteerCode,
            'password' => 'WrongPassword',
        ])->assertStatus(401)->assertJsonPath('success', false);
    }

    public function test_volunteer_profile_availability_location_and_logout_flow(): void
    {
        $registerResponse = $this->postJson('/api/volunteer/register', [
            'name' => 'Meera Nair',
            'email' => 'meera@example.org',
            'password' => 'SecurePass#2026',
            'password_confirmation' => 'SecurePass#2026',
            'phone' => '9123456789',
        ])->assertStatus(201);

        $token = $registerResponse->json('data.token');

        $this->withToken($token)
            ->getJson('/api/volunteer/profile')
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Meera Nair');

        $this->withToken($token)
            ->putJson('/api/volunteer/profile', [
                'skills' => 'Medical Triage, Trauma Care',
                'experience_years' => 6,
                'assigned_area' => 'Central Camp',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.skills', 'Medical Triage, Trauma Care')
            ->assertJsonPath('data.experience_years', 6);

        $this->withToken($token)
            ->patchJson('/api/volunteer/availability', [
                'is_available' => false,
                'assignment_status' => 'offline',
                'current_activity' => 'Off shift',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.is_available', false)
            ->assertJsonPath('data.assignment_status', 'offline');

        $this->withToken($token)
            ->patchJson('/api/volunteer/location', [
                'latitude' => 12.9716,
                'longitude' => 77.5946,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.current_latitude', 12.9716);

        $this->withToken($token)
            ->patchJson('/api/volunteer/location', ['clear' => true])
            ->assertStatus(200)
            ->assertJsonPath('data.current_latitude', null);

        $this->withToken($token)
            ->postJson('/api/volunteer/logout')
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        // Token should be revoked after logout
        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->getJson('/api/volunteer/profile')
            ->assertStatus(401)
            ->assertJsonPath('success', false);
    }

    public function test_volunteer_forgot_and_reset_password_link_flow(): void
    {
        Notification::fake();

        $reg = $this->postJson('/api/volunteer/register', [
            'name' => 'Vikram Das',
            'email' => 'vikram@example.org',
            'password' => 'OldPass#1234',
            'password_confirmation' => 'OldPass#1234',
            'phone' => '9000011111',
        ])->assertStatus(201);

        $volunteerCode = $reg->json('data.volunteer.volunteer_code');

        $forgot = $this->postJson('/api/volunteer/forgot-password', [
            'identifier' => $volunteerCode,
        ])->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.expires_in_minutes', 60);

        $this->assertNull($forgot->json('data.debug_otp'));

        $user = User::where('email', 'vikram@example.org')->firstOrFail();
        $capturedToken = null;
        Notification::assertSentTo($user, VolunteerResetPasswordNotification::class, function ($notification) use (&$capturedToken) {
            $capturedToken = $notification->token;
            return is_string($capturedToken) && strlen($capturedToken) >= 20;
        });

        $this->postJson('/api/volunteer/reset-password', [
            'email' => 'vikram@example.org',
            'token' => str_repeat('x', 32),
            'password' => 'NewPass#5678',
            'password_confirmation' => 'NewPass#5678',
        ])->assertStatus(422)->assertJsonPath('success', false);

        $this->postJson('/api/volunteer/reset-password', [
            'email' => 'vikram@example.org',
            'token' => $capturedToken,
            'password' => 'NewPass#5678',
            'password_confirmation' => 'NewPass#5678',
        ])->assertStatus(200)->assertJsonPath('success', true);

        $this->postJson('/api/volunteer/login', [
            'identifier' => 'vikram@example.org',
            'password' => 'NewPass#5678',
        ])->assertStatus(200)->assertJsonPath('success', true);

        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'vikram@example.org']);
    }

    public function test_non_volunteer_role_is_blocked_and_oversized_payload_returns_413(): void
    {
        User::create([
            'name' => 'Org Admin',
            'email' => 'orgadmin@example.org',
            'password' => Hash::make('AdminPass#123'),
            'role' => 'organization',
        ]);

        $this->postJson('/api/volunteer/login', [
            'identifier' => 'orgadmin@example.org',
            'password' => 'AdminPass#123',
        ])->assertStatus(403)->assertJsonPath('success', false);

        $oversized = json_encode(['identifier' => str_repeat('a', 70 * 1024), 'password' => 'test']);
        $this->call('POST', '/api/volunteer/login', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], $oversized)
            ->assertStatus(413)
            ->assertJsonPath('success', false);
    }
}
