<?php
/**
 * Highest 1.x.x loader for the Product Manager client updater.
 *
 * Safe to require from more than one theme or plugin on the same site.
 * Each copy returns a callable. That callable queues the product and waits
 * until after_setup_theme so every bundled copy has registered before any
 * V1 class file is loaded. The copy with the highest SemVer 1.x.x version
 * then supplies the shared classes, and every queued product is registered
 * against that winner.
 *
 * wp-sync-updater and wp-build-release replace the development placeholder
 * below with the exact SemVer tag, for example 1.0.0.
 *
 * @package ProductManagerClientUpdater
 * @since   1.0.0
 */

defined( 'ABSPATH' ) || defined( 'PRODUCT_MANAGER_CLIENT_UPDATER_TESTING' ) || exit;

$product_manager_client_updater_v1_version = '0.0.0-wordpress-product-updater';
$product_manager_client_updater_v1_dir     = __DIR__;

if ( ! isset( $GLOBALS['product_manager_client_updater_v1'] ) || ! is_array( $GLOBALS['product_manager_client_updater_v1'] ) ) {
	$GLOBALS['product_manager_client_updater_v1'] = array(
		'candidates' => array(),
		'products'   => array(),
		'booted'     => array(),
		'updaters'   => array(),
		'loaded'     => null,
		'hooked'     => false,
	);
}

if ( ! function_exists( 'product_manager_client_updater_v1_comparable_version' ) ) {
	/**
	 * Normalize a bundled updater version for version_compare().
	 *
	 * The development placeholder is a SemVer pre-release of 0.0.0 so a
	 * stamped 1.x.x copy always wins over an unstamped checkout.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $version Raw version string.
	 * @return string
	 */
	function product_manager_client_updater_v1_comparable_version( $version ) {
		if ( ! is_string( $version ) || '' === $version ) {
			return '0.0.0-dev';
		}

		if ( '0.0.0-' . 'wordpress-product-updater' === $version ) {
			return '0.0.0-dev';
		}

		return $version;
	}
}

if ( ! function_exists( 'product_manager_client_updater_v1_pick_winner' ) ) {
	/**
	 * Pick the registered candidate with the highest comparable version.
	 *
	 * Equal versions keep the candidate that registered first.
	 *
	 * @since 1.0.0
	 *
	 * @return array{version:string,dir:string}|null
	 */
	function product_manager_client_updater_v1_pick_winner() {
		$state = isset( $GLOBALS['product_manager_client_updater_v1'] ) && is_array( $GLOBALS['product_manager_client_updater_v1'] )
			? $GLOBALS['product_manager_client_updater_v1']
			: array();

		$candidates = isset( $state['candidates'] ) && is_array( $state['candidates'] ) ? $state['candidates'] : array();
		$winner     = null;

		foreach ( $candidates as $candidate ) {
			if ( ! is_array( $candidate ) || empty( $candidate['dir'] ) || ! is_string( $candidate['dir'] ) ) {
				continue;
			}

			$version = isset( $candidate['version'] ) && is_string( $candidate['version'] ) ? $candidate['version'] : '';
			$current = array(
				'version' => $version,
				'dir'     => $candidate['dir'],
			);

			if ( null === $winner ) {
				$winner = $current;
				continue;
			}

			$challenger = product_manager_client_updater_v1_comparable_version( $current['version'] );
			$holder     = product_manager_client_updater_v1_comparable_version( $winner['version'] );
			if ( version_compare( $challenger, $holder, '>' ) ) {
				$winner = $current;
			}
		}

		return $winner;
	}
}

if ( ! function_exists( 'product_manager_client_updater_v1_load_classes' ) ) {
	/**
	 * Load V1 class files once from the winning directory.
	 *
	 * @since 1.0.0
	 *
	 * @param string $dir Absolute updater directory.
	 * @return bool
	 */
	function product_manager_client_updater_v1_load_classes( $dir ) {
		if ( class_exists( '\ProductManager\ClientUpdater\V1\Updater', false ) ) {
			return true;
		}

		if ( ! is_string( $dir ) || '' === $dir ) {
			return false;
		}

		$files = array(
			'configuration.php',
			'http-client.php',
			'wordpress-http-client.php',
			'update-cache.php',
			'wordpress-update-cache.php',
			'site-context.php',
			'license-store.php',
			'update-client.php',
			'license-admin.php',
			'updater.php',
		);

		foreach ( $files as $file ) {
			$path = $dir . '/' . $file;
			if ( ! is_readable( $path ) ) {
				return false;
			}
			require_once $path;
		}

		return class_exists( '\ProductManager\ClientUpdater\V1\Updater', false );
	}
}

if ( ! function_exists( 'product_manager_client_updater_v1_boot' ) ) {
	/**
	 * Load the winning V1 copy and register every queued product once.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	function product_manager_client_updater_v1_boot() {
		if ( ! isset( $GLOBALS['product_manager_client_updater_v1'] ) || ! is_array( $GLOBALS['product_manager_client_updater_v1'] ) ) {
			return;
		}

		$state = &$GLOBALS['product_manager_client_updater_v1'];

		if ( empty( $state['loaded'] ) || ! is_array( $state['loaded'] ) ) {
			$winner = product_manager_client_updater_v1_pick_winner();
			if ( null === $winner ) {
				return;
			}

			if ( ! product_manager_client_updater_v1_load_classes( $winner['dir'] ) ) {
				return;
			}

			$state['loaded'] = array(
				'version' => $winner['version'],
				'dir'     => $winner['dir'],
			);
		} elseif ( ! class_exists( '\ProductManager\ClientUpdater\V1\Updater', false ) ) {
			$dir = isset( $state['loaded']['dir'] ) && is_string( $state['loaded']['dir'] ) ? $state['loaded']['dir'] : '';
			if ( ! product_manager_client_updater_v1_load_classes( $dir ) ) {
				return;
			}
		}

		if ( ! class_exists( '\ProductManager\ClientUpdater\V1\Updater', false ) ) {
			return;
		}

		if ( ! isset( $state['products'] ) || ! is_array( $state['products'] ) ) {
			$state['products'] = array();
		}

		if ( ! isset( $state['booted'] ) || ! is_array( $state['booted'] ) ) {
			$state['booted'] = array();
		}

		if ( ! isset( $state['updaters'] ) || ! is_array( $state['updaters'] ) ) {
			$state['updaters'] = array();
		}

		foreach ( $state['products'] as $index => $product ) {
			if ( ! empty( $state['booted'][ $index ] ) ) {
				continue;
			}

			$config = $product;
			if ( is_array( $product ) && isset( $product['config'] ) && is_array( $product['config'] ) ) {
				$config = $product['config'];
			}

			if ( ! is_array( $config ) ) {
				$state['booted'][ $index ] = true;
				continue;
			}

			$updater = new \ProductManager\ClientUpdater\V1\Updater( $config );
			$updater->register();
			$state['updaters'][]       = $updater;
			$state['booted'][ $index ] = true;
		}
	}
}

if ( ! function_exists( 'product_manager_client_updater_v1_register' ) ) {
	/**
	 * Queue one product copy and boot now or on after_setup_theme.
	 *
	 * @since 1.0.0
	 *
	 * @param array  $config  Product updater configuration.
	 * @param string $version Bundled updater version.
	 * @param string $dir     Absolute directory of this copy.
	 * @return void
	 */
	function product_manager_client_updater_v1_register( array $config, $version, $dir ) {
		if ( ! isset( $GLOBALS['product_manager_client_updater_v1'] ) || ! is_array( $GLOBALS['product_manager_client_updater_v1'] ) ) {
			$GLOBALS['product_manager_client_updater_v1'] = array(
				'candidates' => array(),
				'products'   => array(),
				'booted'     => array(),
				'updaters'   => array(),
				'loaded'     => null,
				'hooked'     => false,
			);
		}

		$state = &$GLOBALS['product_manager_client_updater_v1'];

		if ( ! isset( $state['candidates'] ) || ! is_array( $state['candidates'] ) ) {
			$state['candidates'] = array();
		}

		if ( ! isset( $state['products'] ) || ! is_array( $state['products'] ) ) {
			$state['products'] = array();
		}

		if ( is_string( $dir ) && '' !== $dir ) {
			$state['candidates'][ $dir ] = array(
				'version' => is_string( $version ) ? $version : '',
				'dir'     => $dir,
			);
		}

		$state['products'][] = $config;

		$theme_ready = function_exists( 'did_action' ) && did_action( 'after_setup_theme' ) > 0;
		$can_hook    = function_exists( 'add_action' );

		if ( $theme_ready || ! $can_hook ) {
			product_manager_client_updater_v1_boot();
			return;
		}

		if ( empty( $state['hooked'] ) ) {
			add_action( 'after_setup_theme', 'product_manager_client_updater_v1_boot', 1 );
			$state['hooked'] = true;
		}
	}
}

return static function ( array $config ) use ( $product_manager_client_updater_v1_version, $product_manager_client_updater_v1_dir ) {
	product_manager_client_updater_v1_register(
		$config,
		$product_manager_client_updater_v1_version,
		$product_manager_client_updater_v1_dir
	);
};
