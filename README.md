# WordPress Product Updater

Single source of truth for the Product Manager client updater. Product repositories copy only the `updater/` directory. `wp-sync-updater` and `wp-build-release` stamp that copy with the updater release they ship.

The class files keep the existing security and privacy rules: HTTPS is required, package SHA-256 is verified, the license key is sent only in the JSON body, and the product is stripped from `api.wordpress.org` update checks.

## What lives where

| Path | Role |
| --- | --- |
| `updater/` | Drop-in payload. This is the only directory copied into a product. |
| `updater/bootstrap.php` | Highest `1.x.x` loader. Safe to `require` from more than one product. |
| `tests/` | PHPUnit suite for the client and the version loader. |
| Product repo `inc/updater-config.php` | Product settings. Keep this file **outside** `inc/updater/`. |

Do not put product names, constants, or filters in `updater/`. Those belong in the product's `inc/updater-config.php`.

## Product `.release.env`

A product repository pins the updater release it vendors:

```dotenv
SLUG=my-plugin
DEV_VERSION_PLACEHOLDER=0.0.0-my-plugin
UPDATER_VERSION=v1.1.0
PUBLISH_GITHUB_RELEASE=false
```

`UPDATER_VERSION=v1.1.0` tells `wp-sync-updater` which tag of this repository to copy into `inc/updater/`. During sync and release builds, the development placeholder in `updater/bootstrap.php`:

```php
$product_manager_client_updater_v1_version = '0.0.0-wordpress-product-updater';
```

is replaced with the exact SemVer tag, for example `'1.0.0'`. An unstamped checkout compares as `0.0.0-dev`, so a stamped `1.x.x` copy on the same site wins.

## Boot the updater

Copy `updater/` to `inc/updater/` in the product. Keep product settings in `inc/updater-config.php`, next to that directory rather than inside it.

`bootstrap.php` must be loaded with `require`, not `require_once`. Each product has its own copy, and each copy has to register. The file returns a callable:

```php
$register = require __DIR__ . '/inc/updater/bootstrap.php';
$register( require __DIR__ . '/inc/updater-config.php' );
```

From a theme `functions.php` the same two lines apply, with paths relative to the theme.

`inc/updater-config.php` returns the product array. A plugin example:

```php
<?php
$server_url = defined( 'MY_PLUGIN_UPDATE_SERVER_URL' ) ? MY_PLUGIN_UPDATE_SERVER_URL : 'https://store.example.com/wp-json/product-manager/v1';
if ( function_exists( 'apply_filters' ) ) {
	$server_url = apply_filters( 'my_plugin_update_server_url', $server_url );
}

return array(
	'type'                => 'plugin',
	'slug'                => 'my-plugin',
	'basename'            => 'my-plugin/my-plugin.php',
	'version'             => '1.0.0',
	'server_url'          => is_string( $server_url ) ? trim( $server_url ) : '',
	'license_key'         => '',
	'name'                => 'My Plugin',
	'license_page'        => true,
	'allow_insecure_urls' => false,
	'text_domain'         => 'my-plugin',
	'hook_prefix'         => 'my_plugin_updater',
	'verify_sha256'       => true,
);
```

Leave `license_key` empty so the Updates screen is the source of the key. Add `Update URI: https://store.example.com/` to the plugin or theme header, using the same host as `server_url`.

## Highest `1.x.x` wins

Several products on one WordPress site may each bundle a V1 updater. Plugins load on `plugins_loaded`. The active theme loads on `after_setup_theme`. The loader waits until `after_setup_theme` priority `1` so every copy has registered, then:

1. Picks the candidate with the highest SemVer `1.x.x` version via `version_compare()`. If plugin A bundles `1.0.0` and theme B bundles `1.3.0`, `1.3.0` wins even when the plugin loaded first.
2. Loads the V1 class files once from that winning directory.
3. Instantiates `\ProductManager\ClientUpdater\V1\Updater` and calls `register()` for every queued product.

A product that registers after `after_setup_theme` has already fired boots immediately and reuses the classes already loaded. V1 copies share `$GLOBALS['product_manager_client_updater_v1']` and the `ProductManager\ClientUpdater\V1` namespace. A future V2 loader will use `v2` and `\V2`.

## Multisite licenses and seats

On a single site the license record is a normal option, the Updates screen requires `manage_options`, and `site_url` is `home_url()`.

On multisite the same record is a network option (`get_site_option` / `update_site_option` / `delete_site_option`), so the key is entered once for the network. Managing it requires `manage_network_options`. The Updates screen is registered in Network Admin, and also in site admin so a super admin can open it on a subsite where a per-site plugin is active. Products that set `license_page` to `false` still render the form from `{hook_prefix}_license_form`; the form writes the network option wherever it appears.

The license server counts one seat per hostname. The client chooses `site_url` as follows:

| Install | `site_url` sent | Seats |
| --- | --- | --- |
| Single site | Current `home_url()` | One hostname |
| Subdirectory network | Network or subsite URL; the server drops the path | One hostname for the whole network |
| Subdomain network, plugin network-activated | `network_home_url()` even when a subsite runs the check | One seat for the network |
| Subdomain network, plugin activated per site | That subsite's `home_url()` | One seat per distinct subdomain |
| Theme on multisite | `network_home_url()` | One seat for the network |

Themes cannot be network-activated. They are enabled for the network, activated per site, and updated from Network Admin, so they identify as the network's main domain.

A network-activated plugin is loaded on every subsite, and WordPress can refresh the update transient from a subsite admin or from cron on that subsite. The client still sends the network home URL in that case.

A per-site plugin is loaded only on sites where it is active. Network Admin on the main site does not load a plugin that is active only on another subsite, so each of those subsites contacts the license server itself. The server records a seat on validate, not on the update check, so the client validates a new subdomain hostname before the first check from that host. A seat-limit or hostname error on one subdomain does not revoke the network license.

Removing the license deactivates every hostname this network recorded, then deletes the network option.

## Settings

| Key | Required | Default | Purpose |
| --- | --- | --- | --- |
| `type` | yes |  | `theme` or `plugin` |
| `slug` | yes |  | Theme directory or plugin slug. Lowercase, numbers, hyphens, underscores. |
| `basename` | plugins |  | Plugin basename, for example `my-plugin/my-plugin.php`. |
| `version` | yes |  | Installed product version. |
| `server_url` | yes to enable | empty | REST base URL. Empty or disallowed URLs disable the updater. |
| `license_key` | no | empty | Optional override of the saved key. String or callable. Empty sends the key saved on the Updates screen. Checks still require a valid saved license. |
| `name` | no | humanized slug | Product name used in "{Name} Updates". |
| `license_page` | no | `true` | Register the Updates screen. `false` leaves the form to `{hook_prefix}_license_form`. |
| `cache_ttl` | no | `43200` | Seconds to cache a successful check. |
| `error_cache_ttl` | no | `1800` | Seconds to wait after a failed check. |
| `timeout` | no | `5` | Seconds for the check request. Capped at 15. |
| `download_timeout` | no | `60` | Seconds for a package download. |
| `verify_sha256` | no | `true` | Verify `package_sha256` when the server sends one. |
| `allow_insecure_urls` | no | `false` | Boolean or callable. Plain HTTP for local development only. |
| `text_domain` | no | `default` | Text domain for the few updater error strings. |
| `hook_prefix` | no | empty | When set, core calls `{hook_prefix}_allow_insecure_urls`. |

## Security and privacy

- Update and license requests use HTTPS. Plain HTTP is allowed only with the local-development opt-in. TLS verification stays on.
- The license key and site URL are sent only in the JSON body, never in a query string, User-Agent, cache key, or log line.
- On multisite the license is a network credential. Saving, removing, and viewing it require `manage_network_options` and a valid nonce.
- Redirects are not followed, so a license body is not forwarded to another host.
- When `package_sha256` is present, the download is verified before install. A mismatch deletes the file and stops the upgrade.
- The product is removed from `https://api.wordpress.org/themes/update-check/` and `https://api.wordpress.org/plugins/update-check/` payloads so a commercial slug is not sent to WordPress.org.

## Develop

```bash
composer install
composer test
composer phpcs
```

PHP 8.1 or newer is required. CI runs PHPUnit and PHPCS on PHP 8.1 and 8.3.
