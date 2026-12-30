<?php
/**
 * Cliente HTTP mínimo para la API de Mercado Libre.
 *
 * Devuelve el cuerpo decodificado como array o un WP_Error con el mensaje de ML.
 *
 * @package stockpuente-sync-for-mercado-libre
 */

defined( 'ABSPATH' ) || exit;

class MLWS_API {

	const ROOT = 'https://api.mercadolibre.com';

	public static function get( $path, $query = array(), $auth = true ) {
		return self::request( 'GET', $path, null, $query, $auth );
	}

	public static function post( $path, $body ) {
		return self::request( 'POST', $path, $body );
	}

	public static function put( $path, $body ) {
		return self::request( 'PUT', $path, $body );
	}

	/**
	 * Lee varias publicaciones. Usa /items/bulk (ML retiró /items?ids=) y pide una por
	 * una las que no vengan en la respuesta.
	 *
	 * @param string[] $ids        IDs de publicaciones, máximo 20.
	 * @param string   $attributes Campos separados por comas; debe incluir "id".
	 * @return array|WP_Error [ id => publicación ]. Error solo si no se pudo leer ninguna.
	 */
	public static function items( array $ids, $attributes ) {
		if ( ! $ids ) {
			return array();
		}
		$found    = array();
		$response = self::get(
			'/items/bulk',
			array(
				'ids'        => implode( ',', $ids ),
				'attributes' => 'body.' . str_replace( ',', ',body.', $attributes ),
			)
		);
		if ( is_wp_error( $response ) && ( self::is_retryable( $response ) || 'mlws_api_error' !== $response->get_error_code() ) ) {
			return $response;
		}
		foreach ( is_wp_error( $response ) ? array() : $response as $entry ) {
			$body = is_array( $entry ) && isset( $entry['body'] ) ? (array) $entry['body'] : array();
			$code = (int) ( $entry['status_code'] ?? $entry['code'] ?? 200 );
			if ( 200 === $code && ! empty( $body['id'] ) ) {
				$found[ (string) $body['id'] ] = $body;
			}
		}

		$error = null;
		foreach ( array_diff( $ids, array_keys( $found ) ) as $id ) {
			$item = self::get( '/items/' . rawurlencode( $id ), array( 'attributes' => $attributes ) );
			if ( is_wp_error( $item ) ) {
				$error = $item;
				if ( self::is_retryable( $item ) ) {
					break; // ML no responde o pide bajar el ritmo: no insistir.
				}
			} elseif ( ! empty( $item['id'] ) ) {
				$found[ (string) $item['id'] ] = $item;
			}
		}
		return ! $found && $error ? $error : $found;
	}

	public static function request( $method, $path, $body = null, $query = array(), $auth = true, $retry = true ) {
		$url = self::ROOT . '/' . ltrim( $path, '/' );
		if ( $query ) {
			$url .= '?' . http_build_query( $query );
		}

		$headers = array( 'Accept' => 'application/json' );

		if ( $auth ) {
			$token = MLWS_OAuth::get_access_token();
			if ( is_wp_error( $token ) ) {
				return $token;
			}
			$headers['Authorization'] = 'Bearer ' . $token;
		}

		$args = array(
			'method'  => $method,
			'timeout' => 30,
		);

		if ( null !== $body ) {
			$headers['Content-Type'] = 'application/json';
			$args['body']            = wp_json_encode( $body );
		}
		$args['headers'] = $headers;

		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		// Token rechazado: renovar una vez y reintentar.
		if ( 401 === $code && $auth && $retry ) {
			$refreshed = MLWS_OAuth::refresh( true );
			if ( ! is_wp_error( $refreshed ) ) {
				return self::request( $method, $path, $body, $query, $auth, false );
			}
		}

		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'mlws_api_error', self::error_message( $data, $code ), array( 'status' => $code, 'body' => $data ) );
		}

		return is_array( $data ) ? $data : array();
	}

	/** Junta el mensaje principal de ML con las causas, que es donde viene el detalle útil. */
	private static function error_message( $data, $code ) {
		if ( ! is_array( $data ) ) {
			return 'HTTP ' . $code;
		}
		$message = isset( $data['message'] ) ? $data['message'] : ( isset( $data['error'] ) ? $data['error'] : 'HTTP ' . $code );
		if ( ! empty( $data['cause'] ) && is_array( $data['cause'] ) ) {
			$causes = array();
			foreach ( $data['cause'] as $cause ) {
				if ( is_array( $cause ) && ! empty( $cause['message'] ) ) {
					$causes[] = $cause['message'];
				}
			}
			if ( $causes ) {
				$message .= ': ' . implode( ' | ', $causes );
			}
		}
		return $message;
	}

	/** Errores temporales que vale la pena reintentar más tarde. */
	public static function is_retryable( WP_Error $error ) {
		$data   = $error->get_error_data();
		$status = isset( $data['status'] ) ? (int) $data['status'] : 0;
		$code   = $error->get_error_code();
		if ( in_array( $code, array( 'http_request_failed', 'mlws_refresh_busy' ), true ) ) {
			return true;
		}
		return 'mlws_api_error' === $code && ( 429 === $status || $status >= 500 );
	}
}
