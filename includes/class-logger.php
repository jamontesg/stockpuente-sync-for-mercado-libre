<?php
/**
 * Log en WooCommerce > Estado > Registros (fuente "mercadolibre-sync").
 *
 * @package stockpuente-sync-for-mercado-libre
 */

defined( 'ABSPATH' ) || exit;

class MLWS_Logger {

	public static function log( $message, $level = 'info', $context = array() ) {
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}
		if ( $context ) {
			$message .= ' ' . wp_json_encode( $context );
		}
		wc_get_logger()->log( $level, $message, array( 'source' => 'mercadolibre-sync' ) );
	}

	public static function error( $message, $context = array() ) {
		self::log( $message, 'error', $context );
	}
}
