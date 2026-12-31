<?php
/**
 * PHPUnit bootstrap for the Product Manager client updater.
 *
 * @package WordPressProductUpdater
 */

define( 'PRODUCT_MANAGER_CLIENT_UPDATER_TESTING', true );

require_once __DIR__ . '/stubs.php';

$updater_dir = dirname( __DIR__ ) . '/updater';
require_once $updater_dir . '/configuration.php';
require_once $updater_dir . '/http-client.php';
require_once $updater_dir . '/wordpress-http-client.php';
require_once $updater_dir . '/update-cache.php';
require_once $updater_dir . '/wordpress-update-cache.php';
require_once $updater_dir . '/site-context.php';
require_once $updater_dir . '/license-store.php';
require_once $updater_dir . '/update-client.php';
require_once $updater_dir . '/license-admin.php';
require_once $updater_dir . '/updater.php';

require_once __DIR__ . '/class-memory-update-cache.php';
require_once __DIR__ . '/class-fake-http-client.php';
require_once __DIR__ . '/class-updater-test-case.php';
