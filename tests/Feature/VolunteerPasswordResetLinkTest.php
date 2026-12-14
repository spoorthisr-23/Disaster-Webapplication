<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Volunteer;
use App\Notifications\VolunteerResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class VolunteerPasswordResetLinkTest extends TestCase
{
    use RefreshDatabase;

    private function registerVolunteer(string $email = 'sakshi.reset@example.org'): array
    {
        $response = $this->postJson('/api/volunteer/register', [
            'name' => 'Sakshi Reset Test',
            'email' => $email,
            'password' => 'InitialPass#123',
            'password_confirmation' => 'InitialPass#123',
            'phone' => '9480601195',
            'skills' => 'First aid',
        ])->assertStatus(201);

        $user = User::where('email', $email)->firstOrFail();

        return [
            'user' => $user,
            'volunteer' => $user->resolveVolunteer(),
            'token' => (string) $response->json('data.token'),
        ];
    }

    public function test_forgot_password_accepts_email_volunteer_code_and_numeric_id_and_hashes_token(): void
    {
        Notification::fake();

        $fx = $this->registerVolunteer();
        /** @var User $user */
        $user = $fx['user'];
        /** @var Volunteer $vol */
        $vol = $fx['volunteer'];

        $res = $this->postJson('/api/volunteer/forgot-password', [
            'identifier' => $vol->volunteer_code,
        ])->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.expires_in_minutes', 60);

        $this->assertArrayNotHasKey('debug_otp', $res->json('data') ?? []);

        $capturedToken = null;
        Notification::assertSentTo($user, VolunteerResetPasswordNotification::class, function ($notification) use ($user, &$capturedToken) {
            $capturedToken = $notification->token;
            $mail = $notification->toMail($user);

            return str_contains($mail->actionUrl, '/volunteer/reset-password')
                && str_contains($mail->actionUrl, 'token=' . $capturedToken)
                && str_contains($mail->actionUrl, urlencode($user->email));
        });

        $record = DB::table('password_reset_tokens')->where('email', $user->email)->first();
        $this->assertNotNull($record);
        $this->assertNotSame($capturedToken, $record->token);
        $this->assertTrue(Hash::check($capturedToken, $record->token));

        // Web reset form loads with token & email populated
        $this->get('/volunteer/reset-password?token=' . urlencode($capturedToken) . '&email=' . urlencode($user->email))
            ->assertStatus(200)
            ->assertSee($capturedToken, false)
            ->assertSee($user->email, false);

        // Numeric volunteer_id also works cleanly after clearing Laravel broker throttle window
        DB::table('password_reset_tokens')->where('email', $user->email)->delete();
        Notification::fake();

        $this->postJson('/api/volunteer/forgot-password', [
            'identifier' => (string) $vol->volunteer_id,
        ])->assertStatus(200)->assertJsonPath('success', true);

        Notification::assertSentTo($user, VolunteerResetPasswordNotification::class);
    }

    public function test_unknown_accounts_and_non_volunteers_return_identical_generic_response_without_mail(): void
    {
        Notification::fake();

        User::create([
            'name' => 'HQ Admin',
            'email' => 'admin.reset@example.org',
            'password' => Hash::make('AdminPass#123'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $unknown = $this->postJson('/api/volunteer/forgot-password', [
            'identifier' => 'nobody@example.org',
            'email' => 'nobody@example.org',
        ])->assertStatus(200)->assertJsonPath('success', true);

        $nonVolunteer = $this->postJson('/api/volunteer/forgot-password', [
            'identifier' => 'admin.reset@example.org',
            'email' => 'admin.reset@example.org',
        ])->assertStatus(200)->assertJsonPath('success', true);

        $this->assertSame($unknown->json('message'), $nonVolunteer->json('message'));
        Notification::assertNothingSent();
    }

    public function test_reset_password_validates_password_expiry_single_use_and_revokes_sanctum_tokens(): void
    {
        Notification::fake();

        $fx = $this->registerVolunteer();
        /** @var User $user */
        $user = $fx['user'];
        $oldBearer = $fx['token'];

        $this->postJson('/api/volunteer/forgot-password', [
            'identifier' => $user->email,
            'email' => $user->email,
        ])->assertStatus(200);

        $capturedToken = null;
        Notification::assertSentTo($user, VolunteerResetPasswordNotification::class, function ($n) use (&$capturedToken) {
            $capturedToken = $n->token;
            return true;
        });

        // Weak password (missing letters or numbers) fails validation
        $this->postJson('/api/volunteer/reset-password', [
            'token' => $capturedToken,
            'email' => $user->email,
            'password' => '12345678',
            'password_confirmation' => '12345678',
        ])->assertStatus(422)->assertJsonPath('success', false);

        // Expired token fails even with strong password
        DB::table('password_reset_tokens')
            ->where('email', $user->email)
            ->update(['created_at' => now()->subMinutes(65)]);

        $this->postJson('/api/volunteer/reset-password', [
            'token' => $capturedToken,
            'email' => $user->email,
            'password' => 'FreshPass#999',
            'password_confirmation' => 'FreshPass#999',
        ])->assertStatus(422)->assertJsonPath('success', false);

        // Restore valid timestamp and reset successfully
        DB::table('password_reset_tokens')
            ->where('email', $user->email)
            ->update(['created_at' => now()]);

        $this->postJson('/api/volunteer/reset-password', [
            'token' => $capturedToken,
            'email' => $user->email,
            'password' => 'FreshPass#999',
            'password_confirmation' => 'FreshPass#999',
        ])->assertStatus(200)->assertJsonPath('success', true);

        // Token deleted (cannot reuse)
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        $this->postJson('/api/volunteer/reset-password', [
            'token' => $capturedToken,
            'email' => $user->email,
            'password' => 'AnotherPass#111',
            'password_confirmation' => 'AnotherPass#111',
        ])->assertStatus(422)->assertJsonPath('success', false);

        // Existing Sanctum bearer tokens revoked
        $this->app['auth']->forgetGuards();
        $this->withToken($oldBearer)
            ->getJson('/api/volunteer/profile')
            ->assertStatus(401);

        // Old password rejected, new password succeeds
        $this->postJson('/api/volunteer/login', [
            'identifier' => $user->email,
            'password' => 'InitialPass#123',
        ])->assertStatus(401);

        $this->postJson('/api/volunteer/login', [
            'identifier' => $user->email,
            'password' => 'FreshPass#999',
        ])->assertStatus(200)->assertJsonPath('success', true);
    }

    public function test_password_reset_endpoints_are_rate_limited(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/volunteer/forgot-password', [
                'identifier' => 'ratelimit.vol@example.org',
            ])->assertStatus(200);
        }

        $this->postJson('/api/volunteer/forgot-password', [
            'identifier' => 'ratelimit.vol@example.org',
        ])->assertStatus(429);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/volunteer/reset-password', [
                'email' => 'ratelimit.reset@example.org',
                'token' => str_repeat('z', 32),
                'password' => 'FreshPass#999',
                'password_confirmation' => 'FreshPass#999',
            ])->assertStatus(422);
        }

        $this->postJson('/api/volunteer/reset-password', [
            'email' => 'ratelimit.reset@example.org',
            'token' => str_repeat('z', 32),
            'password' => 'FreshPass#999',
            'password_confirmation' => 'FreshPass#999',
        ])->assertStatus(429);
    }

    public function test_wasmer_mail_transport_dispatches_password_reset_email_over_sendmail_api(): void
    {
        config([
            'mail.default' => 'wasmer',
            'mail.mailers.wasmer.endpoint' => 'https://registry.wasmer.io/api/v1/mail',
            'mail.mailers.wasmer.token' => 'wap_test_sendmail_token',
            'mail.mailers.wasmer.sender' => 'da_test@spoorhisr-tech.mail.wasmer.app',
            'mail.from.address' => 'da_test@spoorhisr-tech.mail.wasmer.app',
            'mail.from.name' => 'Disaster Relief Command',
        ]);
        Mail::purge('wasmer');

        Http::fake([
            'https://registry.wasmer.io/api/v1/mail*' => Http::response(['ok' => true], 200),
        ]);

        $this->registerVolunteer('wasmer.mail@example.org');

        $this->postJson('/api/volunteer/forgot-password', [
            'identifier' => 'wasmer.mail@example.org',
            'email' => 'wasmer.mail@example.org',
        ])->assertStatus(200)->assertJsonPath('success', true);

        Http::assertSent(function (HttpClientRequest $request) {
            $body = $request->body();

            return str_starts_with($request->url(), 'https://registry.wasmer.io/api/v1/mail')
                && str_contains($request->url(), 'sender=' . rawurlencode('da_test@spoorhisr-tech.mail.wasmer.app'))
                && str_contains($request->url(), 'recipients=' . rawurlencode('wasmer.mail@example.org'))
                && $request->hasHeader('Authorization', 'Bearer wap_test_sendmail_token')
                && str_contains(implode(' ', $request->header('Content-Type')), 'message/rfc822')
                && str_contains($body, "From: da_test@spoorhisr-tech.mail.wasmer.app\r\n")
                && str_contains($body, '/volunteer/reset-password');
        });
    }

    public function test_legacy_volunteer_without_volunteer_user_id_still_receives_reset_via_numeric_id(): void
    {
        Notification::fake();

        $volunteer = Volunteer::create([
            'user_id' => null,
            'name' => 'Legacy Responder',
            'phone' => '9876543210',
            'skills' => 'First Aid',
            'assigned_area' => 'Bengaluru',
            'is_available' => true,
            'assignment_status' => 'available',
            'created_at' => now(),
        ]);

        $user = User::create([
            'name' => 'Legacy Responder',
            'email' => 'legacy.vol@example.org',
            'password' => Hash::make('LegacyPass#123'),
            'role' => 'volunteer',
            'volunteer_id' => $volunteer->volunteer_id,
            'is_active' => true,
        ]);

        $this->postJson('/api/volunteer/forgot-password', [
            'identifier' => (string) $volunteer->volunteer_id,
        ])->assertStatus(200)->assertJsonPath('success', true);

        Notification::assertSentTo($user, VolunteerResetPasswordNotification::class);
    }
}
