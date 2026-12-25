<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passkeys\Support\WebAuthn;
use Livewire\Livewire;
use MarcelWeidum\Passkeys\Livewire\Passkeys as PasskeysBox;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Symfony\Component\Uid\Uuid;
use Tests\TestCase;
use Webauthn\AuthenticatorData;
use Webauthn\CredentialRecord;
use Webauthn\TrustPath\EmptyTrustPath;
use Webauthn\U2FPublicKey;

/** Passkey sign-in for the admin (Martin, 2026-12-21): fingerprint, face or PIN on a PC or phone instead of password + code. */
class PasskeysTest extends TestCase
{
    use RefreshDatabase;

    private const ORIGIN = 'https://admin.formsandpages.com';

    private const RP_ID = 'formsandpages.com';

    /** @var \OpenSSLAsymmetricKey */
    private $key;

    protected function setUp(): void
    {
        parent::setUp();
        config(['passkeys.relying_party_id' => self::RP_ID, 'passkeys.allowed_origins' => [self::ORIGIN, 'https://formsandpages.com']]);
        $this->key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    }

    public function test_the_login_page_offers_a_passkey_and_the_profile_page_lets_you_add_one(): void
    {
        $this->get('/admin/login')->assertOk()->assertSee('Sign in with a passkey');

        $this->actingAs($this->admin())->get('/admin/profile')->assertOk()
            ->assertSee('Passkeys')->assertSee('Add')->assertSee('Windows Hello');
    }

    public function test_a_signed_in_admin_can_start_adding_a_passkey_without_a_confirm_password_page(): void
    {
        $this->actingAs($this->admin())->getJson('/user/passkeys/options')->assertOk()
            ->assertJsonPath('options.rp.id', self::RP_ID)
            ->assertJsonPath('options.authenticatorSelection.userVerification', 'required');

        auth()->logout();
        $this->getJson('/user/passkeys/options')->assertUnauthorized();
    }

    public function test_signing_in_with_a_passkey_skips_the_authenticator_code_and_opens_the_admin(): void
    {
        config(['auth.admin_two_step' => true]);
        $admin = $this->admin();
        $admin->saveAppAuthenticationSecret(app(AppAuthentication::class)->generateSecret());
        $credentialId = $this->givePasskey($admin);

        $this->assertGuest();
        $this->postJson('/passkeys/login', ['credential' => $this->signIn($credentialId, self::ORIGIN), 'remember' => false])->assertOk();

        $this->assertAuthenticatedAs($admin);
        $this->get('/admin')->assertOk();
        $this->assertNotNull($admin->passkeys()->first()->last_used_at);
    }

    public function test_a_passkey_used_from_another_website_or_a_wrong_signature_is_refused(): void
    {
        $credentialId = $this->givePasskey($this->admin());

        $this->postJson('/passkeys/login', ['credential' => $this->signIn($credentialId, 'https://evil.example.com')])->assertUnprocessable();
        $this->assertGuest();

        $this->postJson('/passkeys/login', ['credential' => $this->signIn($credentialId, self::ORIGIN, tamper: true)])->assertUnprocessable();
        $this->assertGuest();
    }

    public function test_a_passkey_without_the_fingerprint_face_or_pin_check_is_refused(): void
    {
        $credentialId = $this->givePasskey($this->admin());

        $this->postJson('/passkeys/login', ['credential' => $this->signIn($credentialId, self::ORIGIN, verified: false)])->assertUnprocessable();
        $this->assertGuest();
    }

    public function test_a_non_admin_with_a_passkey_still_cannot_open_the_admin(): void
    {
        $visitor = User::create(['name' => 'Visitor', 'email' => 'v@example.test', 'password' => 'secret-password-1']);
        $credentialId = $this->givePasskey($visitor);

        $this->postJson('/passkeys/login', ['credential' => $this->signIn($credentialId, self::ORIGIN)])->assertOk();
        $this->get('/admin/forms')->assertForbidden();
    }

    public function test_passkeys_can_be_removed_but_only_your_own(): void
    {
        $admin = $this->admin();
        $other = User::create(['name' => 'Other', 'email' => 'o@example.test', 'password' => 'secret-password-1', 'is_admin' => true]);
        $this->givePasskey($admin);
        $this->givePasskey($other);
        $mine = $admin->passkeys()->first();
        $theirs = $other->passkeys()->first();

        $this->actingAs($admin);
        Livewire::test(PasskeysBox::class)->call('deletePasskey', $theirs->id)->assertForbidden();
        $this->assertModelExists($theirs);

        Livewire::test(PasskeysBox::class)->call('deletePasskey', $mine->id);
        $this->assertModelMissing($mine);
    }

    public function test_passkeys_use_the_main_domain_so_they_work_on_the_admin_subdomain(): void
    {
        $settings = $this->passkeyConfig(['APP_URL' => 'https://admin.formsandpages.com', 'FORMS_ADMIN_DOMAIN' => 'admin.formsandpages.com', 'FORMS_PUBLIC_DOMAIN' => 'formsandpages.com']);
        $this->assertSame('formsandpages.com', $settings['relying_party_id']);
        $this->assertEqualsCanonicalizing(['https://admin.formsandpages.com', 'https://formsandpages.com'], $settings['allowed_origins']);

        $local = $this->passkeyConfig(['APP_URL' => 'http://localhost', 'FORMS_ADMIN_DOMAIN' => '', 'FORMS_PUBLIC_DOMAIN' => '']);
        $this->assertSame('localhost', $local['relying_party_id']);
        $this->assertSame(['http://localhost'], $local['allowed_origins']);

        $unrelated = $this->passkeyConfig(['APP_URL' => 'https://forms.example.org', 'FORMS_ADMIN_DOMAIN' => '', 'FORMS_PUBLIC_DOMAIN' => 'formsandpages.com']);
        $this->assertSame('forms.example.org', $unrelated['relying_party_id']);
    }

    /** Store a passkey for the user as if their device had saved one, and return its id. */
    private function givePasskey(User $user): string
    {
        $details = openssl_pkey_get_details($this->key)['ec'];
        $rawId = random_bytes(16);
        $record = CredentialRecord::create(
            publicKeyCredentialId: $rawId,
            type: 'public-key',
            transports: ['internal'],
            attestationType: 'none',
            trustPath: EmptyTrustPath::create(),
            aaguid: Uuid::v4(),
            credentialPublicKey: U2FPublicKey::convertToCoseKey("\x04".str_pad($details['x'], 32, "\0", STR_PAD_LEFT).str_pad($details['y'], 32, "\0", STR_PAD_LEFT)),
            userHandle: $user->getPasskeyUserHandle(),
            counter: 0,
        );

        $user->passkeys()->create([
            'name' => 'Office PC',
            'credential_id' => Base64UrlSafe::encodeUnpadded($rawId),
            'credential' => json_decode(WebAuthn::toJson($record), true),
        ]);

        return Base64UrlSafe::encodeUnpadded($rawId);
    }

    /** What the browser sends after the device signs the server's challenge. */
    private function signIn(string $credentialId, string $origin, bool $verified = true, bool $tamper = false): array
    {
        $challenge = $this->getJson('/passkeys/login/options')->assertOk()->json('options.challenge');

        $clientData = json_encode(['type' => 'webauthn.get', 'challenge' => $challenge, 'origin' => $origin]);
        $flags = AuthenticatorData::FLAG_UP | ($verified ? AuthenticatorData::FLAG_UV : 0);
        $authData = hash('sha256', self::RP_ID, true).chr($flags).pack('N', 1);
        openssl_sign($authData.hash('sha256', $clientData, true), $signature, $this->key, OPENSSL_ALGO_SHA256);
        if ($tamper) {
            $signature[10] = chr(ord($signature[10]) ^ 1);
        }

        return [
            'id' => $credentialId,
            'rawId' => $credentialId,
            'type' => 'public-key',
            'response' => [
                'clientDataJSON' => Base64UrlSafe::encodeUnpadded($clientData),
                'authenticatorData' => Base64UrlSafe::encodeUnpadded($authData),
                'signature' => Base64UrlSafe::encodeUnpadded($signature),
            ],
        ];
    }

    /** Read config/passkeys.php as the server would with these .env values. */
    private function passkeyConfig(array $env): array
    {
        $saved = [];
        foreach ($env as $name => $value) {
            $saved[$name] = $_SERVER[$name] ?? null;
            $_SERVER[$name] = $_ENV[$name] = $value;
        }

        try {
            return require config_path('passkeys.php');
        } finally {
            foreach ($saved as $name => $value) {
                if ($value === null) {
                    unset($_SERVER[$name], $_ENV[$name]);
                } else {
                    $_SERVER[$name] = $_ENV[$name] = $value;
                }
            }
        }
    }
}
