<?php

namespace Deron\CodeIgniter3Keycloak;

use Deron\Keycloak\CallbackCache;
use Deron\Keycloak\CodeIgniterPdo;
use Deron\Keycloak\KeycloakConfig;
use Deron\Keycloak\KeycloakException;
use Deron\Keycloak\OidcClient;
use Deron\Keycloak\TokenVerifier;
use Deron\Keycloak\UserImporter;
use Deron\Keycloak\UserLinker;
use Deron\Keycloak\UserTable;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;

/**
 * Keycloak login for a CodeIgniter 3 app. The methods return URLs; the controller stub
 * (stubs/controllers/Keycloak.php) does the redirects. Settings: application/config/keycloak.php.
 *
 *     $keycloak = new \Deron\CodeIgniter3Keycloak\Keycloak();
 *     if ($url = $keycloak->requireLogin()) redirect($url);   // protect a controller
 */
class Keycloak
{
    private const DEFAULTS = [
        'base_url' => 'http://localhost:8080',
        'public_base_url' => '',
        'realm' => 'demo',
        'client_id' => '',
        'client_secret' => '',
        'redirect_uri' => '',          // default: base_url('auth/keycloak/callback')
        'home' => '',                   // where to land after login
        'session_user_key' => 'user_id', // the session key the app's own auth checks
        'api_audience' => 'deron-api',
        'users' => [],                  // named arguments of Deron\Keycloak\UserTable
        'admin_client_id' => '',
        'admin_client_secret' => '',
        'admin_username' => 'admin',
        'admin_password' => '',
    ];

    /** @var array<string, mixed> */
    private array $settings;

    private object $ci;

    private ?\PDO $pdo = null;

    private ?TokenVerifier $verifier = null;

    /** @param array<string, mixed> $settings default: application/config/keycloak.php */
    public function __construct(array $settings = [], private readonly ClientInterface $http = new Client(['timeout' => 10]))
    {
        $this->ci = get_instance();
        $this->ci->load->helper('url');
        $this->ci->load->library('session');

        if ($settings === []) {
            $this->ci->config->load('keycloak', true);
            $settings = (array) $this->ci->config->item('keycloak');
        }
        $this->settings = $settings + self::DEFAULTS;
    }

    /** Where to send the browser to log in. Remembers the PKCE state in the session. */
    public function startLogin(): string
    {
        // Keycloak returns to base_url, and the state lives in that host's session cookie,
        // so a login started on another host (e.g. 127.0.0.1) restarts there.
        $appUrl = rtrim(base_url(), '/');
        $scheme = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        if (isset($_SERVER['HTTP_HOST']) && "{$scheme}://{$_SERVER['HTTP_HOST']}" !== $appUrl) {
            return base_url('auth/keycloak/redirect');
        }

        $login = $this->oidc()->authorizationUrl();
        $this->ci->session->set_userdata('keycloak_oauth', ['state' => $login['state'], 'verifier' => $login['verifier']]);

        return $login['url'];
    }

    /**
     * Handle Keycloak's redirect back: link the app user and sign them in.
     *
     * @param  array<string, mixed>  $query  $this->input->get()
     * @return string where to go next
     *
     * @throws KeycloakException INVALID_STATE (start again), UNVERIFIED_EMAIL (403), others (401)
     */
    public function finishLogin(array $query): string
    {
        $pending = $this->ci->session->userdata('keycloak_oauth');
        $this->ci->session->unset_userdata('keycloak_oauth');

        $login = $this->oidc()->exchange($query, $pending);
        $user = $this->linker()->link($login['claims']);
        $intended = $this->ci->session->userdata('keycloak_intended') ?: base_url($this->settings['home']);

        $this->ci->session->sess_regenerate(true);
        $this->ci->session->unset_userdata('keycloak_intended');
        $this->ci->session->set_userdata([
            $this->settings['session_user_key'] => $user[$this->users()->id],
            'keycloak_id_token' => $login['id_token'],
        ]);

        return $intended;
    }

    /** Ends the app session; returns Keycloak's logout URL, which comes back to base_url. */
    public function logoutUrl(): string
    {
        $idToken = $this->ci->session->userdata('keycloak_id_token');
        $this->ci->session->sess_destroy();

        return $this->oidc()->logoutUrl($idToken ?: null, rtrim(base_url(), '/').'/');
    }

    /** For pages that need a signed-in user: null if signed in, else the URL to log in. */
    public function requireLogin(): ?string
    {
        if ($this->ci->session->userdata($this->settings['session_user_key']) !== null) {
            return null;
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            $query = $_SERVER['QUERY_STRING'] ?? '';
            $this->ci->session->set_userdata('keycloak_intended', current_url().($query !== '' ? "?{$query}" : ''));
        }

        return base_url('auth/keycloak/redirect');
    }

    /**
     * For API calls from mobile apps: the app user behind a Keycloak access token.
     *
     * @param  string|null  $authorization  $this->input->get_request_header('Authorization')
     * @return array<string, mixed>
     *
     * @throws KeycloakException INVALID_TOKEN (401) or UNVERIFIED_EMAIL (403)
     */
    public function bearerUser(?string $authorization): array
    {
        if (! preg_match('/^Bearer\s+(\S+)$/i', (string) $authorization, $m)) {
            throw new KeycloakException('A Keycloak access token is required.', KeycloakException::INVALID_TOKEN);
        }

        return $this->linker()->link($this->verifier()->verify($m[1], $this->settings['api_audience']));
    }

    /** @return list<array{0: string, 1: string}> [email, what happened] */
    public function importUsers(bool $dryRun): array
    {
        $s = $this->settings;
        $useClient = $s['admin_client_id'] !== '';

        return (new UserImporter(
            db: $this->pdo(),
            config: $this->config(),
            adminClientId: $useClient ? $s['admin_client_id'] : null,
            adminSecret: $useClient ? $s['admin_client_secret'] : $s['admin_password'],
            adminUsername: $useClient ? null : $s['admin_username'],
            users: $this->users(),
            http: $this->http,
        ))->run($dryRun);
    }

    public function users(): UserTable
    {
        return new UserTable(...$this->settings['users']);
    }

    private function config(): KeycloakConfig
    {
        $s = $this->settings;

        return new KeycloakConfig(
            baseUrl: $s['base_url'],
            realm: $s['realm'],
            clientId: $s['client_id'],
            clientSecret: $s['client_secret'] !== '' ? $s['client_secret'] : null,
            redirectUri: $s['redirect_uri'] !== '' ? $s['redirect_uri'] : base_url('auth/keycloak/callback'),
            publicBaseUrl: $s['public_base_url'] !== '' ? $s['public_base_url'] : null,
        );
    }

    private function oidc(): OidcClient
    {
        return new OidcClient($this->config(), $this->verifier(), $this->http);
    }

    private function verifier(): TokenVerifier
    {
        if ($this->verifier !== null) {
            return $this->verifier;
        }

        // CodeIgniter's cache isn't PSR-16; the realm keys are cached in its file cache for an hour.
        $this->ci->load->driver('cache', ['adapter' => 'file']);
        $cache = new CallbackCache(
            fn (string $key) => $this->ci->cache->get($key) ?: null,
            fn (string $key, mixed $value, int $ttl) => $this->ci->cache->save($key, $value, $ttl),
        );

        return $this->verifier = new TokenVerifier($this->config(), $this->http, $cache);
    }

    private function linker(): UserLinker
    {
        return new UserLinker($this->pdo(), $this->users());
    }

    /** Reuses CodeIgniter's connection with the pdo driver; otherwise opens one with the same settings. */
    private function pdo(): \PDO
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }

        if (! isset($this->ci->db)) {
            $this->ci->load->database();
        }
        $db = $this->ci->db;

        if ($db->conn_id instanceof \PDO) {
            return $this->pdo = $db->conn_id;
        }

        return $this->pdo = CodeIgniterPdo::connect([
            'dbdriver' => $db->dbdriver, 'dsn' => $db->dsn, 'hostname' => $db->hostname, 'port' => $db->port,
            'database' => $db->database, 'username' => $db->username, 'password' => $db->password, 'charset' => $db->char_set,
        ]);
    }
}
