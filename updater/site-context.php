<?php
/**
 * Multisite-aware license storage and site identity for the client updater.
 *
 * On a network the license is stored once as a site option. The URL sent to
 * the license server is the network home URL when the product is managed for
 * the whole network, and the current site home URL when a plugin is activated
 * per site.
 *
 * @package ProductManagerClientUpdater
 * @since   1.1.0
 */

namespace ProductManager\ClientUpdater\V1;

defined( 'ABSPATH' ) || defined( 'PRODUCT_MANAGER_CLIENT_UPDATER_TESTING' ) || exit;

if ( class_exists( __NAMESPACE__ . '\\Site_Context', false ) ) {
	return;
}

/**
 * Resolves storage scope, capability, and the site URL used for license seats.
 *
 * @since 1.1.0
 */
class Site_Context {
	/**
	 * Whether this WordPress install is a network.
	 *
	 * @since 1.1.0
	 *
	 * @return bool
	 */
	public static function is_multisite() {
		return function_exists( 'is_multisite' ) && is_multisite();
	}

	/**
	 * Whether the license record is stored as a network option.
	 *
	 * @since 1.1.0
	 *
	 * @return bool
	 */
	public static function uses_network_storage() {
		return self::is_multisite();
	}

	/**
	 * Capability required to view or change the license.
	 *
	 * A network option is a network credential, so site administrators cannot
	 * manage it. Single sites keep manage_options.
	 *
	 * @since 1.1.0
	 *
	 * @return string
	 */
	public static function license_capability() {
		return self::is_multisite() ? 'manage_network_options' : 'manage_options';
	}

	/**
	 * Whether this product should identify as the network's main domain.
	 *
	 * Themes are installed once and updated from Network Admin, so the whole
	 * network uses the main domain. A network-activated plugin does the same.
	 * A plugin activated on individual sites uses each site's own home URL.
	 *
	 * @since 1.1.0
	 *
	 * @param Config $config Product settings.
	 * @return bool
	 */
	public static function uses_network_identity( Config $config ) {
		if ( ! self::is_multisite() ) {
			return false;
		}

		if ( Config::TYPE_THEME === $config->type() ) {
			return true;
		}

		return self::plugin_is_network_active( $config );
	}

	/**
	 * Whether a plugin is active for the whole network.
	 *
	 * Reads active_sitewide_plugins so cron and front-end requests do not
	 * need the plugin admin includes.
	 *
	 * @since 1.1.0
	 *
	 * @param Config $config Product settings.
	 * @return bool
	 */
	public static function plugin_is_network_active( Config $config ) {
		if ( Config::TYPE_PLUGIN !== $config->type() || ! self::is_multisite() ) {
			return false;
		}

		$basename = $config->basename();
		if ( '' === $basename ) {
			return false;
		}

		if ( function_exists( 'is_plugin_active_for_network' ) ) {
			return (bool) is_plugin_active_for_network( $basename );
		}

		if ( ! function_exists( 'get_site_option' ) ) {
			return false;
		}

		$active = get_site_option( 'active_sitewide_plugins', array() );
		if ( ! is_array( $active ) ) {
			return false;
		}

		return isset( $active[ $basename ] );
	}

	/**
	 * Public URL this product should send as site_url.
	 *
	 * The license server counts seats by hostname. Network identity therefore
	 * sends the network home URL so every subsite shares one seat. Per-site
	 * plugin activation sends the current site home URL so each distinct
	 * subdomain is its own seat. Subdirectory paths are ignored by the server.
	 *
	 * @since 1.1.0
	 *
	 * @param Config $config Product settings.
	 * @return string
	 */
	public static function site_url( Config $config ) {
		if ( self::uses_network_identity( $config ) ) {
			$network = self::network_home_url_value();
			if ( '' !== $network ) {
				return $network;
			}
		}

		return self::current_home_url_value();
	}

	/**
	 * Canonical hostname for a site URL, matching the license server rules.
	 *
	 * The host is lowercased. A non-default port is kept. The path is dropped.
	 *
	 * @since 1.1.0
	 *
	 * @param string $site_url Site URL.
	 * @return string Empty when the URL cannot be reduced to a hostname.
	 */
	public static function hostname( $site_url ) {
		if ( ! is_string( $site_url ) || '' === $site_url ) {
			return '';
		}

		$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $site_url ) : parse_url( $site_url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! is_string( $parts['host'] ) ) {
			return '';
		}

		$scheme = isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		if ( 'https' !== $scheme && 'http' !== $scheme ) {
			return '';
		}

		$host = strtolower( rtrim( $parts['host'], '.' ) );
		if ( '' === $host ) {
			return '';
		}

		$port    = isset( $parts['port'] ) ? (int) $parts['port'] : 0;
		$default = 'https' === $scheme ? 443 : 80;
		if ( $port > 0 && $port <= 65535 && $port !== $default ) {
			$host .= ':' . $port;
		}

		return $host;
	}

	/**
	 * Whether a license error applies to one hostname rather than the key.
	 *
	 * On a per-site plugin these must not revoke the network license, because
	 * another subsite may still be within the seat limit.
	 *
	 * @since 1.1.0
	 *
	 * @param string $code License error code.
	 * @return bool
	 */
	public static function is_hostname_error( $code ) {
		return in_array(
			$code,
			array(
				'wppm_license_hostname_disabled',
				'wppm_license_site_limit_reached',
				'wppm_license_hostname_not_registered',
			),
			true
		);
	}

	/**
	 * Network home URL, or an empty string.
	 *
	 * @since 1.1.0
	 *
	 * @return string
	 */
	private static function network_home_url_value() {
		if ( function_exists( 'network_home_url' ) ) {
			$url = network_home_url();
			if ( is_string( $url ) && '' !== $url ) {
				return $url;
			}
		}

		if ( function_exists( 'get_home_url' ) && function_exists( 'get_main_site_id' ) ) {
			$url = get_home_url( get_main_site_id() );
			if ( is_string( $url ) && '' !== $url ) {
				return $url;
			}
		}

		return self::current_home_url_value();
	}

	/**
	 * Current site home URL, falling back to site_url().
	 *
	 * @since 1.1.0
	 *
	 * @return string
	 */
	private static function current_home_url_value() {
		if ( function_exists( 'home_url' ) ) {
			return (string) home_url();
		}

		if ( function_exists( 'site_url' ) ) {
			return (string) site_url();
		}

		return '';
	}
}
