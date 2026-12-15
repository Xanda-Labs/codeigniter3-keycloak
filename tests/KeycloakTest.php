<?php

namespace Deron\CodeIgniter3Keycloak\Tests;

use Deron\CodeIgniter3Keycloak\Keycloak;
use Deron\Keycloak\KeycloakException;
use Firebase\JWT\JWT;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class KeycloakTest extends TestCase
{
    private static ?\OpenSSLAsymmetricKey $key = null;

    private \PDO $db;

    protected function setUp(): void
    {
        self::$key ??= openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $_SERVER = ['HTTP_HOST' => 'ci3.localhost:8005', 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/reports', 'QUERY_STRING' => 'page=2'];

        $this->db = new \PDO('sqlite::memory:');
        $this->db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, keycloak_id TEXT UNIQUE, name TEXT, email TEXT UNIQUE, password TEXT, email_verified_at TEXT, created_at TEXT, updated_at TEXT)');
        $this->db->exec("INSERT INTO users (name, email, password) VALUES ('Alice', 'alice@example.com', 'x')");

        \FakeCi::$instance = new \FakeCi([
            'base_url' => 'http://kc.test', 'realm' => 'demo', 'client_id' => 'ci3-example', 'client_secret' => 's', 'home' => 'dashboard',
        ], $this->db);
    }

    private function keycloak(array $responses = []): Keycloak
    {
        return new Keycloak([], new Client(['handler' => HandlerStack::create(new MockHandler($responses))]));
    }

    public function test_start_login_remembers_the_pkce_state_and_goes_to_keycloak(): void
    {
        $url = $this->keycloak()->startLogin();

        $this->assertStringStartsWith('http://kc.test/realms/demo/protocol/openid-connect/auth?', $url);
        $this->assertStringContainsString('redirect_uri='.urlencode('http://ci3.localhost:8005/auth/keycloak/callback'), $url);
        $this->assertArrayHasKey('verifier', get_instance()->session->data['keycloak_oauth']);
    }

    public function test_a_login_started_on_another_host_moves_to_base_url(): void
    {
        $_SERVER['HTTP_HOST'] = '127.0.0.1:8005';

        $this->assertSame('http://ci3.localhost:8005/auth/keycloak/redirect', $this->keycloak()->startLogin());
    }

    public function test_guests_are_sent_to_login_and_come_back_where_they_were(): void
    {
        $this->assertSame('http://ci3.localhost:8005/auth/keycloak/redirect', $this->keycloak()->requireLogin());
        $this->assertSame('http://ci3.localhost:8005/reports?page=2', get_instance()->session->data['keycloak_intended']);
    }

    public function test_finish_login_links_the_user_and_sets_the_apps_session_key(): void
    {
        get_instance()->session->data = ['keycloak_oauth' => ['state' => 's1', 'verifier' => 'v1'], 'keycloak_intended' => 'http://ci3.localhost:8005/reports?page=2'];
        $keycloak = $this->keycloak([self::json(['id_token' => $this->token(['aud' => 'ci3-example']), 'access_token' => 'at']), $this->jwks()]);

        $next = $keycloak->finishLogin(['state' => 's1', 'code' => 'c1']);

        $session = get_instance()->session;
        $this->assertSame('http://ci3.localhost:8005/reports?page=2', $next);
        $this->assertSame(1, (int) $session->data['user_id']);
        $this->assertTrue($session->regenerated);
        $this->assertSame('kc-alice', $this->db->query('SELECT keycloak_id FROM users WHERE id = 1')->fetchColumn());
        $this->assertNull($keycloak->requireLogin());
    }

    public function test_finish_login_with_another_state_is_refused(): void
    {
        get_instance()->session->data = ['keycloak_oauth' => ['state' => 's1', 'verifier' => 'v1']];

        $this->expectExceptionCode(KeycloakException::INVALID_STATE);

        $this->keycloak()->finishLogin(['state' => 'other', 'code' => 'c1']);
    }

    public function test_bearer_user_for_a_mobile_token(): void
    {
        $user = $this->keycloak([$this->jwks()])->bearerUser('Bearer '.$this->token(['aud' => ['deron-api']]));

        $this->assertSame(['alice@example.com', 'kc-alice'], [$user['email'], $user['keycloak_id']]);
    }

    public function test_bearer_without_a_token_is_refused(): void
    {
        $this->expectExceptionCode(KeycloakException::INVALID_TOKEN);

        $this->keycloak()->bearerUser(null);
    }

    public function test_logout_ends_the_app_session_and_carries_the_id_token(): void
    {
        get_instance()->session->data = ['user_id' => 1, 'keycloak_id_token' => 'idt'];

        $url = $this->keycloak()->logoutUrl();

        $this->assertStringContainsString('id_token_hint=idt', $url);
        $this->assertStringContainsString('post_logout_redirect_uri='.urlencode('http://ci3.localhost:8005/'), $url);
        $this->assertSame([], get_instance()->session->data);
    }

    private function token(array $claims): string
    {
        return JWT::encode($claims + [
            'iss' => 'http://kc.test/realms/demo', 'sub' => 'kc-alice', 'email' => 'alice@example.com',
            'email_verified' => true, 'name' => 'Alice Admin', 'exp' => time() + 300,
        ], self::$key, 'RS256', 'k1');
    }

    private function jwks(): Response
    {
        $rsa = openssl_pkey_get_details(self::$key)['rsa'];
        $b64 = fn (string $v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');

        return self::json(['keys' => [['kid' => 'k1', 'kty' => 'RSA', 'use' => 'sig', 'n' => $b64($rsa['n']), 'e' => $b64($rsa['e'])]]]);
    }

    private static function json(array $body): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode($body));
    }
}
