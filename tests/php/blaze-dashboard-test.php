<?php
/**
 * Class Blaze_Dashboard_Test
 *
 * @package BlazeAds\Tests
 */

namespace BlazeAds\Tests;

use BlazeAds\Tests\Framework\BA_Unit_Test_Case;
use BlazeAds\Blaze_Dashboard;
use BlazeAds\Jetpack_Connect_Handler;

/**
 * Blaze Dashboard Test.
 *
 * Tests the Blaze_Dashboard class.
 */
class Blaze_Dashboard_Test extends BA_Unit_Test_Case {

	/**
	 * Ensure the correct action/filters are added on initialize.
	 *
	 * @covers BlazeAds\Blaze_Dashboard::initialize
	 */
	public function test_initialize() {
		( new Blaze_Dashboard() )->initialize();

		// Jetpack Blaze should enqueue admin scripts in the initialization function.
		$this->assertNotFalse( has_action( 'admin_enqueue_scripts' ) );
	}

	/**
	 * Ensure the new admin menu is added in the correct section.
	 *
	 * @covers BlazeAds\Blaze_Dashboard::add_admin_menu
	 */
	public function test_it_adds_admin_menu_correctly() {
		( new Blaze_Dashboard() )->add_admin_menu();

		$menu_url = menu_page_url( 'wp-blaze' );
		$this->assertNotEmpty( $menu_url );
		$this->assertMatchesRegularExpression( '/woocommerce-marketing/', $menu_url );
	}

	/**
	 * Ensure the correct config params are added for the Blaze Dashboard.
	 *
	 * @covers BlazeAds\Blaze_Dashboard::blaze_ads_initial_config_data
	 */
	public function test_plugin_specific_config_state_is_added() {
		$data = ( new Blaze_Dashboard() )->blaze_ads_initial_config_data( array() );
		$this->assertNotEmpty( $data );
		$this->assertTrue( $data['is_blaze_plugin'] );
		$this->assertTrue( $data['is_woo_store'] );
		$this->assertNotEmpty( $data['need_setup'] );
	}

	/**
	 * A failed Connect attempt's error is shown once, as an admin notice, and passed to the dashboard.
	 *
	 * @covers BlazeAds\Blaze_Dashboard::maybe_show_connection_error
	 * @covers BlazeAds\Blaze_Dashboard::render_connection_error_notice
	 */
	public function test_connection_error_is_shown_once() {
		set_transient( Jetpack_Connect_Handler::ERROR_MESSAGE_TRANSIENT, 'Registration failed.', 30 );

		$dashboard = new Blaze_Dashboard();
		$dashboard->maybe_show_connection_error();

		$this->assertFalse( get_transient( Jetpack_Connect_Handler::ERROR_MESSAGE_TRANSIENT ) );
		$this->assertNotFalse( has_action( 'admin_notices', array( $dashboard, 'render_connection_error_notice' ) ) );

		ob_start();
		$dashboard->render_connection_error_notice();
		$notice = ob_get_clean();
		$this->assertStringContainsString( 'notice-error', $notice );
		$this->assertStringContainsString( 'Registration failed.', $notice );

		$data = $dashboard->blaze_ads_initial_config_data( array() );
		$this->assertSame( 'Registration failed.', $data['jetpack_error_message'] );
	}

	/**
	 * Without a failed Connect attempt, no notice is added.
	 *
	 * @covers BlazeAds\Blaze_Dashboard::maybe_show_connection_error
	 */
	public function test_no_connection_error_no_notice() {
		$dashboard = new Blaze_Dashboard();
		$dashboard->maybe_show_connection_error();

		$this->assertFalse( has_action( 'admin_notices', array( $dashboard, 'render_connection_error_notice' ) ) );
		$this->assertFalse( $dashboard->blaze_ads_initial_config_data( array() )['jetpack_error_message'] );
	}

	private function mock_wp_remote_get( $response ) {
		add_filter(
			'pre_http_request',
			function () use ( $response ) {
				return $response;
			}
		);
	}
}
