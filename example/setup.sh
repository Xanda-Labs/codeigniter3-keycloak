#!/usr/bin/env bash
# Builds ./ci3-app: a stock CodeIgniter 3 project plus the files in ./overlay (a "legacy" users
# table with seeded users, a dashboard and an API route), with deron/codeigniter3-keycloak
# installed the way an existing app would install it. Run it again to refresh; data is kept.
#
#   KC_PORT=8080 ./setup.sh
#   cd ci3-app && php -S 127.0.0.1:8005 index.php   # then open http://ci3.localhost:8005/dashboard
#   cd ci3-app && php index.php keycloak import_users dry-run
set -euo pipefail
cd "$(dirname "$0")"

# --no-scripts: CodeIgniter 3's own post-install script fails on current Composer.
[[ -d ci3-app ]] || composer create-project codeigniter/framework ci3-app --no-interaction --quiet --no-scripts
cd ci3-app

composer config repositories.keycloak-php path ../../../keycloak-php
composer config repositories.codeigniter3-keycloak path ../..
composer require --no-interaction --quiet --no-scripts 'deron/codeigniter3-keycloak:^1.0'

# What an existing app does: copy the stubs, then set the config lines the installer prints.
php vendor/bin/ci3-keycloak-install application
cp -R ../overlay/. .
KC_PORT="${KC_PORT:-8080}" php -r '
    $edit = function (string $file, array $replace) {
        $s = file_get_contents($file);
        foreach ($replace as $pattern => $line) { $s = preg_replace($pattern, $line, $s, 1); }
        file_put_contents($file, $s);
    };
    $edit("application/config/config.php", [
        "/^\\\$config\[.base_url.\] = .*$/m" => "\$config[\"base_url\"] = \"http://ci3.localhost:8005/\";",
        "/^\\\$config\[.index_page.\] = .*$/m" => "\$config[\"index_page\"] = \"\";",
        "/^\\\$config\[.composer_autoload.\] = .*$/m" => "\$config[\"composer_autoload\"] = FCPATH.\"vendor/autoload.php\";",
        "/^\\\$config\[.sess_save_path.\] = .*$/m" => "\$config[\"sess_save_path\"] = sys_get_temp_dir();",
    ]);
    $edit("application/config/migration.php", ["/^\\\$config\[.migration_enabled.\] = .*$/m" => "\$config[\"migration_enabled\"] = TRUE;"]);
    $edit("application/config/keycloak.php", ["#http://localhost:\d+#" => "http://localhost:".getenv("KC_PORT")]);
    // CodeIgniter 3 predates PHP 8.2 and emits deprecation notices from its own core.
    $edit("index.php", ["/error_reporting\(-1\);/" => "error_reporting(E_ALL & ~E_DEPRECATED);"]);
'

php index.php migrate
echo "Ready. Copy the users into Keycloak with: cd ci3-app && php index.php keycloak import_users dry-run"
