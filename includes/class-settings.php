<?php
/**
 * Acceso a los ajustes y datos guardados del plugin.
 *
 * @package stockpuente-sync-for-mercado-libre
 */

defined( 'ABSPATH' ) || exit;

class MLWS_Settings {

	const OPTION  = 'mlws_settings';
	const TOKENS  = 'mlws_tokens';
	const ACCOUNT = 'mlws_account';

	/** Sitios de Mercado Libre: id => [nombre, moneda, host de autorización, decimales del precio]. */
	const SITES = array(
		'MCO' => array( 'Colombia', 'COP', 'https://auth.mercadolibre.com.co', 0 ),
		'MLA' => array( 'Argentina', 'ARS', 'https://auth.mercadolibre.com.ar', 2 ),
		'MLM' => array( 'México', 'MXN', 'https://auth.mercadolibre.com.mx', 2 ),
		'MLC' => array( 'Chile', 'CLP', 'https://auth.mercadolibre.cl', 0 ),
		'MPE' => array( 'Perú', 'PEN', 'https://auth.mercadolibre.com.pe', 2 ),
		'MLU' => array( 'Uruguay', 'UYU', 'https://auth.mercadolibre.com.uy', 2 ),
		'MLB' => array( 'Brasil', 'BRL', 'https://auth.mercadolivre.com.br', 2 ),
		'MEC' => array( 'Ecuador', 'USD', 'https://auth.mercadolibre.com.ec', 2 ),
	);

	const DEFAULTS = array(
		'client_id'        => '',
		'client_secret'    => '',
		'site_id'          => 'MCO',
		'listing_type_id'  => 'gold_special',
		'condition'        => 'new',
		'price_markup'     => 0,
		'unmanaged_stock'  => 1,
		'kit_categories'   => array(),
	);

	public static function all() {
		return wp_parse_args( (array) get_option( self::OPTION, array() ), self::DEFAULTS );
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	public static function site() {
		$site = self::get( 'site_id' );
		return array_key_exists( (string) $site, self::SITES ) ? $site : 'MCO';
	}

	public static function currency() {
		return self::SITES[ self::site() ][1];
	}

	public static function price_decimals() {
		return self::SITES[ self::site() ][3];
	}

	public static function auth_host() {
		return self::SITES[ self::site() ][2];
	}

	public static function account() {
		return (array) get_option( self::ACCOUNT, array() );
	}

	/** El vendedor usa el modelo nuevo "User Products". */
	public static function is_user_product_seller() {
		$account = self::account();
		return ! empty( $account['tags'] ) && in_array( 'user_product_seller', (array) $account['tags'], true );
	}
}
