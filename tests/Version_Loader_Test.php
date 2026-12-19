<?php
/**
 * Highest 1.x.x bootstrap loader.
 *
 * @package WordPressProductUpdater
 */

namespace ProductManager\ClientUpdater\Tests;

use ProductManager\ClientUpdater\V1\Updater;

/**
 * Covers version selection, multi-product boot, and late registration.
 */
class Version_Loader_Test extends Updater_Test_Case {
	/**
	 * Temporary updater copies created by a test.
	 *
	 * @var string[]
	 */
	private $copies = array();

	/**
	 * Remove temporary updater copies.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ( $this->copies as $dir ) {
			$this->remove_directory( $dir );
		}

		$this->copies = array();

		parent::tearDown();
	}

	/**
	 * An older copy that registers first still loses to a newer copy.
	 *
	 * @return void
	 */
	public function test_newer_version_wins_when_older_registers_first() {
		$older = $this->copy_updater( '1.0.0' );
		$newer = $this->copy_updater( '1.3.0' );

		$register_older = require $older . '/bootstrap.php';
		$register_newer = require $newer . '/bootstrap.php';

		$register_older( $this->plugin_config() );
		$register_newer( $this->theme_config() );

		$this->assertNull( $this->loader_state()['loaded'] );

		do_action( 'after_setup_theme' );

		$state = $this->loader_state();
		$this->assertSame( '1.3.0', $state['loaded']['version'] );
		$this->assertSame( $newer, $state['loaded']['dir'] );
	}

	/**
	 * A newer copy that registers first still wins when an older copy follows.
	 *
	 * @return void
	 */
	public function test_newer_version_wins_when_newer_registers_first() {
		$newer = $this->copy_updater( '1.3.0' );
		$older = $this->copy_updater( '1.0.0' );

		$register_newer = require $newer . '/bootstrap.php';
		$register_older = require $older . '/bootstrap.php';

		$register_newer( $this->theme_config() );
		$register_older( $this->plugin_config() );

		do_action( 'after_setup_theme' );

		$state = $this->loader_state();
		$this->assertSame( '1.3.0', $state['loaded']['version'] );
		$this->assertSame( $newer, $state['loaded']['dir'] );
	}

	/**
	 * A stable 1.2.0 copy wins over 1.2.0-beta.1.
	 *
	 * @return void
	 */
	public function test_stable_version_wins_over_prerelease() {
		$beta   = $this->copy_updater( '1.2.0-beta.1' );
		$stable = $this->copy_updater( '1.2.0' );

		$register_beta   = require $beta . '/bootstrap.php';
		$register_stable = require $stable . '/bootstrap.php';

		$register_beta( $this->plugin_config() );
		$register_stable( $this->theme_config() );

		do_action( 'after_setup_theme' );

		$state = $this->loader_state();
		$this->assertSame( '1.2.0', $state['loaded']['version'] );
		$this->assertSame( $stable, $state['loaded']['dir'] );
	}

	/**
	 * A plugin and a theme both boot against the winning updater copy.
	 *
	 * @return void
	 */
	public function test_multiple_products_share_the_winning_version() {
		$plugin_dir = $this->copy_updater( '1.0.0' );
		$theme_dir  = $this->copy_updater( '1.3.0' );

		$register_plugin = require $plugin_dir . '/bootstrap.php';
		$register_theme  = require $theme_dir . '/bootstrap.php';

		$register_plugin(
			$this->plugin_config(
				array(
					'server_url' => 'https://store.example.com/wp-json/product-manager/v1',
				)
			)
		);
		$register_theme(
			$this->theme_config(
				array(
					'server_url' => 'https://store.example.com/wp-json/product-manager/v1',
				)
			)
		);

		do_action( 'after_setup_theme' );

		$state = $this->loader_state();
		$this->assertSame( '1.3.0', $state['loaded']['version'] );
		$this->assertSame( $theme_dir, $state['loaded']['dir'] );
		$this->assertCount( 2, $state['products'] );
		$this->assertCount( 2, $state['updaters'] );
		$this->assertContainsOnlyInstancesOf( Updater::class, $state['updaters'] );
		$this->assertNotSame( $state['updaters'][0], $state['updaters'][1] );

		$hooks = array_column( $GLOBALS['infinitum_test_hooks'], 1 );
		$this->assertSame( 1, count( array_keys( $hooks, 'update_plugins_store.example.com', true ) ) );
		$this->assertSame( 1, count( array_keys( $hooks, 'update_themes_store.example.com', true ) ) );
		$this->assertSame( 2, count( array_keys( $hooks, 'http_request_args', true ) ) );
	}

	/**
	 * A product that registers after after_setup_theme still boots cleanly.
	 *
	 * @return void
	 */
	public function test_late_registration_after_theme_setup_boots_immediately() {
		$first = $this->copy_updater( '1.1.0' );
		$late  = $this->copy_updater( '1.0.0' );

		$register_first = require $first . '/bootstrap.php';
		$register_first( $this->plugin_config() );

		do_action( 'after_setup_theme' );

		$state = $this->loader_state();
		$this->assertCount( 1, $state['updaters'] );
		$this->assertSame( '1.1.0', $state['loaded']['version'] );

		$register_late = require $late . '/bootstrap.php';
		$register_late( $this->theme_config() );

		$state = $this->loader_state();
		$this->assertCount( 2, $state['products'] );
		$this->assertCount( 2, $state['updaters'] );
		$this->assertSame( '1.1.0', $state['loaded']['version'] );
		$this->assertContainsOnlyInstancesOf( Updater::class, $state['updaters'] );
	}

	/**
	 * Requiring the same bootstrap twice does not redeclare loader functions.
	 *
	 * @return void
	 */
	public function test_bootstrap_can_be_required_twice_from_two_directories() {
		$first  = $this->copy_updater( '1.0.0' );
		$second = $this->copy_updater( '1.0.1' );

		$one   = require $first . '/bootstrap.php';
		$again = require $first . '/bootstrap.php';
		$two   = require $second . '/bootstrap.php';

		$this->assertIsCallable( $one );
		$this->assertIsCallable( $again );
		$this->assertIsCallable( $two );

		$one( $this->plugin_config() );
		$again(
			$this->plugin_config(
				array(
					'slug'     => 'other-plugin',
					'basename' => 'other-plugin/other-plugin.php',
				)
			)
		);
		$two( $this->theme_config() );

		do_action( 'after_setup_theme' );

		$state = $this->loader_state();
		$this->assertCount( 2, $state['candidates'] );
		$this->assertSame( '1.0.1', $state['loaded']['version'] );
		$this->assertCount( 3, $state['updaters'] );
	}

	/**
	 * The development placeholder compares as 0.0.0-dev and loses to 1.0.0.
	 *
	 * @return void
	 */
	public function test_development_placeholder_loses_to_stamped_release() {
		$dev     = $this->copy_updater( '0.0.0-wordpress-product-updater' );
		$release = $this->copy_updater( '1.0.0' );

		$register_dev     = require $dev . '/bootstrap.php';
		$register_release = require $release . '/bootstrap.php';

		$register_dev( $this->plugin_config() );
		$register_release( $this->theme_config() );

		do_action( 'after_setup_theme' );

		$state = $this->loader_state();
		$this->assertSame( '1.0.0', $state['loaded']['version'] );
		$this->assertSame( $release, $state['loaded']['dir'] );
		$this->assertSame( '0.0.0-dev', product_manager_client_updater_v1_comparable_version( '0.0.0-wordpress-product-updater' ) );
	}

	/**
	 * Classes load from the winning directory when they are not already defined.
	 *
	 * @return void
	 */
	public function test_classes_load_from_the_winning_directory() {
		$older = $this->copy_updater( '1.0.0' );
		$newer = $this->copy_updater( '1.3.0' );
		file_put_contents( $newer . '/winner-marker.php', "<?php\ndefine( 'PMCU_TEST_WINNER_DIR', " . var_export( $newer, true ) . " );\n" );

		$script = $this->write_loader_script( $older, $newer );
		$php    = PHP_BINARY;
		$cmd    = escapeshellarg( $php ) . ' ' . escapeshellarg( $script );
		$output = array();
		$code   = 0;
		exec( $cmd . ' 2>&1', $output, $code );

		$this->assertSame( 0, $code, implode( "\n", $output ) );
		$this->assertSame( '1.3.0|' . $newer, implode( "\n", $output ) );
	}

	/**
	 * Current loader global, or an empty shape.
	 *
	 * @return array<string,mixed>
	 */
	private function loader_state() {
		$state = isset( $GLOBALS['product_manager_client_updater_v1'] ) && is_array( $GLOBALS['product_manager_client_updater_v1'] )
			? $GLOBALS['product_manager_client_updater_v1']
			: array();

		return array_merge(
			array(
				'candidates' => array(),
				'products'   => array(),
				'booted'     => array(),
				'updaters'   => array(),
				'loaded'     => null,
				'hooked'     => false,
			),
			$state
		);
	}

	/**
	 * Copy the updater payload and stamp a version into bootstrap.php.
	 *
	 * @param string $version Version literal to write.
	 * @return string Absolute directory of the copy.
	 */
	private function copy_updater( $version ) {
		$source = dirname( __DIR__ ) . '/updater';
		$dir    = sys_get_temp_dir() . '/pmcu-loader-' . uniqid( '', true );
		mkdir( $dir, 0777, true );

		$files = glob( $source . '/*.php' );
		$this->assertIsArray( $files );
		foreach ( $files as $file ) {
			copy( $file, $dir . '/' . basename( $file ) );
		}

		$bootstrap = file_get_contents( $dir . '/bootstrap.php' );
		$this->assertIsString( $bootstrap );
		$stamped = str_replace( "'0.0.0-wordpress-product-updater'", "'" . $version . "'", $bootstrap );
		if ( '0.0.0-wordpress-product-updater' !== $version ) {
			$this->assertNotSame( $bootstrap, $stamped );
		}
		file_put_contents( $dir . '/bootstrap.php', $stamped );

		$this->copies[] = $dir;

		return $dir;
	}

	/**
	 * Write a standalone script that boots two copies without preloaded classes.
	 *
	 * @param string $older Older updater directory.
	 * @param string $newer Newer updater directory.
	 * @return string Script path.
	 */
	private function write_loader_script( $older, $newer ) {
		$script = sys_get_temp_dir() . '/pmcu-loader-script-' . uniqid( '', true ) . '.php';
		$stubs  = __DIR__ . '/stubs.php';
		$code   = <<<PHP
<?php
define( 'PRODUCT_MANAGER_CLIENT_UPDATER_TESTING', true );
require {$this->export_path( $stubs )};
\$older = require {$this->export_path( $older . '/bootstrap.php' )};
\$newer = require {$this->export_path( $newer . '/bootstrap.php' )};
\$older( array( 'type' => 'plugin', 'slug' => 'my-plugin', 'basename' => 'my-plugin/my-plugin.php', 'version' => '1.0.0', 'server_url' => 'https://store.example.com/wp-json/product-manager/v1' ) );
\$newer( array( 'type' => 'theme', 'slug' => 'infinitum', 'version' => '1.0.0', 'server_url' => 'https://store.example.com/wp-json/product-manager/v1' ) );
do_action( 'after_setup_theme' );
\$loaded = \$GLOBALS['product_manager_client_updater_v1']['loaded'];
if ( ! class_exists( '\\\\ProductManager\\\\ClientUpdater\\\\V1\\\\Updater', false ) ) {
	fwrite( STDERR, "classes not loaded\\n" );
	exit( 1 );
}
require {$this->export_path( $newer . '/winner-marker.php' )};
if ( ! defined( 'PMCU_TEST_WINNER_DIR' ) || PMCU_TEST_WINNER_DIR !== \$loaded['dir'] ) {
	fwrite( STDERR, "winner dir mismatch\\n" );
	exit( 1 );
}
echo \$loaded['version'] . '|' . \$loaded['dir'];
PHP;
		file_put_contents( $script, $code );
		$this->copies[] = $script;

		return $script;
	}

	/**
	 * Export a path as a PHP string literal.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private function export_path( $path ) {
		return var_export( $path, true );
	}

	/**
	 * Delete a file or directory created by a test.
	 *
	 * @param string $path Path.
	 * @return void
	 */
	private function remove_directory( $path ) {
		if ( is_file( $path ) ) {
			unlink( $path );
			return;
		}

		if ( ! is_dir( $path ) ) {
			return;
		}

		$files = glob( $path . '/*' );
		if ( is_array( $files ) ) {
			foreach ( $files as $file ) {
				$this->remove_directory( $file );
			}
		}

		rmdir( $path );
	}
}
