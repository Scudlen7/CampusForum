<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\RegistrationCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_signup_requires_a_code_for_the_same_email_and_consumes_it(): void
    {
        $payload = $this->signup();
        $this->postJson('/register', $payload)->assertUnprocessable()->assertJsonValidationErrors('verification_code');
        $this->assertDatabaseCount('users', 0);

        $code = $this->sendCode($payload['email']);
        $this->postJson('/register', [
            ...$payload, 'email' => 'other@example.net', 'verification_code' => $code,
        ])->assertUnprocessable()->assertJsonValidationErrors('verification_code');

        $this->post('/register', [...$payload, 'verification_code' => $code])->assertRedirect('/');
        $user = User::where('email', $payload['email'])->sole();
        $this->assertNotNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user);
        $this->assertNull(session('registration_code'));
    }

    public function test_codes_expire_and_are_locked_after_five_incorrect_attempts(): void
    {
        $payload = $this->signup();
        $code = $this->sendCode($payload['email']);
        $this->travel(10)->minutes();
        $this->postJson('/register', [...$payload, 'verification_code' => $code])->assertUnprocessable();
        $this->travel(1)->hour();
        $code = $this->sendCode($payload['email']);
        $wrong = $code === '999999' ? '000000' : '999999';

        // Exercise the challenge limit independently of the per-IP registration limit.
        foreach (range(1, 5) as $attempt) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.$attempt])
                ->postJson('/register', [...$payload, 'verification_code' => $wrong])->assertUnprocessable();
        }
        $this->postJson('/register', [...$payload, 'verification_code' => $code])->assertUnprocessable();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_sending_codes_has_a_cooldown_per_email(): void
    {
        $email = $this->signup()['email'];
        $this->sendCode($email);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.20'])
            ->postJson('/register/email-code', ['email' => strtoupper($email)])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');
        Notification::assertSentOnDemandTimes(RegistrationCode::class, 1);
    }

    public function test_failed_mail_transport_does_not_issue_a_signup_code(): void
    {
        $email = $this->signup()['email'];
        Notification::shouldReceive('send')->once()
            ->withArgs(fn (AnonymousNotifiable $recipient, RegistrationCode $notification) => $recipient->routes['mail'] === $email)
            ->andThrow(new TransportException('SMTP failure detail'));

        $this->postJson('/register/email-code', ['email' => $email])
            ->assertServiceUnavailable()
            ->assertJsonPath('message', '验证码邮件发送失败，请稍后重试。')
            ->assertDontSee('SMTP failure detail');
        $this->assertNull(session('registration_code'));
    }

    public function test_password_change_requires_the_current_password_and_keeps_only_the_current_session(): void
    {
        $user = User::factory()->create(['password' => 'Original-Password-123']);
        $oldHash = Auth::guard()->hashPasswordForCookie($user->password);
        $token = Password::createToken($user);
        $path = '/user/settings/password';
        $payload = [
            'current_password' => 'Original-Password-123',
            'password' => 'New-Password-456',
            'password_confirmation' => 'New-Password-456',
        ];

        $this->postJson($path, $payload)->assertUnauthorized();
        $this->actingAs($user)->postJson($path, [...$payload, 'current_password' => 'wrong'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->assertTrue(Hash::check($payload['current_password'], $user->fresh()->password));
        $this->postJson($path, [...$payload, 'password_confirmation' => 'mismatch'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson($path, $payload)->assertOk();
        $this->get('/user/settings')->assertOk();
        $this->assertTrue(Hash::check($payload['password'], $user->fresh()->password));
        $this->assertNotEquals($oldHash, session('password_hash_web'));
        $this->assertFalse(Password::tokenExists($user->fresh(), $token));

        $this->withSession(['password_hash_web' => $oldHash])->getJson('/user/settings')->assertUnauthorized();
        $this->postJson('/login', ['login' => $user->username, 'password' => $payload['current_password']])
            ->assertUnprocessable();
        $this->post('/login', ['login' => $user->username, 'password' => $payload['password']])->assertRedirect('/');
    }

    private function sendCode(string $email): string
    {
        Notification::fake();
        $this->postJson('/register/email-code', ['email' => $email])->assertOk();
        $code = '';
        Notification::assertSentOnDemand(RegistrationCode::class, function (RegistrationCode $notification, array $channels, AnonymousNotifiable $recipient) use ($email, &$code) {
            $code = $notification->code;

            return $channels === ['mail'] && $recipient->routes['mail'] === $email;
        });
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $code);

        return $code;
    }

    private function signup(): array
    {
        return [
            'username' => 'signup_student',
            'email' => 'signup@example.net',
            'password' => 'New-Student-Password-123',
            'password_confirmation' => 'New-Student-Password-123',
        ];
    }
}
