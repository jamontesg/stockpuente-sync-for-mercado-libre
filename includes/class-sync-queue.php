<?php
/**
 * Sincronización de Woo hacia Mercado Libre, en segundo plano con Action Scheduler.
 *
 * Guardar un producto solo encola el trabajo; la llamada a la API se hace después,
 * así el editor no espera a ML y los errores temporales se pueden reintentar.
 *
 * @package stockpuente-sync-for-mercado-libre
 */

defined( 'ABSPATH' ) || exit;

class MLWS_Sync_Queue {

	const HOOK        = 'mlws_sync_product';
	const GROUP       = 'mercadolibre-sync';
	const MAX_RETRIES = 5;

	/** true mientras aplicamos cambios que vienen de ML, para no devolverlos (bucle). */
	public static $from_ml = false;

	public static function init() {
		add_action( 'woocommerce_new_product', array( __CLASS__, 'on_product_change' ), 20 );
		add_action( 'woocommerce_update_product', array( __CLASS__, 'on_product_change' ), 20 );
		add_action( 'woocommerce_product_set_stock', array( __CLASS__, 'on_stock_change' ), 20 );
		add_action( self::HOOK, array( __CLASS__, 'run' ), 10, 1 );
	}

	public static function on_stock_change( $product ) {
		if ( $product instanceof WC_Product ) {
			self::on_product_change( $product->get_id() );
		}
	}

	public static function on_product_change( $product_id ) {
		if ( self::$from_ml || 'yes' !== get_post_meta( $product_id, '_mlws_enabled', true ) ) {
			return;
		}
		self::enqueue( $product_id );
	}

	public static function enqueue( $product_id, $delay = 0 ) {
		$args = array( (int) $product_id );
		if ( as_has_scheduled_action( self::HOOK, $args, self::GROUP ) ) {
			return; // Ya está en cola: se sincronizará con los datos más recientes.
		}
		as_schedule_single_action( time() + $delay, self::HOOK, $args, self::GROUP );
	}

	/** Quita de la cola lo pendiente de un producto. */
	public static function cancel( $product_id ) {
		as_unschedule_all_actions( self::HOOK, array( (int) $product_id ), self::GROUP );
		delete_post_meta( $product_id, '_mlws_retries' );
	}

	/** Callback de Action Scheduler. */
	public static function run( $product_id ) {
		// Pudo desmarcarse o desvincularse después de entrar en la cola.
		if ( 'yes' !== get_post_meta( $product_id, '_mlws_enabled', true ) ) {
			return;
		}
		$result = self::sync( $product_id );

		if ( is_wp_error( $result ) && MLWS_API::is_retryable( $result ) ) {
			$tries = (int) get_post_meta( $product_id, '_mlws_retries', true ) + 1;
			if ( $tries <= self::MAX_RETRIES ) {
				update_post_meta( $product_id, '_mlws_retries', $tries );
				self::enqueue( $product_id, 60 * $tries * $tries ); // 1, 4, 9, 16, 25 minutos.
				return;
			}
		}
		delete_post_meta( $product_id, '_mlws_retries' );
	}

	/**
	 * Crea o actualiza la publicación en ML.
	 *
	 * @param int  $product_id ID del producto.
	 * @param bool $force      Enviar aunque el hash diga que no cambió nada.
	 * @return true|WP_Error
	 */
	public static function sync( $product_id, $force = false ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return new WP_Error( 'mlws_no_product', 'Producto no encontrado.' );
		}

		if ( ! $product->is_type( 'simple' ) ) {
			return self::fail( $product, new WP_Error( 'mlws_unsupported', __( 'Por ahora solo se sincronizan productos simples.', 'stockpuente-sync-for-mercado-libre' ) ) );
		}

		$item_id = (string) $product->get_meta( '_mlws_item_id' );
		$result  = $item_id ? self::update( $product, $item_id, $force ) : self::create( $product );

		if ( is_wp_error( $result ) ) {
			return self::fail( $product, $result );
		}

		$product->delete_meta_data( '_mlws_last_error' );
		$product->update_meta_data( '_mlws_last_sync', time() );
		$product->update_meta_data( '_mlws_hash', MLWS_Product_Mapper::sync_hash( $product ) );
		$product->update_meta_data( '_mlws_pictures_hash', MLWS_Product_Mapper::pictures_hash( $product ) );
		self::save_meta_quietly( $product );

		return true;
	}

	private static function create( WC_Product $product ) {
		if ( 'publish' !== $product->get_status() ) {
			return true; // Se publicará en ML cuando se publique en Woo.
		}

		$missing = MLWS_Product_Mapper::missing_fields( $product );
		if ( $missing ) {
			/* translators: %s: lista de campos que faltan */
			return new WP_Error( 'mlws_missing', sprintf( __( 'Para publicar falta: %s.', 'stockpuente-sync-for-mercado-libre' ), implode( ', ', $missing ) ) );
		}

		// Si ya hay una publicación con este SKU, no se crea otra: hay que vincularla.
		$existing = MLWS_Linker::find_listing_by_sku( $product->get_sku() );
		if ( $existing ) {
			return new WP_Error(
				'mlws_duplicate',
				/* translators: %s: ID de la publicación en Mercado Libre */
				sprintf( __( 'Ya existe la publicación %s con este SKU. Vincúlala en WooCommerce > Vincular con ML en vez de crear otra.', 'stockpuente-sync-for-mercado-libre' ), $existing )
			);
		}

		$payload = MLWS_Product_Mapper::create_payload( $product );
		$item    = MLWS_API::post( '/items', $payload );
		if ( is_wp_error( $item ) ) {
			// Para diagnosticar: lo que se envió y la respuesta completa de ML.
			$data = $item->get_error_data();
			MLWS_Logger::error(
				sprintf( 'Mercado Libre rechazó la publicación del producto %d.', $product->get_id() ),
				array(
					'enviado'   => $payload,
					'respuesta' => isset( $data['body'] ) ? $data['body'] : null,
				)
			);
			return $item;
		}

		$product->update_meta_data( '_mlws_item_id', $item['id'] );
		$product->update_meta_data( '_mlws_permalink', isset( $item['permalink'] ) ? $item['permalink'] : '' );
		$product->update_meta_data( '_mlws_status', isset( $item['status'] ) ? $item['status'] : '' );
		self::save_meta_quietly( $product );

		$description = MLWS_Product_Mapper::description( $product );
		if ( $description ) {
			$desc = MLWS_API::post( '/items/' . $item['id'] . '/description', array( 'plain_text' => $description ) );
			if ( is_wp_error( $desc ) ) {
				// La publicación ya existe; solo avisamos.
				MLWS_Logger::error( 'Publicado sin descripción ' . $item['id'] . ': ' . $desc->get_error_message() );
			}
		}

		MLWS_Logger::log( sprintf( 'Producto %d publicado como %s', $product->get_id(), $item['id'] ) );
		return true;
	}

	private static function update( WC_Product $product, $item_id, $force ) {
		if ( ! $force && MLWS_Product_Mapper::sync_hash( $product ) === $product->get_meta( '_mlws_hash' ) ) {
			return true; // Nada que enviar.
		}

		$item = MLWS_API::put( '/items/' . rawurlencode( $item_id ), MLWS_Product_Mapper::update_payload( $product ) );
		if ( is_wp_error( $item ) ) {
			return $item;
		}

		if ( isset( $item['status'] ) ) {
			$product->update_meta_data( '_mlws_status', $item['status'] );
		}
		return true;
	}

	private static function fail( WC_Product $product, WP_Error $error ) {
		$product->update_meta_data( '_mlws_last_error', $error->get_error_message() );
		self::save_meta_quietly( $product );
		MLWS_Logger::error( sprintf( 'Producto %d: %s', $product->get_id(), $error->get_error_message() ) );
		return $error;
	}

	/** Guarda metadatos sin volver a disparar la sincronización. */
	private static function save_meta_quietly( WC_Product $product ) {
		$previous      = self::$from_ml;
		self::$from_ml = true;
		$product->save_meta_data();
		self::$from_ml = $previous;
	}
}
