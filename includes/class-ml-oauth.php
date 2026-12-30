<?php
/**
 * Conexión OAuth con Mercado Libre y renovación del token.
 *
 * El access_token dura 6 horas y el refresh_token es de un solo uso: cada
 * renovación devuelve uno nuevo, que hay que guardar sí o sí. Por eso la
 * renovación usa un candado para que dos procesos no gasten el mismo token.
 *
 * @package stockpuente-sync-for-mercado-libre
 */

defined( 'ABSPATH' ) || exit;

class MLWS_OAuth {

	const CRON        = 'mlws_refresh_token';
	const LOCK        = 'mlws_refresh_lock';
	const NEEDS_AUTH  = 'mlws_needs_reauth';
	const TOKEN_URL   = 'https://api.mercadolibre.com/oauth/token';

	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'cron_refresh' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'admin_post_mlws_connect', array( __CLASS__, 'start' ) );
		add_action( 'admin_post_mlws_disconnect', array( __CLASS__, 'disconnect' ) );
	}

	public static function activate() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::CRON );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON );
	}

	/** URL que el usuario registra como "URI de redirect" en su app de Mercado Libre. */
	public static function redirect_uri() {
		return rest_url( 'mlws/v1/oauth' );
	}

	public static function register_routes() {
		register_rest_route(
			'mlws/v1',
			'/oauth',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'callback' ),
				'permission_callback' => '__return_true', // La protección es el parámetro "state".
			)
		);
	}

	public static function is_connected() {
		$tokens = get_option( MLWS_Settings::TOKENS );
		return ! empty( $tokens['refresh_token'] );
	}

	/** Paso 1: mandar al vendedor a autorizar la app. */
	public static function start() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'No tienes permiso.', 'stockpuente-sync-for-mercado-libre' ) );
		}
		check_admin_referer( 'mlws_connect' );

		$client_id = MLWS_Settings::get( 'client_id' );
		if ( ! $client_id || ! MLWS_Settings::get( 'client_secret' ) ) {
			self::back( 'missing_credentials' );
		}

		$state = wp_generate_password( 32, false );
		set_transient( 'mlws_state_' . $state, get_current_user_id(), 15 * MINUTE_IN_SECONDS );

		$url = MLWS_Settings::auth_host() . '/authorization?' . http_build_query(
			array(
				'response_type' => 'code',
				'client_id'     => $client_id,
				'redirect_uri'  => self::redirect_uri(),
				'state'         => $state,
			)
		);

		wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect -- dominio externo de ML.
		exit;
	}

	/** Paso 2: Mercado Libre vuelve con un "code" que cambiamos por tokens. */
	public static function callback( WP_REST_Request $request ) {
		$state = sanitize_text_field( (string) $request->get_param( 'state' ) );
		if ( ! $state || false === get_transient( 'mlws_state_' . $state ) ) {
			self::back( 'invalid_state' );
		}
		delete_transient( 'mlws_state_' . $state );

		if ( $request->get_param( 'error' ) ) {
			self::back( 'denied' );
		}

		$result = self::token_request(
			array(
				'grant_type'    => 'authorization_code',
				'code'          => sanitize_text_field( (string) $request->get_param( 'code' ) ),
				'redirect_uri'  => self::redirect_uri(),
			)
		);

		if ( is_wp_error( $result ) ) {
			MLWS_Logger::error( 'Error al conectar: ' . $result->get_error_message() );
			self::back( 'token_error' );
		}

		self::save_tokens( $result );
		delete_option( self::NEEDS_AUTH );

		$me = MLWS_API::get( '/users/me' );
		if ( ! is_wp_error( $me ) ) {
			update_option(
				MLWS_Settings::ACCOUNT,
				array(
					'id'       => isset( $me['id'] ) ? (int) $me['id'] : 0,
					'nickname' => isset( $me['nickname'] ) ? $me['nickname'] : '',
					'site_id'  => isset( $me['site_id'] ) ? $me['site_id'] : '',
					'tags'     => isset( $me['tags'] ) ? (array) $me['tags'] : array(),
				),
				false
			);
			MLWS_Webhook::mark_connected();
		}

		self::back( 'connected' );
	}

	/** Devuelve un access_token válido, renovándolo si está por vencer. */
	public static function get_access_token() {
		$tokens = get_option( MLWS_Settings::TOKENS );
		if ( empty( $tokens['refresh_token'] ) ) {
			return new WP_Error( 'mlws_not_connected', __( 'La tienda no está conectada con Mercado Libre.', 'stockpuente-sync-for-mercado-libre' ) );
		}
		if ( empty( $tokens['access_token'] ) || (int) $tokens['expires_at'] - 300 < time() ) {
			$tokens = self::refresh();
			if ( is_wp_error( $tokens ) ) {
				return $tokens;
			}
		}
		return $tokens['access_token'];
	}

	/**
	 * Renueva el token. Si otro proceso ya lo está renovando, espera a que termine
	 * y usa el resultado, en vez de gastar el refresh_token dos veces.
	 */
	public static function refresh( $force = false ) {
		$old_access = self::read_tokens_fresh()['access_token'] ?? '';

		if ( ! add_option( self::LOCK, time(), '', false ) ) {
			$locked_at = (int) get_option( self::LOCK );
			if ( $locked_at && time() - $locked_at > 60 ) {
				delete_option( self::LOCK ); // Candado huérfano.
				return self::refresh( $force );
			}
			for ( $i = 0; $i < 10; $i++ ) {
				usleep( 500000 );
				$tokens = self::read_tokens_fresh();
				if ( ! empty( $tokens['access_token'] ) && $tokens['access_token'] !== $old_access ) {
					return $tokens;
				}
			}
			return new WP_Error( 'mlws_refresh_busy', __( 'Otra renovación del token está en curso.', 'stockpuente-sync-for-mercado-libre' ) );
		}

		try {
			$tokens = self::read_tokens_fresh();

			// Otro proceso pudo renovarlo justo antes de que tomáramos el candado.
			if ( ! $force && ! empty( $tokens['access_token'] ) && (int) $tokens['expires_at'] - 300 > time() ) {
				return $tokens;
			}
			if ( empty( $tokens['refresh_token'] ) ) {
				return new WP_Error( 'mlws_not_connected', __( 'La tienda no está conectada con Mercado Libre.', 'stockpuente-sync-for-mercado-libre' ) );
			}

			$result = self::token_request(
				array(
					'grant_type'    => 'refresh_token',
					'refresh_token' => $tokens['refresh_token'],
				)
			);

			if ( is_wp_error( $result ) ) {
				$data = $result->get_error_data();
				if ( isset( $data['body']['error'] ) && 'invalid_grant' === $data['body']['error'] ) {
					// El vendedor revocó el acceso o el token ya se usó: hay que reconectar.
					update_option( self::NEEDS_AUTH, 1, false );
					$tokens['access_token'] = '';
					update_option( MLWS_Settings::TOKENS, $tokens, false );
				}
				MLWS_Logger::error( 'No se pudo renovar el token: ' . $result->get_error_message() );
				return $result;
			}

			return self::save_tokens( $result );
		} finally {
			delete_option( self::LOCK );
		}
	}

	public static function cron_refresh() {
		$tokens = get_option( MLWS_Settings::TOKENS );
		if ( ! empty( $tokens['refresh_token'] ) && (int) $tokens['expires_at'] - HOUR_IN_SECONDS < time() ) {
			self::refresh();
		}
	}

	public static function disconnect() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'No tienes permiso.', 'stockpuente-sync-for-mercado-libre' ) );
		}
		check_admin_referer( 'mlws_disconnect' );
		delete_option( MLWS_Settings::TOKENS );
		delete_option( MLWS_Settings::ACCOUNT );
		delete_option( self::NEEDS_AUTH );
		self::back( 'disconnected' );
	}

	private static function token_request( array $params ) {
		$params['client_id']     = MLWS_Settings::get( 'client_id' );
		$params['client_secret'] = MLWS_Settings::get( 'client_secret' );

		$response = wp_remote_post(
			self::TOKEN_URL,
			array(
				'timeout' => 30,
				'headers' => array(
					'Accept'       => 'application/json',
					'Content-Type' => 'application/x-www-form-urlencoded',
				),
				'body'    => $params,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code || empty( $body['access_token'] ) ) {
			$message = isset( $body['message'] ) ? $body['message'] : 'HTTP ' . $code;
			return new WP_Error( 'mlws_token_error', $message, array( 'status' => $code, 'body' => $body ) );
		}

		return $body;
	}

	private static function save_tokens( array $data ) {
		$tokens = array(
			'access_token'  => $data['access_token'],
			'refresh_token' => $data['refresh_token'],
			'expires_at'    => time() + (int) ( $data['expires_in'] ?? 21600 ),
			'user_id'       => isset( $data['user_id'] ) ? (int) $data['user_id'] : 0,
		);
		update_option( MLWS_Settings::TOKENS, $tokens, false );
		return $tokens;
	}

	/** Lee los tokens saltándose la caché, por si otro proceso los cambió. */
	private static function read_tokens_fresh() {
		wp_cache_delete( MLWS_Settings::TOKENS, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return (array) get_option( MLWS_Settings::TOKENS, array() );
	}

	private static function back( $notice ) {
		wp_safe_redirect( add_query_arg( 'mlws_notice', $notice, MLWS_Settings_Page::url() ) );
		exit;
	}
}
