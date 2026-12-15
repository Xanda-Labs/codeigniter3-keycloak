# deron/codeigniter3-keycloak

This package moves a CodeIgniter 3 app's logins to Keycloak single sign-on. It implements the [shared migration contract](../README.md#what-every-package-does). CodeIgniter 3 can't load controllers or migrations from `vendor/`, so the package is a library plus three stubs that an installer copies into `application/`.

## Install

```sh
composer config repositories.keycloak-php path ../packages/keycloak-php
composer config repositories.codeigniter3-keycloak path ../packages/codeigniter3-keycloak
composer require deron/codeigniter3-keycloak
vendor/bin/ci3-keycloak-install application
```

The installer creates `controllers/Keycloak.php`, `config/keycloak.php` and `migrations/20261020093555_add_keycloak_id_to_users.php`; files that already exist are kept. Then:

| File | Setting |
|---|---|
| `config/routes.php` | `$route['auth/keycloak/(redirect\|callback\|logout)'] = 'keycloak/$1';` |
| `config/config.php` | `$config['composer_autoload'] = FCPATH.'vendor/autoload.php';` |
| `config/migration.php` | `migration_enabled = TRUE`, `migration_type = 'timestamp'`. Run it from your migrate controller. |
| `config/keycloak.php` | Client id and secret. The stub reads `KEYCLOAK_*` environment variables. `session_user_key` is the session key your own auth checks. |

## Use

```php
use Deron\CodeIgniter3Keycloak\Keycloak;

// a controller that needs a signed-in user
public function __construct()
{
    parent::__construct();
    if ($url = (new Keycloak())->requireLogin()) {
        redirect($url);
    }
}

// an API for mobile apps
$user = (new Keycloak())->bearerUser($this->input->get_request_header('Authorization')); // throws KeycloakException
```

Log out with a POST form to `auth/keycloak/logout`. Copy users into Keycloak with `php index.php keycloak import_users dry-run`, then again without `dry-run`.

CodeIgniter 3 predates PHP 8.2, and its own core emits deprecation notices on current PHP. The example hides `E_DEPRECATED` in `index.php`.

## Example and tests

```sh
cd example && KC_PORT=8080 ./setup.sh         # CodeIgniter 3 + package + overlay/ in ./ci3-app
cd ci3-app && php -S 127.0.0.1:8005 index.php # http://ci3.localhost:8005/dashboard
composer install && composer test             # in this folder: the library against a fake CodeIgniter
```

## Rollback

Migrate back to the previous version, remove the stubs and the package, and restore your login controller. Local password hashes are never deleted.
