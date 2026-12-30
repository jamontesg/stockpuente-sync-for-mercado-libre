<?php
/**
 * Plugin Name:          StockPuente Sync for Mercado Libre
 * Description:          Publica tus productos de WooCommerce en Mercado Libre y sincroniza el stock en ambos sentidos. Gratis y de código abierto.
 * Version:              0.2.12
 * Requires at least:    6.2
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.0
 * License:              GPLv3
 * License URI:          https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:          stockpuente-sync-for-mercado-libre
 *
 * This program is free software: you can redistribute it and/or modify it under
 * the terms of the GNU General Public License version 3 as published by the
 * Free Software Foundation.
 */

defined( 'ABSPATH' ) || exit;

define( 'MLWS_VERSION', '0.2.12' );
define( 'MLWS_FILE', __FILE__ );
define( 'MLWS_DIR', plugin_dir_path( __FILE__ ) );
define( 'MLWS_URL', plugin_dir_url( __FILE__ ) );
define( 'MLWS_DONATE_URL', 'https://paypal.me/jamontes' );

require_once MLWS_DIR . 'includes/class-settings.php';
require_once MLWS_DIR . 'includes/class-logger.php';
require_once MLWS_DIR . 'includes/class-ml-oauth.php';
require_once MLWS_DIR . 'includes/class-ml-api.php';
require_once MLWS_DIR . 'includes/class-product-mapper.php';
require_once MLWS_DIR . 'includes/class-item-status.php';
require_once MLWS_DIR . 'includes/class-sync-queue.php';
require_once MLWS_DIR . 'includes/class-webhook.php';
require_once MLWS_DIR . 'includes/class-linker.php';
require_once MLWS_DIR . 'admin/class-settings-page.php';
require_once MLWS_DIR . 'admin/class-product-metabox.php';
require_once MLWS_DIR . 'admin/class-link-page.php';
require_once MLWS_DIR . 'admin/class-bulk-page.php';

register_activation_hook( __FILE__, array( 'MLWS_OAuth', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'MLWS_OAuth', 'deactivate' ) );

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					$screen = get_current_screen();
					if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) || ! current_user_can( 'activate_plugins' ) ) {
						return;
					}
					echo '<div class="notice notice-error"><p>' . esc_html__( 'StockPuente necesita WooCommerce activo.', 'stockpuente-sync-for-mercado-libre' ) . '</p></div>';
				}
			);
			return;
		}

		MLWS_OAuth::init();
		MLWS_Sync_Queue::init();
		MLWS_Webhook::init();

		if ( is_admin() ) {
			MLWS_Settings_Page::init();
			MLWS_Product_Metabox::init();
			MLWS_Link_Page::init();
			MLWS_Bulk_Page::init();
		}
	}
);

// Enlaces en la lista de plugins: Ajustes y donación por PayPal.
add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( MLWS_Settings_Page::url() ) . '">' . esc_html__( 'Ajustes', 'stockpuente-sync-for-mercado-libre' ) . '</a>' );
		return $links;
	}
);

add_filter(
	'plugin_row_meta',
	function ( $meta, $file ) {
		if ( plugin_basename( __FILE__ ) === $file ) {
			$meta[] = '<a href="' . esc_url( MLWS_DONATE_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Donar con PayPal', 'stockpuente-sync-for-mercado-libre' ) . '</a>';
		}
		return $meta;
	},
	10,
	2
);
