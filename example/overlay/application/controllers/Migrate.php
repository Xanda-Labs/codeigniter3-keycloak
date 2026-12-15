<?php
defined('BASEPATH') or exit('No direct script access allowed');

/** php index.php migrate: the users table, the package's keycloak_id migration, and two users. */
class Migrate extends CI_Controller
{
    public function index()
    {
        if (! is_cli()) {
            show_404();
        }

        $this->load->library('migration');
        if ($this->migration->latest() === false) {
            show_error($this->migration->error_string());
        }

        // Alice also exists in Keycloak. Erin only exists here, with her own password:
        // `php index.php keycloak import_users` copies her into Keycloak with it.
        $now = gmdate('Y-m-d H:i:s');
        foreach ([['Alice Admin', 'alice@example.com', 'password'], ['Erin Example', 'erin@example.com', 'erin-ci3-secret']] as [$name, $email, $password]) {
            if ($this->db->where('email', $email)->count_all_results('users') === 0) {
                $this->db->insert('users', [
                    'name' => $name, 'email' => $email, 'password' => password_hash($password, PASSWORD_BCRYPT),
                    'email_verified_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        echo 'Migrated and seeded.'.PHP_EOL;
    }
}
