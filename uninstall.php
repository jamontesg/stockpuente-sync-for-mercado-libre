<?php
/**
 * Borra los ajustes y tokens al desinstalar. Los metadatos de los productos se
 * conservan para no perder el vínculo con las publicaciones si se reinstala.
 *
 * @package stockpuente-sync-for-mercado-libre
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

foreach ( array( 'mlws_settings', 'mlws_tokens', 'mlws_account', 'mlws_needs_reauth', 'mlws_refresh_lock', 'mlws_processed_orders', 'mlws_webhook_key', 'mlws_connected_since' ) as $mlws_option ) {
	delete_option( $mlws_option );
}

delete_metadata( 'user', 0, 'mlws_bulk_filters', '', true );

wp_clear_scheduled_hook( 'mlws_refresh_token' );

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( '', array(), 'mercadolibre-sync' );
}
