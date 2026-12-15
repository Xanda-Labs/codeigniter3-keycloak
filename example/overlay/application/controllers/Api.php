<?php
defined('BASEPATH') or exit('No direct script access allowed');

use Deron\CodeIgniter3Keycloak\Keycloak;
use Deron\Keycloak\KeycloakException;

class Api extends CI_Controller
{
    /** GET api/me with a Keycloak access token (e.g. from the Expo example). */
    public function me()
    {
        try {
            $body = (new Keycloak())->bearerUser($this->input->get_request_header('Authorization'));
            unset($body['password']);
            $status = 200;
        } catch (KeycloakException $e) {
            $body = ['message' => $e->getMessage()];
            $status = $e->getCode() === KeycloakException::UNVERIFIED_EMAIL ? 403 : 401;
            $this->output->set_header('WWW-Authenticate: Bearer realm="keycloak"');
        }

        $this->output->set_status_header($status)->set_content_type('application/json')->set_output(json_encode($body));
    }
}
