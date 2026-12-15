<?php
defined('BASEPATH') or exit('No direct script access allowed');

use Deron\CodeIgniter3Keycloak\Keycloak;

class Dashboard extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        if ($url = (new Keycloak())->requireLogin()) {
            redirect($url);
        }
    }

    public function index()
    {
        $this->load->database();
        // The app's own session key, which the package fills after a Keycloak login.
        $user = $this->db->get_where('users', ['id' => $this->session->userdata('user_id')])->row_array();

        echo '<h1>CodeIgniter 3 example</h1>'
            .'<p>Signed in as <strong>'.html_escape($user['name']).'</strong> ('.html_escape($user['email']).')</p>'
            .'<p>Local user #'.(int) $user['id'].', keycloak_id '.html_escape((string) $user['keycloak_id']).'</p>'
            .'<form method="post" action="'.base_url('auth/keycloak/logout').'"><button>Log out</button></form>';
    }
}
