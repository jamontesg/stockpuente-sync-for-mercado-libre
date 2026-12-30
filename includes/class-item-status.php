<?php
/**
 * Estado de las publicaciones en Mercado Libre: lo consulta, lo guarda en el producto
 * y lo traduce para mostrarlo en el panel.
 *
 * @package stockpuente-sync-for-mercado-libre
 */

defined( 'ABSPATH' ) || exit;

class MLWS_Item_Status {

	const MULTIGET    = 20; // Máximo de IDs que acepta /items/bulk.
	const META_REASON = '_mlws_status_reason';

	/**
	 * Consulta el estado real de las publicaciones y lo guarda en cada producto.
	 *
	 * @param WC_Product[] $products Productos; se ignoran los que no tienen publicación.
	 * @return int[] IDs de los productos cuyo estado se pudo actualizar.
	 */
	public static function refresh( array $products ) {
		$by_item = array();
		$updated = array();
		foreach ( $products as $product ) {
			$item_id = (string) $product->get_meta( '_mlws_item_id' );
			if ( '' !== $item_id ) {
				$by_item[ $item_id ] = $product;
			}
		}

		foreach ( array_chunk( array_keys( $by_item ), self::MULTIGET ) as $ids ) {
			$items = MLWS_API::items( $ids, 'id,status,sub_status,permalink' );
			if ( is_wp_error( $items ) ) {
				// Se sigue mostrando el último estado conocido.
				MLWS_Logger::error( 'No se pudo consultar el estado de las publicaciones: ' . $items->get_error_message() );
				break;
			}
			foreach ( $items as $id => $item ) {
				if ( isset( $by_item[ $id ] ) && ! empty( $item['status'] ) ) {
					self::store( $by_item[ $id ], $item );
					$updated[] = $by_item[ $id ]->get_id();
				}
			}
		}
		return $updated;
	}

	private static function store( WC_Product $product, array $item ) {
		$status = (string) $item['status'];
		$sub    = implode( ', ', (array) ( $item['sub_status'] ?? array() ) );

		$product->update_meta_data( '_mlws_status', $status );
		$product->update_meta_data( '_mlws_sub_status', $sub );
		$product->update_meta_data( self::META_REASON, self::needs_reason( $status, $sub ) ? self::fetch_reason( (string) $item['id'], $status . '|' . $sub ) : '' );
		$product->save_meta_data();
	}

	/** Estados en los que ML pudo intervenir. Una pausa por falta de stock no lo es. */
	private static function needs_reason( $status, $sub ) {
		return 'active' !== $status && false === strpos( $sub, 'out_of_stock' );
	}

	/** Motivo de la última moderación. Vacío si no hay ninguna (ML responde 404). */
	private static function fetch_reason( $item_id, $state ) {
		$cache_key = 'mlws_mod_' . md5( $item_id . $state );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return (string) $cached;
		}

		$data = MLWS_API::get( '/moderations/last_moderation/' . rawurlencode( $item_id ) . '-ITM' );
		if ( is_wp_error( $data ) && MLWS_API::is_retryable( $data ) ) {
			return '';
		}
		$reason = is_wp_error( $data ) ? '' : self::parse_reason( $data );
		set_transient( $cache_key, $reason, HOUR_IN_SECONDS );
		return $reason;
	}

	/** Busca en "wordings" el texto de tipo REASON, sin depender del nombre de cada campo. */
	private static function parse_reason( array $data ) {
		$moderation = isset( $data[0] ) && is_array( $data[0] ) ? $data[0] : $data;
		foreach ( (array) ( $moderation['wordings'] ?? array() ) as $wording ) {
			$texts = array_filter( (array) $wording, 'is_string' );
			if ( ! in_array( 'REASON', array_map( 'strtoupper', $texts ), true ) ) {
				continue;
			}
			foreach ( $texts as $text ) {
				if ( 'REASON' !== strtoupper( $text ) && false !== strpos( trim( $text ), ' ' ) ) {
					return sanitize_text_field( $text );
				}
			}
		}
		return '';
	}

	/**
	 * Estado guardado, listo para mostrar.
	 *
	 * @param int $product_id ID del producto.
	 * @return array { label: string, problem: bool, ended: bool, reason: string }
	 */
	public static function describe( $product_id ) {
		$status = (string) get_post_meta( $product_id, '_mlws_status', true );
		$sub    = array_filter( explode( ', ', (string) get_post_meta( $product_id, '_mlws_sub_status', true ) ) );
		$reason = (string) get_post_meta( $product_id, self::META_REASON, true );
		$has    = function ( $value ) use ( $sub ) {
			return in_array( $value, $sub, true );
		};

		$problem = true;
		$ended   = false;
		if ( $has( 'deleted' ) ) {
			$label = __( 'Eliminada', 'stockpuente-sync-for-mercado-libre' );
			$ended = true;
		} elseif ( $has( 'forbidden' ) || ( 'closed' === $status && '' !== $reason ) ) {
			$label = __( 'Finalizada por Mercado Libre', 'stockpuente-sync-for-mercado-libre' );
			$ended = true;
		} elseif ( 'closed' === $status ) {
			$label = __( 'Finalizada', 'stockpuente-sync-for-mercado-libre' );
			$ended = true;
		} elseif ( $has( 'waiting_for_patch' ) ) {
			$label = __( 'Pausada: debes corregirla en Mercado Libre', 'stockpuente-sync-for-mercado-libre' );
		} elseif ( $has( 'pending_documentation' ) ) {
			$label = __( 'Mercado Libre pide documentación', 'stockpuente-sync-for-mercado-libre' );
		} elseif ( 'under_review' === $status ) {
			$label = __( 'En revisión', 'stockpuente-sync-for-mercado-libre' );
		} elseif ( 'paused' === $status && $has( 'out_of_stock' ) ) {
			$label = __( 'Pausada: sin stock', 'stockpuente-sync-for-mercado-libre' );
		} elseif ( 'paused' === $status && $has( 'picture_download_pending' ) ) {
			$label   = __( 'Procesando imágenes', 'stockpuente-sync-for-mercado-libre' );
			$problem = false;
		} elseif ( 'paused' === $status ) {
			$label = __( 'Pausada', 'stockpuente-sync-for-mercado-libre' );
		} elseif ( 'inactive' === $status ) {
			$label = __( 'Inactiva', 'stockpuente-sync-for-mercado-libre' );
		} elseif ( 'active' === $status ) {
			$label   = __( 'Activa', 'stockpuente-sync-for-mercado-libre' );
			$problem = false;
		} else {
			$label   = '' !== $status ? $status : __( 'Ya publicado', 'stockpuente-sync-for-mercado-libre' );
			$problem = false;
		}

		return array(
			'label'   => $label,
			'problem' => $problem,
			'ended'   => $ended,
			'reason'  => $problem ? $reason : '',
		);
	}
}
