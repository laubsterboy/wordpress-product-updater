<?php
/**
 * Multisite license storage and seat identity.
 *
 * @package WordPressProductUpdater
 */

namespace ProductManager\ClientUpdater\Tests;

use ProductManager\ClientUpdater\V1\Config;
use ProductManager\ClientUpdater\V1\License_Admin;
use ProductManager\ClientUpdater\V1\License_Store;
use ProductManager\ClientUpdater\V1\Site_Context;
use ProductManager\ClientUpdater\V1\Updater;

/**
 * Covers network options, capabilities, and site_url selection.
 */
class Multisite_Test extends Updater_Test_Case {
	/**
	 * Single-site storage stays in the site options table.
	 *
	 * @return void
	 */
	public function test_single_site_saves_a_normal_option() {
		$store = $this->seed_valid_license( $this->plugin_config() );

		$this->assertFalse( Site_Context::is_multisite() );
		$this->assertSame( 'https://customer-site.com', Site_Context::site_url( Config::from_array( $this->plugin_config() ) ) );
		$this->assertArrayHasKey( $store->option_name(), $GLOBALS['infinitum_test_options'] );
		$this->assertArrayNotHasKey( $store->option_name(), $GLOBALS['infinitum_test_site_options'] );
		$this->assertFalse( $GLOBALS['infinitum_test_options'][ $store->option_name() ]['autoload'] );
		$this->assertSame( 'manage_options', Site_Context::license_capability() );
	}

	/**
	 * Multisite storage uses a network option and ignores per-site options.
	 *
	 * @return void
	 */
	public function test_multisite_saves_and_reads_a_network_option() {
		$this->become_multisite( 'https://blog2.network.test', 'https://network.test' );

		$config = $this->plugin_config();
		$store  = new License_Store( Config::from_array( $config ) );
		$store->save_result(
			'network-license-key',
			array(
				'valid'      => true,
				'code'       => 'wppm_license_valid',
				'status'     => 'active',
				'expires_at' => null,
				'message'    => 'License is valid. Updates are enabled.',
				'checked_at' => time(),
			),
			false
		);

		$this->assertArrayHasKey( $store->option_name(), $GLOBALS['infinitum_test_site_options'] );
		$this->assertArrayNotHasKey( $store->option_name(), $GLOBALS['infinitum_test_options'] );
		$this->assertSame( 'network-license-key', $store->key() );

		$GLOBALS['infinitum_test_home_url'] = 'https://blog3.network.test';
		$other                              = new License_Store( Config::from_array( $config ) );
		$this->assertSame( 'network-license-key', $other->key() );

		$store->delete();
		$this->assertNull( $store->read() );
		$this->assertArrayNotHasKey( $store->option_name(), $GLOBALS['infinitum_test_site_options'] );
	}

	/**
	 * A network-activated plugin on a subdomain network identifies as the main domain.
	 *
	 * Update checks can run on a subsite because the plugin is loaded there.
	 * Sending the subsite host would consume extra seats.
	 *
	 * @return void
	 */
	public function test_network_activated_plugin_sends_the_network_home_url() {
		$this->become_multisite( 'https://blog2.network.test', 'https://network.test' );
		$GLOBALS['infinitum_test_network_plugins'] = array( 'my-plugin/my-plugin.php' );

		$config = Config::from_array( $this->plugin_config() );
		$this->assertTrue( Site_Context::plugin_is_network_active( $config ) );
		$this->assertTrue( Site_Context::uses_network_identity( $config ) );
		$this->assertSame( 'https://network.test', Site_Context::site_url( $config ) );

		list( $updater, $http ) = $this->updater_without_environment(
			$this->plugin_config(),
			array(
				'code' => 200,
				'body' => $this->response_json(
					array(
						'slug' => 'my-plugin',
						'type' => 'plugin',
						'name' => 'My Plugin',
					)
				),
			)
		);

		$updater->filter_plugin_updates( new \stdClass() );

		$this->assertCount( 1, $http->requests );
		$this->assertSame( 'https://network.test', $http->requests[0]['payload']['site_url'] );
	}

	/**
	 * A per-site plugin on a subdomain network sends that subsite's home URL.
	 *
	 * @return void
	 */
	public function test_per_site_plugin_sends_the_subsite_home_url() {
		$this->become_multisite( 'https://blog2.network.test', 'https://network.test' );

		$config = Config::from_array( $this->plugin_config() );
		$this->assertFalse( Site_Context::plugin_is_network_active( $config ) );
		$this->assertFalse( Site_Context::uses_network_identity( $config ) );
		$this->assertSame( 'https://blog2.network.test', Site_Context::site_url( $config ) );

		list( $updater, $http ) = $this->updater_without_environment(
			$this->plugin_config(),
			array(
				'code' => 200,
				'body' => $this->response_json(
					array(
						'slug' => 'my-plugin',
						'type' => 'plugin',
						'name' => 'My Plugin',
					)
				),
			)
		);

		$updater->filter_plugin_updates( new \stdClass() );

		$this->assertCount( 1, $http->requests );
		$this->assertSame( 'https://blog2.network.test', $http->requests[0]['payload']['site_url'] );
	}

	/**
	 * A second subdomain validates its own hostname before the update check.
	 *
	 * The license server records a seat on validate, not on check.
	 *
	 * @return void
	 */
	public function test_per_site_plugin_registers_a_second_subdomain() {
		$this->become_multisite( 'https://blog2.network.test', 'https://network.test' );
		$this->seed_valid_license( $this->plugin_config() );

		$GLOBALS['infinitum_test_home_url'] = 'https://blog3.network.test';

		list( $client, $http, $cache, $store ) = $this->client( $this->plugin_config(), null, true );
		$http->responses                       = array(
			array(
				'code' => 200,
				'body' => (string) wp_json_encode(
					array(
						'valid'   => true,
						'code'    => 'wppm_license_valid',
						'message' => 'License is valid. Updates are enabled.',
						'license' => array(
							'status'     => 'active',
							'expires_at' => null,
							'product'    => 'my-plugin',
							'site_limit' => 0,
							'sites_used' => 2,
						),
					)
				),
			),
			array(
				'code' => 200,
				'body' => $this->response_json(
					array(
						'slug' => 'my-plugin',
						'type' => 'plugin',
						'name' => 'My Plugin',
					)
				),
			),
		);

		$package = $client->check(
			$this->environment(
				array(
					'site_url' => 'https://blog3.network.test',
				)
			)
		);

		$this->assertIsArray( $package );
		$this->assertCount( 2, $http->requests );
		$this->assertStringEndsWith( '/licenses/validate', $http->requests[0]['url'] );
		$this->assertSame( 'https://blog3.network.test', $http->requests[0]['payload']['site_url'] );
		$this->assertStringEndsWith( '/updates/check', $http->requests[1]['url'] );
		$this->assertSame( 'https://blog3.network.test', $http->requests[1]['payload']['site_url'] );
		$this->assertTrue( $store->has_host( 'blog3.network.test' ) );
		$this->assertTrue( $store->read()['valid'] );
		unset( $cache );
	}

	/**
	 * Hitting the seat limit on one subdomain does not revoke the network license.
	 *
	 * @return void
	 */
	public function test_per_site_limit_does_not_revoke_the_network_license() {
		$this->become_multisite( 'https://blog3.network.test', 'https://network.test' );

		list( $client, $http, $cache, $store ) = $this->client( $this->plugin_config(), null, false );
		$store->save_result(
			'test-license-key',
			array(
				'valid'      => true,
				'code'       => 'wppm_license_valid',
				'status'     => 'active',
				'checked_at' => time(),
			),
			false
		);
		$store->remember_host( 'blog2.network.test' );

		$http->response = array(
			'code' => 403,
			'body' => (string) wp_json_encode(
				array(
					'code'    => 'wppm_license_site_limit_reached',
					'message' => 'The license site limit has been reached',
					'data'    => array(
						'status' => 403,
						'valid'  => false,
					),
				)
			),
		);

		$this->assertNull(
			$client->check(
				$this->environment(
					array(
						'site_url' => 'https://blog3.network.test',
					)
				)
			)
		);
		$this->assertTrue( $store->read()['valid'] );
		$this->assertFalse( $store->read()['update_error'] );
		$this->assertCount( 1, $http->requests );
		$this->assertStringEndsWith( '/licenses/validate', $http->requests[0]['url'] );
		unset( $cache );
	}

	/**
	 * Subdirectory subsites share the network hostname, including per-site activation.
	 *
	 * @return void
	 */
	public function test_subdirectory_urls_share_one_hostname() {
		$this->become_multisite( 'https://network.test/blog2', 'https://network.test' );

		$plugin = Config::from_array( $this->plugin_config() );
		$this->assertSame( 'https://network.test/blog2', Site_Context::site_url( $plugin ) );
		$this->assertSame( 'network.test', Site_Context::hostname( Site_Context::site_url( $plugin ) ) );
		$this->assertSame( 'network.test', Site_Context::hostname( 'https://network.test' ) );

		$GLOBALS['infinitum_test_network_plugins'] = array( 'my-plugin/my-plugin.php' );
		$this->assertSame( 'https://network.test', Site_Context::site_url( $plugin ) );
	}

	/**
	 * Themes on a network identify as the main domain because they are updated from Network Admin.
	 *
	 * @return void
	 */
	public function test_theme_on_multisite_sends_the_network_home_url() {
		$this->become_multisite( 'https://blog2.network.test', 'https://network.test' );

		$config = Config::from_array( $this->theme_config() );
		$this->assertTrue( Site_Context::uses_network_identity( $config ) );
		$this->assertSame( 'https://network.test', Site_Context::site_url( $config ) );

		list( $updater, $http ) = $this->updater_without_environment(
			$this->theme_config(),
			array(
				'code' => 200,
				'body' => $this->response_json(),
			)
		);

		$updater->filter_theme_updates( new \stdClass() );

		$this->assertCount( 1, $http->requests );
		$this->assertSame( 'https://network.test', $http->requests[0]['payload']['site_url'] );
	}

	/**
	 * Saving a license on a network writes the network option and requires network capability.
	 *
	 * @return void
	 */
	public function test_multisite_form_saves_network_option_and_requires_network_capability() {
		$this->become_multisite( 'https://blog2.network.test', 'https://network.test' );
		$GLOBALS['infinitum_test_network_plugins'] = array( 'my-plugin/my-plugin.php' );

		$config                                = $this->plugin_config(
			array(
				'license_page' => false,
				'hook_prefix'  => 'demo_updater',
			)
		);
		list( $client, $http, $cache, $store ) = $this->client(
			$config,
			array(
				'code' => 200,
				'body' => (string) wp_json_encode(
					array(
						'valid'   => true,
						'code'    => 'wppm_license_valid',
						'message' => 'License is valid. Updates are enabled.',
						'license' => array(
							'status'     => 'active',
							'expires_at' => null,
							'product'    => 'my-plugin',
							'site_limit' => 0,
							'sites_used' => 1,
						),
					)
				),
			),
			false
		);
		unset( $cache );

		$admin = new License_Admin( Config::from_array( $config ), $client, $store );

		$GLOBALS['infinitum_test_caps']['manage_options']         = true;
		$GLOBALS['infinitum_test_caps']['manage_network_options'] = false;
		$_POST = array(
			'_wpnonce'              => wp_create_nonce( 'pmcu_license_plugin_my_plugin_nonce' ),
			'pmcu_license_action'   => 'save',
			'pmcu_license_redirect' => 'https://customer-site.com/wp-admin/options-general.php',
			'pmcu_license_key'      => 'network-license-W9QZ',
		);
		$admin->handle_post();
		$this->assertSame( array(), $http->requests );
		$this->assertNull( $store->read() );

		$GLOBALS['infinitum_test_caps']['manage_network_options'] = true;
		$admin->handle_post();

		$this->assertCount( 1, $http->requests );
		$this->assertSame( 'https://network.test', $http->requests[0]['payload']['site_url'] );
		$this->assertSame( 'network-license-W9QZ', $store->key() );
		$this->assertArrayHasKey( $store->option_name(), $GLOBALS['infinitum_test_site_options'] );
		$this->assertArrayNotHasKey( $store->option_name(), $GLOBALS['infinitum_test_options'] );
		$this->assertStringNotContainsString( 'network-license-W9QZ', (string) wp_json_encode( $http->requests[0]['url'] ) );
	}

	/**
	 * Network Admin registers the Updates screen with manage_network_options.
	 *
	 * @return void
	 */
	public function test_network_admin_menu_uses_network_capability() {
		$this->become_multisite( 'https://network.test', 'https://network.test' );
		$GLOBALS['infinitum_test_network_admin'] = true;

		list( $plugin ) = $this->updater(
			$this->plugin_config(
				array(
					'name' => 'My Plugin',
				)
			),
			null,
			array(),
			false
		);
		$plugin->register();
		do_action( 'network_admin_menu' );

		$network_page = null;
		foreach ( $GLOBALS['infinitum_test_admin_pages'] as $page ) {
			if ( 'settings.php' === $page['parent'] ) {
				$network_page = $page;
			}
		}

		$this->assertIsArray( $network_page );
		$this->assertSame( 'manage_network_options', $network_page['capability'] );
		$this->assertSame( 'pmcu-plugin-my-plugin', $network_page['menu_slug'] );

		$hooks = array_column( $GLOBALS['infinitum_test_hooks'], 1 );
		$this->assertContains( 'network_admin_menu', $hooks );
		$this->assertContains( 'network_admin_notices', $hooks );
	}

	/**
	 * Hostname helper drops the path and default ports.
	 *
	 * @return void
	 */
	public function test_hostname_matches_license_server_rules() {
		$this->assertSame( 'network.test', Site_Context::hostname( 'https://Network.test/blog2' ) );
		$this->assertSame( 'network.test:8888', Site_Context::hostname( 'https://network.test:8888/blog2' ) );
		$this->assertSame( 'network.test', Site_Context::hostname( 'https://network.test:443' ) );
		$this->assertSame( '', Site_Context::hostname( 'ftp://network.test' ) );
	}

	/**
	 * Switch the stand-ins into a multisite network.
	 *
	 * @param string $home_url         Current site home URL.
	 * @param string $network_home_url Main site home URL.
	 * @return void
	 */
	private function become_multisite( $home_url, $network_home_url ) {
		$GLOBALS['infinitum_test_multisite']        = true;
		$GLOBALS['infinitum_test_home_url']         = $home_url;
		$GLOBALS['infinitum_test_site_url']         = $home_url;
		$GLOBALS['infinitum_test_network_home_url'] = $network_home_url;
	}

	/**
	 * Updater that resolves site_url from WordPress instead of a test override.
	 *
	 * @param array<string,mixed>              $config   Configuration.
	 * @param array{code:int,body:string}|null $response Scripted response.
	 * @return array{0:Updater,1:Fake_Http_Client}
	 */
	private function updater_without_environment( array $config, $response ) {
		$http           = new Fake_Http_Client();
		$cache          = new Memory_Update_Cache();
		$http->response = $response;
		$this->seed_valid_license( $config );

		return array( new Updater( $config, $http, $cache ), $http );
	}
}
