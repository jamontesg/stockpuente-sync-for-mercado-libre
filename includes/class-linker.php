<?php
/**
 * Vincula productos de Woo con publicaciones que ya existen en Mercado Libre.
 *
 * Woo es el catálogo principal: no se importa nada desde ML. Vincular solo guarda
 * el ID de la publicación en el producto; después Woo sobrescribe precio, stock y
 * fotos en ML.
 *
 * @package stockpuente-sync-for-mercado-libre
 */

defined( 'ABSPATH' ) || exit;

class MLWS_Linker {

	const PAGE_SIZE  = 100;
	const MULTIGET   = 20; // Máximo de IDs que acepta /items/bulk.
	const ATTRIBUTES = 'id,title,price,currency_id,available_quantity,status,permalink,thumbnail,seller_id,category_id,seller_custom_field,attributes,variations';

	/**
	 * Lee una página de publicaciones del vendedor y las empareja con Woo.
	 *
	 * @param string $scroll_id Vacío en la primera página.
	 * @return array|WP_Error { rows, scroll_id, total, done }
	 */
	public static function scan_page( $scroll_id = '' ) {
		$account = MLWS_Settings::account();
		if ( empty( $account['id'] ) ) {
			return new WP_Error( 'mlws_not_connected', __( 'La tienda no está conectada con Mercado Libre.', 'stockpuente-sync-for-mercado-libre' ) );
		}

		$query = array(
			'search_type' => 'scan',
			'limit'       => self::PAGE_SIZE,
		);
		if ( $scroll_id ) {
			$query['scroll_id'] = $scroll_id;
		}

		$search = MLWS_API::get( '/users/' . (int) $account['id'] . '/items/search', $query );
		if ( is_wp_error( $search ) ) {
			return $search;
		}

		$ids  = isset( $search['results'] ) ? (array) $search['results'] : array();
		$rows = array();

		foreach ( array_chunk( $ids, self::MULTIGET ) as $chunk ) {
			$items = MLWS_API::items( $chunk, self::ATTRIBUTES );
			if ( is_wp_error( $items ) ) {
				return $items;
			}
			foreach ( $items as $item ) {
				$rows[] = self::describe( $item );
			}
		}

		return array(
			'rows'      => $rows,
			'scroll_id' => isset( $search['scroll_id'] ) ? $search['scroll_id'] : '',
			'total'     => isset( $search['paging']['total'] ) ? (int) $search['paging']['total'] : 0,
			'done'      => empty( $ids ),
		);
	}

	/** Resume una publicación y le busca pareja en Woo. */
	private static function describe( array $item ) {
		$sku = self::item_sku( $item );

		$row = array(
			'item_id'   => $item['id'],
			'title'     => isset( $item['title'] ) ? $item['title'] : '',
			'price'     => isset( $item['price'] ) ? (float) $item['price'] : 0,
			'stock'     => isset( $item['available_quantity'] ) ? (int) $item['available_quantity'] : 0,
			'status'    => isset( $item['status'] ) ? $item['status'] : '',
			'permalink' => isset( $item['permalink'] ) ? $item['permalink'] : '',
			'thumbnail' => isset( $item['thumbnail'] ) ? $item['thumbnail'] : '',
			'sku'       => $sku,
			'state'     => 'none', // linked | sku_match | none | unsupported
			'note'      => '',
			'product'   => null,
		);

		$linked = MLWS_Webhook::find_product( $item['id'] );
		if ( $linked ) {
			$row['state']   = 'linked';
			$row['product'] = self::product_summary( $linked );
			return $row;
		}

		$reason = self::unsupported_reason( $item );
		if ( $reason ) {
			$row['state'] = 'unsupported';
			$row['note']  = $reason;
			return $row;
		}

		if ( $sku ) {
			$product_id = wc_get_product_id_by_sku( $sku );
			$product    = $product_id ? wc_get_product( $product_id ) : null;
			if ( $product ) {
				$row['product'] = self::product_summary( $product );
				$other          = (string) $product->get_meta( '_mlws_item_id' );
				if ( $other ) {
					/* translators: %s: ID de la publicación en Mercado Libre */
					$row['note'] = sprintf( __( 'El producto con este SKU ya está vinculado a %s.', 'stockpuente-sync-for-mercado-libre' ), $other );
				} elseif ( ! $product->is_type( 'simple' ) ) {
					$row['note'] = __( 'El producto de Woo con este SKU no es simple.', 'stockpuente-sync-for-mercado-libre' );
				} else {
					$row['state'] = 'sku_match';
				}
			}
		}

		return $row;
	}

	private static function unsupported_reason( array $item ) {
		if ( ! empty( $item['variations'] ) ) {
			return __( 'Tiene variaciones: todavía no se soportan.', 'stockpuente-sync-for-mercado-libre' );
		}
		if ( isset( $item['status'] ) && in_array( $item['status'], array( 'closed', 'inactive' ), true ) ) {
			return __( 'La publicación está finalizada.', 'stockpuente-sync-for-mercado-libre' );
		}
		return '';
	}

	public static function item_sku( array $item ) {
		foreach ( (array) ( $item['attributes'] ?? array() ) as $attr ) {
			if ( isset( $attr['id'] ) && 'SELLER_SKU' === $attr['id'] && ! empty( $attr['value_name'] ) ) {
				return (string) $attr['value_name'];
			}
		}
		return ! empty( $item['seller_custom_field'] ) ? (string) $item['seller_custom_field'] : '';
	}

	private static function product_summary( WC_Product $product ) {
		return array(
			'id'    => $product->get_id(),
			'name'  => $product->get_name(),
			'sku'   => $product->get_sku(),
			'price' => (float) $product->get_price(),
			'stock' => MLWS_Product_Mapper::stock( $product ),
			'edit'  => get_edit_post_link( $product->get_id(), 'raw' ),
		);
	}

	/**
	 * Vincula y encola la sincronización para que Woo sobrescriba lo que hay en ML.
	 *
	 * @param string $item_id    ID de la publicación (MCO123).
	 * @param int    $product_id Producto de Woo.
	 * @return array|WP_Error Resumen del producto vinculado.
	 */
	public static function link( $item_id, $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return new WP_Error( 'mlws_no_product', __( 'No existe ese producto en Woo.', 'stockpuente-sync-for-mercado-libre' ) );
		}
		if ( ! $product->is_type( 'simple' ) ) {
			return new WP_Error( 'mlws_unsupported', __( 'Por ahora solo se pueden vincular productos simples.', 'stockpuente-sync-for-mercado-libre' ) );
		}

		$current = (string) $product->get_meta( '_mlws_item_id' );
		if ( $current && $current !== $item_id ) {
			/* translators: %s: ID de la publicación en Mercado Libre */
			return new WP_Error( 'mlws_already_linked', sprintf( __( 'Ese producto ya está vinculado a %s. Desvincúlalo primero.', 'stockpuente-sync-for-mercado-libre' ), $current ) );
		}
		$owner = MLWS_Webhook::find_product( $item_id );
		if ( $owner && $owner->get_id() !== $product->get_id() ) {
			/* translators: %d: ID del producto de WooCommerce */
			return new WP_Error( 'mlws_item_taken', sprintf( __( 'Esa publicación ya está vinculada al producto #%d.', 'stockpuente-sync-for-mercado-libre' ), $owner->get_id() ) );
		}

		// Se vuelve a pedir la publicación para no confiar en lo que mandó el navegador.
		$item = MLWS_API::get( '/items/' . rawurlencode( $item_id ), array( 'attributes' => self::ATTRIBUTES ) );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		$account = MLWS_Settings::account();
		if ( empty( $account['id'] ) || (int) $item['seller_id'] !== (int) $account['id'] ) {
			return new WP_Error( 'mlws_not_owner', __( 'Esa publicación no pertenece a la cuenta conectada.', 'stockpuente-sync-for-mercado-libre' ) );
		}
		$reason = self::unsupported_reason( $item );
		if ( $reason ) {
			return new WP_Error( 'mlws_unsupported', $reason );
		}

		$product->update_meta_data( '_mlws_item_id', $item['id'] );
		$product->update_meta_data( '_mlws_permalink', $item['permalink'] ?? '' );
		$product->update_meta_data( '_mlws_status', $item['status'] ?? '' );
		$product->update_meta_data( '_mlws_category_id', $item['category_id'] ?? '' );
		$product->update_meta_data( '_mlws_enabled', 'yes' );
		// Sin hash previo, la próxima sincronización envía todo desde Woo.
		$product->delete_meta_data( '_mlws_hash' );
		$product->delete_meta_data( '_mlws_pictures_hash' );
		$product->delete_meta_data( '_mlws_last_error' );
		$product->save_meta_data();

		MLWS_Sync_Queue::enqueue( $product->get_id() );
		MLWS_Logger::log( sprintf( 'Producto %d vinculado a la publicación %s', $product->get_id(), $item['id'] ) );

		return self::product_summary( $product );
	}

	/**
	 * Quita el vínculo. La publicación en ML queda como está. Si ya había terminado, se
	 * olvida también la categoría: pudo ser el motivo, y al republicar hay que elegirla.
	 */
	public static function unlink( $product_id ) {
		// Primero se desactiva y se vacía la cola: una sincronización pendiente crearía
		// otra publicación con la categoría anterior.
		update_post_meta( $product_id, '_mlws_enabled', 'no' );
		MLWS_Sync_Queue::cancel( $product_id );

		$product = wc_get_product( $product_id );
		if ( $product ) {
			MLWS_Item_Status::refresh( array( $product ) );
		}
		$status = MLWS_Item_Status::describe( $product_id );
		if ( $status['ended'] ) {
			foreach ( array( '_mlws_category_id', '_mlws_suggested_category', '_mlws_suggested_category_name', '_mlws_suggested_attributes' ) as $key ) {
				delete_post_meta( $product_id, $key );
			}
		}

		foreach ( array( '_mlws_item_id', '_mlws_permalink', '_mlws_status', '_mlws_sub_status', MLWS_Item_Status::META_REASON, '_mlws_hash', '_mlws_pictures_hash', '_mlws_last_error', '_mlws_last_sync' ) as $key ) {
			delete_post_meta( $product_id, $key );
		}
	}

	/** Busca en la cuenta del vendedor una publicación con este SKU (para no duplicar). */
	public static function find_listing_by_sku( $sku ) {
		$account = MLWS_Settings::account();
		if ( '' === (string) $sku || empty( $account['id'] ) ) {
			return '';
		}
		$search = MLWS_API::get( '/users/' . (int) $account['id'] . '/items/search', array( 'seller_sku' => $sku ) );
		if ( is_wp_error( $search ) || empty( $search['results'] ) ) {
			return '';
		}
		// Las publicaciones finalizadas no cuentan como duplicado.
		$ids   = array_slice( (array) $search['results'], 0, self::MULTIGET );
		$items = MLWS_API::items( $ids, 'id,status,sub_status' );
		if ( is_wp_error( $items ) ) {
			return (string) reset( $ids ); // Ante la duda, mejor no duplicar.
		}
		foreach ( $items as $id => $item ) {
			$ended = in_array( $item['status'] ?? '', array( 'closed', 'inactive' ), true )
				|| array_intersect( array( 'forbidden', 'deleted' ), (array) ( $item['sub_status'] ?? array() ) );
			if ( ! $ended ) {
				return (string) $id;
			}
		}
		return '';
	}
}
