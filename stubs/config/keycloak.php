<?php
defined('BASEPATH') or exit('No direct script access allowed');

// deron/codeigniter3-keycloak. Values come from the environment where set.

$config['base_url'] = getenv('KEYCLOAK_BASE_URL') ?: 'http://localhost:8080'; // as PHP reaches Keycloak
$config['public_base_url'] = getenv('KEYCLOAK_PUBLIC_BASE_URL') ?: '';      // as the browser does, if different
$config['realm'] = getenv('KEYCLOAK_REALM') ?: 'demo';
$config['client_id'] = getenv('KEYCLOAK_CLIENT_ID') ?: '';
$config['client_secret'] = getenv('KEYCLOAK_CLIENT_SECRET') ?: '';
$config['redirect_uri'] = '';             // default: base_url('auth/keycloak/callback')
$config['home'] = '';                     // where to land after login
$config['session_user_key'] = 'user_id';  // the session key your app's own auth checks
$config['api_audience'] = 'deron-api';    // bearer tokens from mobile apps must be meant for this

// The users table, as named arguments of Deron\Keycloak\UserTable, e.g.
// ['table' => 'members', 'name' => 'full_name', 'emailVerifiedAt' => null]
$config['users'] = [];

// Admin login for `php index.php keycloak import_users`: a service-account client with
// manage-users (recommended), or a master-realm admin user.
$config['admin_client_id'] = getenv('KEYCLOAK_ADMIN_CLIENT_ID') ?: '';
$config['admin_client_secret'] = getenv('KEYCLOAK_ADMIN_CLIENT_SECRET') ?: '';
$config['admin_username'] = getenv('KEYCLOAK_ADMIN_USERNAME') ?: 'admin';
$config['admin_password'] = getenv('KEYCLOAK_ADMIN_PASSWORD') ?: '';
