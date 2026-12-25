<?php
/**
 * Notificaciones de Mercado Libre (ventas y cambios de publicaciones).
 *
 * ML espera una respuesta 200 rápida, así que el endpoint solo encola el trabajo.
 * No confiamos en el contenido de la notificación: con el ID que trae volvemos a
 * pedir el recurso a la API con nuestro token.
 *
 * @package stockpuente-sync-for-mercado-libre
 */

defined( 'ABSPATH' ) || exit;

class MLWS_Webhook {

	const ORDER_HOOK = 'mlws_process_order';
	const ITEM_HOOK  = 'mlws_refresh_item';
	const ORDERS_LOG = 'mlws_processed_orders';
	const MAX_LOG    = 1000;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( self::ORDER_HOOK, array( __CLASS__, 'process_order' ), 10, 1 );
		add_action( self::ITEM_HOOK, array( __CLASS__, 'refresh_item' ), 10, 1 );
	}

	/** URL que el usuario registra como "URL de notificaciones" en su app de ML. */
	public static function url() {
		return rest_url( 'mlws/v1/notifications' );
	}

	public static function register_routes() {
		register_rest_route(
			'mlws/v1',
			'/notifications',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public static function handle( WP_REST_Request $request ) {
		$data     = (array) $request->get_json_params();
		$topic    = isset( $data['topic'] ) ? (string) $data['topic'] : '';
		$resource = isset( $data['resource'] ) ? (string) $data['resource'] : '';
		$account  = MLWS_Settings::account();

		$same_user = ! empty( $account['id'] ) && isset( $data['user_id'] ) && (int) $data['user_id'] === (int) $account['id'];
		$same_app  = isset( $data['application_id'] ) && (string) $data['application_id'] === (string) MLWS_Settings::get( 'client_id' );

		// Siempre 200: si respondemos error, ML reintenta y termina desactivando el tópico.
		if ( ! $same_user || ! $same_app ) {
			return rest_ensure_response( array( 'ignored' => true ) );
		}

		if ( in_array( $topic, array( 'orders_v2', 'orders' ), true ) && preg_match( '#^/orders/(\d+)$#', $resource, $m ) ) {
			self::enqueue( self::ORDER_HOOK, $m[1] );
		} elseif ( 'items' === $topic && preg_match( '#^/items/([A-Z]{3}\d+)$#', $resource, $m ) ) {
			self::enqueue( self::ITEM_HOOK, $m[1] );
		}

		return rest_ensure_response( array( 'ok' => true ) );
	}

	private static function enqueue( $hook, $id ) {
		$args = array( (string) $id );
		if ( ! as_has_scheduled_action( $hook, $args, MLWS_Sync_Queue::GROUP ) ) {
			as_enqueue_async_action( $hook, $args, MLWS_Sync_Queue::GROUP );
		}
	}

	/**
	 * Descuenta el stock en Woo cuando se paga una orden en ML y lo devuelve si se cancela.
	 * Se guarda qué órdenes ya se procesaron porque ML notifica varias veces la misma.
	 */
	public static function process_order( $order_id ) {
		$order = MLWS_API::get( '/orders/' . rawurlencode( $order_id ) );
		if ( is_wp_error( $order ) ) {
			if ( MLWS_API::is_retryable( $order ) ) {
				as_schedule_single_action( time() + 300, self::ORDER_HOOK, array( (string) $order_id ), MLWS_Sync_Queue::GROUP );
			}
			MLWS_Logger::error( 'No se pudo leer la orden ' . $order_id . ': ' . $order->get_error_message() );
			return;
		}

		$log    = (array) get_option( self::ORDERS_LOG, array() );
		$state  = isset( $log[ $order_id ] ) ? $log[ $order_id ] : '';
		$status = isset( $order['status'] ) ? $order['status'] : '';

		if ( 'paid' === $status && '' === $state ) {
			$action = 'decrease';
			$log[ $order_id ] = 'deducted';
		} elseif ( 'cancelled' === $status && 'deducted' === $state ) {
			$action = 'increase';
			$log[ $order_id ] = 'restored';
		} else {
			return;
		}

		// Guardamos antes de tocar el stock para que un reintento no lo descuente dos veces.
		if ( count( $log ) > self::MAX_LOG ) {
			$log = array_slice( $log, -self::MAX_LOG, null, true );
		}
		update_option( self::ORDERS_LOG, $log, false );

		foreach ( (array) $order['order_items'] as $line ) {
			$item_id  = isset( $line['item']['id'] ) ? $line['item']['id'] : '';
			$quantity = isset( $line['quantity'] ) ? (int) $line['quantity'] : 0;
			$product  = $item_id ? self::find_product( $item_id ) : null;

			if ( ! $product || ! $product->managing_stock() || $quantity < 1 ) {
				continue;
			}

			MLWS_Sync_Queue::$from_ml = true;
			$new_stock = wc_update_product_stock( $product, $quantity, $action );
			MLWS_Sync_Queue::$from_ml = false;

			// ML ya tiene este stock: actualizamos el hash para no reenviarlo.
			$product = wc_get_product( $product->get_id() );
			$product->update_meta_data( '_mlws_hash', MLWS_Product_Mapper::sync_hash( $product ) );
			$product->save_meta_data();

			MLWS_Logger::log( sprintf( 'Orden ML %s: stock de producto %d %s en %d (ahora %s)', $order_id, $product->get_id(), 'decrease' === $action ? 'bajó' : 'subió', $quantity, $new_stock ) );
		}
	}

	/** Refresca el estado de la publicación (por ejemplo, si ML la pausó por moderación). */
	public static function refresh_item( $item_id ) {
		$product = self::find_product( $item_id );
		if ( ! $product ) {
			return;
		}
		$item = MLWS_API::get( '/items/' . rawurlencode( $item_id ), array( 'attributes' => 'id,status,sub_status,permalink' ) );
		if ( is_wp_error( $item ) ) {
			return;
		}
		$product->update_meta_data( '_mlws_status', isset( $item['status'] ) ? $item['status'] : '' );
		$product->update_meta_data( '_mlws_sub_status', isset( $item['sub_status'] ) ? implode( ', ', (array) $item['sub_status'] ) : '' );
		$product->save_meta_data();
	}

	public static function find_product( $item_id ) {
		global $wpdb;
		$post_id = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_mlws_item_id' AND meta_value = %s LIMIT 1", $item_id )
		);
		return $post_id ? wc_get_product( (int) $post_id ) : null;
	}
}
