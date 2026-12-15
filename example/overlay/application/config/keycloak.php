<?php
defined('BASEPATH') or exit('No direct script access allowed');

// deron/codeigniter3-keycloak, for the example (client ci3-example in keycloak/demo-realm.json).
// Local demo values only; a real app reads its secrets from the environment, as the stub does.

$config['base_url'] = 'http://localhost:8080';
$config['realm'] = 'demo';
$config['client_id'] = 'ci3-example';
$config['client_secret'] = 'ci3-example-dev-secret';
$config['home'] = 'dashboard';
$config['session_user_key'] = 'user_id';
$config['admin_username'] = 'admin';
$config['admin_password'] = 'admin';
