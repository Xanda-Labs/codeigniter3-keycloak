<?php

// Just enough of CodeIgniter 3 for the library: get_instance(), the url helper, a session,
// a cache and a PDO database connection.

require __DIR__.'/../vendor/autoload.php';

final class FakeCi
{
    public static ?self $instance = null;

    public object $load;

    public object $config;

    public object $session;

    public object $cache;

    public object $db;

    public function __construct(array $keycloakConfig, \PDO $pdo)
    {
        $this->load = new class
        {
            public function __call($name, $args) {}
        };
        $this->config = new class($keycloakConfig)
        {
            public function __construct(private array $items) {}

            public function load($file, $sections = false) {}

            public function item($name)
            {
                return $this->items;
            }
        };
        $this->session = new class
        {
            public array $data = [];

            public bool $regenerated = false;

            public function userdata($key) { return $this->data[$key] ?? null; }

            public function set_userdata($key, $value = null) { is_array($key) ? $this->data = $key + $this->data : $this->data[$key] = $value; }

            public function unset_userdata($key) { unset($this->data[$key]); }

            public function sess_regenerate($destroy) { $this->regenerated = true; }

            public function sess_destroy() { $this->data = []; }
        };
        $this->cache = new class
        {
            public array $items = [];

            public function get($key) { return $this->items[$key] ?? false; }

            public function save($key, $value, $ttl) { $this->items[$key] = $value; return true; }
        };
        $this->db = (object) ['conn_id' => $pdo];
    }
}

function get_instance(): FakeCi
{
    return FakeCi::$instance;
}

function base_url($uri = ''): string
{
    return 'http://ci3.localhost:8005/'.ltrim($uri, '/');
}

function current_url(): string
{
    return 'http://ci3.localhost:8005/'.ltrim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
}
