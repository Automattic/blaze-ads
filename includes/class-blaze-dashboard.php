<?php
/**
 * Class Blaze_Dashboard
 *
 * @package Automattic\BlazeAds
 */

namespace BlazeAds;

defined( 'ABSPATH' ) || exit;

use Automattic\Jetpack\Blaze as Jetpack_Blaze;
use Automattic\Jetpack\Blaze\Dashboard as Jetpack_Blaze_Dashboard;
use Automattic\Jetpack\Modules as Jetpack_Modules;
use Automattic\Jetpack\Connection\Manager as Jetpack_Connection_Manager;

/**
 * Its responsibility is to render the customized version of the Blaze Dashboard.
 */
class Blaze_Dashboard {

	/**
	 * The error from the merchant's last failed Connect attempt, shown on this page load.
	 *
	 * @var string|null
	 */
	private $connection_error = null;

	/**
	 * Initializes/configures the Jetpack Blaze module.
	 */
	public function initialize(): void {
		// Configures the additional information we need in the state.
		add_filter( 'jetpack_blaze_dashboard_config_data', array( $this, 'blaze_ads_initial_config_data' ), 10, 1 );
		// Allow disabling of the Jetpack Blaze menu for non-Woo sites, to avoid showing 2 advertising sub menus in the Tools menu.
		add_filter( 'jetpack_blaze_enabled', array( $this, 'should_enable_jetpack_blaze_menu' ), 10, 1 );

		// Add initial actions.
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ), 999 );
		add_action( 'admin_menu', array( $this, 'jetpack_dashboard_redirection' ), 999 );
		add_action(
			'admin_init',
			array( $this, 'jetpack_connect_onboarding' ),
			1000
		); // Run this after dashboard redirect.

		// We initialize the module ony if we are running standalone, or if Jetpack Blaze is enabled inside Jetpack plugin.
		// We don't want to override the user's decision to disable Blaze. We have a specific page that shows how to re-enable it.
		if ( $this->is_blaze_module_active() ) {
			Jetpack_Blaze::init();
		}
	}

	/**
	 * Checks if the Marketing Blaze submenu can be displayed on the site.
	 *
	 * @return bool
	 */
	public function can_display_marketing_menu(): bool {
		return Blaze_Dependency_Service::is_woo_core_active();
	}

	/**
	 * Checks if the Jetpack Blaze menu should be enabled.
	 *
	 * @return bool
	 */
	public function should_enable_jetpack_blaze_menu(): bool {
		return $this->can_display_marketing_menu();
	}

	/**
	 * Adds Blaze entry point to the menu under the Marketing section.
	 */
	public function add_admin_menu(): void {
		$menu_slug              = 'wp-blaze';
		$display_marketing_menu = $this->can_display_marketing_menu();

		$blaze_dashboard = new Jetpack_Blaze_Dashboard( $display_marketing_menu ? 'admin.php' : 'tools.php', $menu_slug, 'woo-blaze' );

		if ( $display_marketing_menu ) {
			$page_suffix = add_submenu_page(
				'woocommerce-marketing',
				esc_attr__( 'Blaze Ads', 'blaze-ads' ),
				__( 'Blaze Ads', 'blaze-ads' ),
				'manage_options',
				$menu_slug,
				array( $blaze_dashboard, 'render' )
			);
		} else {
			$page_suffix = add_submenu_page(
				'tools.php',
				esc_attr__( 'Advertising', 'blaze-ads' ),
				__( 'Advertising', 'blaze-ads' ),
				'manage_options',
				$menu_slug,
				array( $blaze_dashboard, 'render' ),
				1
			);
		}
		add_action( 'load-' . $page_suffix, array( $blaze_dashboard, 'admin_init' ) );
		add_action( 'load-' . $page_suffix, array( $this, 'maybe_show_connection_error' ) );
	}

	/**
	 * Shows the error from a failed Connect attempt as an admin notice on the Blaze Ads page.
	 *
	 * The error is kept for one page load: it is read here, before the dashboard config is built.
	 *
	 * @return void
	 */
	public function maybe_show_connection_error(): void {
		$error_message = get_transient( Jetpack_Connect_Handler::ERROR_MESSAGE_TRANSIENT );

		if ( empty( $error_message ) ) {
			return;
		}

		delete_transient( Jetpack_Connect_Handler::ERROR_MESSAGE_TRANSIENT );
		$this->connection_error = $error_message;

		add_action( 'admin_notices', array( $this, 'render_connection_error_notice' ) );
	}

	/**
	 * Renders the admin notice for a failed Connect attempt.
	 *
	 * @return void
	 */
	public function render_connection_error_notice(): void {
		if ( empty( $this->connection_error ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error is-dismissible"><p>%s</p></div>',
			sprintf(
				/* translators: %s: the error message returned by the WordPress.com connection. */
				esc_html__( 'Your site couldn’t be connected to WordPress.com: %s Please try again.', 'blaze-ads' ),
				esc_html( $this->connection_error )
			)
		);
	}

	/**
	 * Handles the redirection from the Jetpack Blaze dashboard URL to the new Blaze Ads dashboard
	 *
	 * @return void
	 */
	public function jetpack_dashboard_redirection(): void {
		global $pagenow;

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( 'tools.php' === $pagenow && isset( $_GET['page'] ) && 'advertising' === $_GET['page'] ) {
			wp_safe_redirect( admin_url( '/admin.php?page=wp-blaze', 'http' ), 302 );
			exit;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Runs the onboarding logic for Jetpack connect.
	 *
	 * @return void
	 */
	public function jetpack_connect_onboarding(): void {
		$connect_handler = new Jetpack_Connect_Handler();
		$connect_handler->maybe_handle_onboarding();
	}

	/**
	 * Sets the initial config data needed by the Blaze Ads dashboard.
	 *
	 * @param array $data Initial state for the Blaze Dashboard app.
	 *
	 * @return array
	 */
	public function blaze_ads_initial_config_data( array $data ): array {
		$setup_reason = $this->check_setup_plugin_status();

		$data['is_blaze_plugin']       = true;
		$data['dashboard_path_prefix'] = '/wp-blaze';
		$data['is_woo_store']          = Blaze_Dependency_Service::is_woo_core_active();
		$data['need_setup']            = $setup_reason ?? false;

		if ( 'disconnected' === $setup_reason ) {
			$data['connect_url'] = $this->get_connect_url();

			$data['jetpack_error_message'] = $this->connection_error ?? false;
		}

		// Add additional options to the site's information.
		if ( ! empty( $data['initial_state'] ) && ! empty( $data['initial_state']['sites'] ) && ! empty( $data['initial_state']['sites']['items'] ) ) {
			foreach ( $data['initial_state']['sites']['items'] as $key => $site ) {
				$options = $site['options'] ?? array();

				$options['blaze_ads_version'] = BLAZE_ADS_VERSION_NUMBER;

				$data['initial_state']['sites']['items'][ $key ]['options'] = $options;
			}
		}

		return $data;
	}

	/**
	 * Checks the status of the plugin setup
	 *
	 * @return string Setup reason. NULL if no setup is required.
	 */
	public function check_setup_plugin_status(): ?string {
		$connection = new Jetpack_Connection_Manager();
		$site_id    = Jetpack_Connection_Manager::get_site_id();

		$setup_reason = null;

		if ( ! $connection->is_connected() || ! $connection->is_user_connected() ) {
			$setup_reason = 'disconnected';
		} elseif ( ! $this->is_blaze_module_active() ) {
			$setup_reason = 'blaze_disabled';
		} elseif ( '-1' === get_option( 'blog_public' ) || (
				( function_exists( 'site_is_coming_soon' ) && \site_is_coming_soon() )
				|| get_option( 'wpcom_public_coming_soon' )
			)
		) {
			$setup_reason = 'site_private_or_coming_soon';
		} elseif ( is_numeric( $site_id ) && ! Jetpack_Blaze::site_supports_blaze( $site_id ) ) {
			$setup_reason = 'site_ineligible';
		}

		return $setup_reason;
	}

	/**
	 * Returns if the Jetpack Blaze module is active in the site.
	 *
	 * @return bool Jetpack Blaze module status
	 */
	public function is_blaze_module_active(): bool {
		return ! class_exists( 'Jetpack' ) || ( new Jetpack_Modules() )->is_active( 'blaze' );
	}


	/**
	 * Returns the Jetpack connect URL.
	 * In reality this is just to trigger a page reload that re-reruns the onboarding logic and this could have been a window.reload on client
	 * this method simply makes sure the server controls the url that handles the connect redirect for easy change without needing to update the client.
	 *
	 * @param string $blazeads_connect_from Optional. A page ID representing where the user should be returned to after connecting. Default is '1' - redirects back to the overview page.
	 *
	 * @return string Jetpack connect url.
	 */
	public function get_connect_url( string $blazeads_connect_from = '1' ): string {
		$admin_page = Blaze_Dependency_Service::is_woo_core_active() ? 'admin.php?page=wp-blaze' : 'tools.php?page=wp-blaze';
		$url        = add_query_arg(
			array( 'blaze-ads-connect' => $blazeads_connect_from ),
			admin_url( $admin_page )
		);

		return html_entity_decode( wp_nonce_url( $url, 'blaze-ads-connect' ), ENT_COMPAT );
	}
}
