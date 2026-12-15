<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * users.keycloak_id: nullable and unique (from deron/codeigniter3-keycloak). After the first
 * login, users are matched on it rather than on email, so a later email change doesn't break the link.
 * Needs $config['migration_type'] = 'timestamp' in config/migration.php.
 */
class Migration_Add_keycloak_id_to_users extends CI_Migration
{
    private $table = 'users';

    public function up()
    {
        $this->dbforge->add_column($this->table, ['keycloak_id' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true]]);
        // Added separately: SQLite can't add a UNIQUE column with ALTER TABLE.
        $this->db->query("CREATE UNIQUE INDEX {$this->table}_keycloak_id_unique ON {$this->table} (keycloak_id)");
    }

    public function down()
    {
        $mysql = in_array($this->db->dbdriver, ['mysqli', 'mysql'], true) || $this->db->subdriver === 'mysql';
        $this->db->query("DROP INDEX {$this->table}_keycloak_id_unique".($mysql ? " ON {$this->table}" : ''));
        // CodeIgniter 3 can't drop SQLite columns; SQLite 3.35+ can.
        $this->db->query("ALTER TABLE {$this->table} DROP COLUMN keycloak_id");
    }
}
