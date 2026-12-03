<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleLoginTest extends TestCase
{
    private const CLIENT_ID = 'test-client.apps.googleusercontent.com';

    private Company $company;
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.client_id' => self::CLIENT_ID]);
        $this->company = $this->createCompany();
        $this->owner = $this->ownerOf($this->company);
    }

    /** Lo que respondería Google al verificar el token. */
    private function googleSays(array $claims = []): void
    {
        Http::fake(['oauth2.googleapis.com/*' => Http::response([
            'aud' => self::CLIENT_ID,
            'iss' => 'https://accounts.google.com',
            'email' => $this->owner->email,
            'email_verified' => 'true',
            'exp' => (string) now()->addHour()->timestamp,
            ...$claims,
        ])]);
    }

    private function loginWithGoogle()
    {
        return $this->fromPanel()->postJson('/api/auth/login/google', ['credential' => 'header.payload.signature']);
    }

    public function test_existing_user_signs_in_with_google(): void
    {
        $this->googleSays();

        $this->loginWithGoogle()->assertOk()->assertJsonPath('user.email', $this->owner->email);
        $this->assertAuthenticatedAs($this->owner, 'web');
        $this->assertNotNull($this->owner->refresh()->last_login_at);
    }

    public function test_token_for_another_app_or_unverified_email_is_rejected(): void
    {
        $this->googleSays(['aud' => 'otra-app.apps.googleusercontent.com']);
        $this->loginWithGoogle()->assertUnprocessable()->assertJsonValidationErrors('credential');

        $this->googleSays(['email_verified' => 'false']);
        $this->loginWithGoogle()->assertUnprocessable();

        $this->assertGuest('web');
    }

    public function test_unknown_email_does_not_create_an_account(): void
    {
        $this->googleSays(['email' => 'nadie@gmail.com']);

        $this->loginWithGoogle()->assertUnprocessable()->assertJsonValidationErrors('credential');
        $this->assertFalse(User::query()->where('email', 'nadie@gmail.com')->exists());
    }

    public function test_same_access_rules_as_password_login(): void
    {
        $this->owner->forceFill(['blocked_at' => now()])->save();
        $this->googleSays();

        $this->loginWithGoogle()->assertForbidden()->assertJsonPath('code', 'user_blocked');
        $this->assertGuest('web');
    }

    public function test_button_is_off_without_client_id(): void
    {
        config(['services.google.client_id' => null]);

        $this->getJson('/api/config')->assertJsonPath('google_client_id', null);
        $this->loginWithGoogle()->assertNotFound();
    }
}
