<?php
defined('BASEPATH') or exit('No direct script access allowed');

use Deron\CodeIgniter3Keycloak\Keycloak as KeycloakLogin;
use Deron\Keycloak\KeycloakException;

/**
 * Keycloak sign-in for this app (from deron/codeigniter3-keycloak). Needs, in config/routes.php:
 *
 *     $route['auth/keycloak/(redirect|callback|logout)'] = 'keycloak/$1';
 *
 * and $config['composer_autoload'] = TRUE (or the path to vendor/autoload.php) in config/config.php.
 * Copy users into Keycloak with: php index.php keycloak import_users [dry-run]
 */
class Keycloak extends CI_Controller
{
    private KeycloakLogin $keycloak;

    public function __construct()
    {
        parent::__construct();
        $this->keycloak = new KeycloakLogin();
    }

    public function redirect()
    {
        redirect($this->keycloak->startLogin());
    }

    public function callback()
    {
        try {
            redirect($this->keycloak->finishLogin((array) $this->input->get()));
        } catch (KeycloakException $e) {
            if ($e->getCode() === KeycloakException::INVALID_STATE) {
                // e.g. an email link opened in another browser: start over; Keycloak's session signs the user straight in.
                redirect('auth/keycloak/redirect');
            }
            show_error(html_escape($e->getMessage()), $e->getCode() === KeycloakException::UNVERIFIED_EMAIL ? 403 : 401);
        }
    }

    public function logout()
    {
        if ($this->input->method() !== 'post') {
            show_error('Log out with a POST request.', 405);
        }
        redirect($this->keycloak->logoutUrl());
    }

    public function import_users($dryRun = null)
    {
        if (! is_cli()) {
            show_404();
        }

        foreach ($this->keycloak->importUsers($dryRun === 'dry-run') as [$email, $result]) {
            echo str_pad($email, 40).$result.PHP_EOL;
        }
    }
}
