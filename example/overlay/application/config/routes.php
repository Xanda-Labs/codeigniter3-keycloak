<?php
defined('BASEPATH') or exit('No direct script access allowed');

$route['default_controller'] = 'welcome';
$route['404_override'] = '';
$route['translate_uri_dashes'] = false;

// deron/codeigniter3-keycloak (controllers/Keycloak.php)
$route['auth/keycloak/(redirect|callback|logout)'] = 'keycloak/$1';
