<?php
/**
 * Convierte un producto de WooCommerce en el payload que espera Mercado Libre.
 *
 * @package stockpuente-sync-for-mercado-libre
 */

defined( 'ABSPATH' ) || exit;

class MLWS_Product_Mapper {

	const MAX_PICTURES = 10;
	const MAX_TITLE    = 60;

	/** Mercado Libre exige al menos 500 px en uno de los lados de cada imagen. */
	const MIN_PICTURE_SIZE = 500;

	/** Tamaño recomendado por Mercado Libre (1200 x 1200) para zoom y para que el recorte de márgenes no la deje pequeña. */
	const RECOMMENDED_PICTURE_SIZE = 1200;

	/** Valor de EMPTY_GTIN_REASON: "El producto no tiene código registrado". */
	const EMPTY_GTIN_NO_CODE = '17055160';

	/** Payload para POST /items (publicación nueva). */
	public static function create_payload( WC_Product $product ) {
		$payload = array(
			'category_id'        => (string) $product->get_meta( '_mlws_category_id' ),
			'price'              => self::price( $product ),
			'currency_id'        => MLWS_Settings::currency(),
			'available_quantity' => self::stock( $product ),
			'buying_mode'        => 'buy_it_now',
			'listing_type_id'    => MLWS_Settings::get( 'listing_type_id' ),
			'condition'          => MLWS_Settings::get( 'condition' ),
			'pictures'           => self::pictures( $product ),
			'attributes'         => self::attributes( $product ),
		);

		$title = self::title( $product, (string) $product->get_meta( '_mlws_category_id' ) );
		if ( MLWS_Settings::is_user_product_seller() ) {
			// En el modelo User Products el título lo arma ML; se envía family_name.
			$payload['family_name'] = $title;
		} else {
			$payload['title'] = $title;
		}

		return apply_filters( 'mlws_create_payload', $payload, $product );
	}

	/**
	 * Payload para PUT /items/{id}. Solo campos que se pueden cambiar con la
	 * publicación activa: el título y la categoría se bloquean al tener ventas.
	 */
	public static function update_payload( WC_Product $product ) {
		$payload = array(
			'price'              => self::price( $product ),
			'available_quantity' => self::stock( $product ),
		);

		$pictures_hash = self::pictures_hash( $product );
		$pictures      = $pictures_hash !== $product->get_meta( '_mlws_pictures_hash' ) ? self::pictures( $product ) : array();
		if ( $pictures ) {
			// Si el producto de Woo no tiene fotos, se conservan las de ML.
			$payload['pictures'] = $pictures;
		}

		return apply_filters( 'mlws_update_payload', $payload, $product );
	}

	public static function description( WC_Product $product ) {
		$text = $product->get_description() ? $product->get_description() : $product->get_short_description();
		$text = wp_strip_all_tags( str_replace( array( '<br>', '<br/>', '<br />', '</p>' ), "\n", $text ) );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		return trim( preg_replace( "/\n{3,}/", "\n\n", $text ) );
	}

	/**
	 * Título para ML: el nombre del producto, cortado en la última palabra completa
	 * que quepa en el máximo de la categoría (60 si no se conoce).
	 */
	public static function title( WC_Product $product, $category = '' ) {
		$title = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $product->get_name() ) ) );
		$max   = self::MAX_TITLE;
		if ( '' !== $category ) {
			$info = self::category_info( $category );
			if ( is_array( $info ) && ! empty( $info['max_title'] ) ) {
				$max = (int) $info['max_title'];
			}
		}
		if ( self::strlen( $title ) <= $max ) {
			return $title;
		}

		$cut   = self::substr( $title, 0, $max + 1 );
		$space = function_exists( 'mb_strrpos' ) ? mb_strrpos( $cut, ' ' ) : strrpos( $cut, ' ' );
		// Sin espacios donde cortar (una sola palabra larga): corte duro.
		$cut = false !== $space && $space > 0 ? self::substr( $cut, 0, $space ) : self::substr( $title, 0, $max );
		// No dejar un conector o signo colgando al final ("… 300ml +").
		return rtrim( $cut, " +-–,;:/&(" );
	}

	private static function strlen( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
	}

	private static function substr( $text, $start, $length ) {
		return function_exists( 'mb_substr' ) ? mb_substr( $text, $start, $length ) : substr( $text, $start, $length );
	}

	/** Precio activo de Woo (incluye ofertas) más el recargo configurado. */
	public static function price( WC_Product $product ) {
		$price  = (float) $product->get_price();
		$markup = (float) MLWS_Settings::get( 'price_markup' );
		if ( $markup ) {
			$price *= 1 + $markup / 100;
		}
		$price = round( $price, MLWS_Settings::price_decimals() );
		return (float) apply_filters( 'mlws_price', $price, $product );
	}

	public static function stock( WC_Product $product ) {
		if ( 'publish' !== $product->get_status() ) {
			return 0;
		}
		if ( $product->managing_stock() ) {
			return max( 0, (int) $product->get_stock_quantity() );
		}
		return $product->is_in_stock() ? max( 1, (int) MLWS_Settings::get( 'unmanaged_stock' ) ) : 0;
	}

	/** ML descarga las imágenes desde estas URLs, así que deben ser públicas. */
	public static function pictures( WC_Product $product ) {
		$pictures = array();
		foreach ( self::image_ids( $product ) as $id ) {
			$url = wp_get_attachment_url( $id );
			if ( $url ) {
				$pictures[] = array( 'source' => $url );
			}
		}
		return $pictures;
	}

	public static function pictures_hash( WC_Product $product ) {
		return md5( implode( ',', self::image_ids( $product ) ) );
	}

	/**
	 * Ancho y alto de la imagen que se envía (la URL de wp_get_attachment_url).
	 *
	 * @return array|null [ ancho, alto ] o null si WordPress no tiene las medidas.
	 */
	private static function picture_size( $id ) {
		$meta = wp_get_attachment_metadata( $id );
		if ( empty( $meta['width'] ) || empty( $meta['height'] ) ) {
			return null;
		}
		return array( (int) $meta['width'], (int) $meta['height'] );
	}

	private static function picture_label( $id ) {
		$file = get_attached_file( $id );
		return $file ? wp_basename( $file ) : '#' . $id;
	}

	/**
	 * Imágenes que no llegan al mínimo de Mercado Libre (bloquean la publicación).
	 *
	 * @return string[] Textos tipo "foto.png (400×400 px)".
	 */
	private static function small_pictures( WC_Product $product ) {
		$small = array();
		foreach ( self::image_ids( $product ) as $id ) {
			$size = self::picture_size( $id );
			if ( $size && max( $size ) < self::MIN_PICTURE_SIZE ) {
				$small[] = sprintf( '%s (%d×%d px)', self::picture_label( $id ), $size[0], $size[1] );
			}
		}
		return $small;
	}

	/**
	 * Avisos que no bloquean: imágenes por debajo del tamaño recomendado.
	 *
	 * @return string[]
	 */
	public static function picture_warnings( WC_Product $product ) {
		$warnings = array();
		foreach ( self::image_ids( $product ) as $id ) {
			$size = self::picture_size( $id );
			if ( $size && max( $size ) >= self::MIN_PICTURE_SIZE && min( $size ) < self::RECOMMENDED_PICTURE_SIZE ) {
				$warnings[] = sprintf(
					/* translators: 1: archivo, 2: ancho, 3: alto, 4: tamaño recomendado */
					__( 'La imagen %1$s mide %2$d×%3$d px. Mercado Libre recomienda %4$d×%4$d px: más pequeña puede ser rechazada al recortarle los márgenes.', 'stockpuente-sync-for-mercado-libre' ),
					self::picture_label( $id ),
					$size[0],
					$size[1],
					self::RECOMMENDED_PICTURE_SIZE
				);
			}
		}
		return $warnings;
	}

	private static function image_ids( WC_Product $product ) {
		$ids = array_filter( array_merge( array( $product->get_image_id() ), $product->get_gallery_image_ids() ) );
		return array_slice( array_values( array_unique( array_map( 'intval', $ids ) ) ), 0, self::MAX_PICTURES );
	}

	/**
	 * Atributos para ML, por prioridad: los guardados en la ficha del producto, los
	 * de la pestaña Atributos de Woo que se llaman igual, los sugeridos por ML y los
	 * que se deducen de Woo (SKU, GTIN, marca).
	 *
	 * @param WC_Product  $product  Producto.
	 * @param string|null $category Categoría a usar (por defecto, la guardada).
	 * @param array       $extra    Atributos sugeridos [ id => valor ] que no pisan a los guardados.
	 */
	public static function attributes( WC_Product $product, $category = null, array $extra = array() ) {
		$category   = null === $category ? (string) $product->get_meta( '_mlws_category_id' ) : (string) $category;
		$info       = '' !== $category ? self::category_info( $category ) : null;
		$info       = is_array( $info ) ? $info : null;
		$saved      = self::filled( (array) $product->get_meta( '_mlws_attributes' ) );
		$from_woo   = $info ? self::woo_attributes( $product, $info ) : array();
		$attributes = array();

		foreach ( $saved + $from_woo + self::filled( $extra ) as $id => $value ) {
			$attributes[ $id ] = array(
				'id'         => $id,
				'value_name' => (string) $value,
			);
		}

		if ( empty( $attributes['SELLER_SKU'] ) && $product->get_sku() ) {
			$attributes['SELLER_SKU'] = array(
				'id'         => 'SELLER_SKU',
				'value_name' => $product->get_sku(),
			);
		}

		$gtin = method_exists( $product, 'get_global_unique_id' ) ? (string) $product->get_global_unique_id() : '';
		if ( empty( $attributes['GTIN'] ) && '' !== $gtin ) {
			$attributes['GTIN'] = array(
				'id'         => 'GTIN',
				'value_name' => $gtin,
			);
		}

		// Marca desde la taxonomía de marcas de WooCommerce.
		if ( empty( $attributes['BRAND'] ) ) {
			$brand = self::brand( $product );
			if ( '' !== $brand ) {
				$attributes['BRAND'] = array(
					'id'         => 'BRAND',
					'value_name' => $brand,
				);
			}
		}

		// Sin GTIN, las categorías que lo piden exigen declarar el motivo.
		if ( $info && empty( $attributes['GTIN'] ) && empty( $attributes['EMPTY_GTIN_REASON'] ) && ! empty( $info['empty_gtin_reason'] ) ) {
			$attributes['EMPTY_GTIN_REASON'] = array(
				'id'       => 'EMPTY_GTIN_REASON',
				'value_id' => self::EMPTY_GTIN_NO_CODE,
			);
		}

		// Nombre: el del producto en Woo, si la categoría lo pide.
		if ( $info && empty( $attributes['NAME'] ) && in_array( 'NAME', wp_list_pluck( $info['attributes'], 'id' ), true ) ) {
			$name = trim( $product->get_name() );
			if ( '' !== $name ) {
				$attributes['NAME'] = array(
					'id'         => 'NAME',
					'value_name' => $name,
				);
			}
		}

		// Es kit: si el producto está en una categoría de Woo marcada como kit en los ajustes.
		if ( $info && empty( $attributes['IS_KIT'] ) && ! empty( $info['is_kit_yes'] ) && self::is_kit( $product ) ) {
			$attributes['IS_KIT'] = array(
				'id'       => 'IS_KIT',
				'value_id' => $info['is_kit_yes'],
			);
		}

		return array_values( $attributes );
	}

	/** ¿Está el producto en alguna categoría de Woo marcada como kit en los ajustes? */
	public static function is_kit( WC_Product $product ) {
		$kit_ids = array_map( 'intval', (array) MLWS_Settings::get( 'kit_categories' ) );
		return $kit_ids && array_intersect( $kit_ids, array_map( 'intval', $product->get_category_ids() ) );
	}

	/** Nombre de la marca en Woo (taxonomía product_brand), o vacío. */
	public static function brand( WC_Product $product ) {
		if ( ! taxonomy_exists( 'product_brand' ) ) {
			return '';
		}
		$terms = wp_get_post_terms( $product->get_id(), 'product_brand', array( 'fields' => 'names' ) );
		return ( ! is_wp_error( $terms ) && $terms ) ? (string) reset( $terms ) : '';
	}

	/**
	 * Categoría y atributos que sugiere el clasificador de ML para un título.
	 *
	 * @return array|WP_Error { category_id, name, attributes: [ id => valor ] }
	 */
	public static function predict( $title ) {
		$result = MLWS_API::get(
			'/sites/' . MLWS_Settings::site() . '/domain_discovery/search',
			array(
				'limit' => 1,
				'q'     => $title,
			),
			false
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$row = $result ? reset( $result ) : null;
		if ( empty( $row['category_id'] ) ) {
			return new WP_Error( 'mlws_no_prediction', __( 'Mercado Libre no sugirió ninguna categoría.', 'stockpuente-sync-for-mercado-libre' ) );
		}
		$attributes = array();
		foreach ( (array) ( $row['attributes'] ?? array() ) as $attr ) {
			if ( ! empty( $attr['id'] ) && isset( $attr['value_name'] ) && '' !== (string) $attr['value_name'] ) {
				$attributes[ $attr['id'] ] = (string) $attr['value_name'];
			}
		}
		return array(
			'category_id' => $row['category_id'],
			'name'        => trim( ( $row['domain_name'] ?? '' ) . ' › ' . ( $row['category_name'] ?? '' ), ' ›' ),
			'attributes'  => $attributes,
		);
	}

	/**
	 * Lo que le falta al producto para poder publicarse. Lista vacía = listo.
	 *
	 * @return string[] Nombres legibles de lo que falta.
	 */
	public static function missing_fields( WC_Product $product, $category = null, array $extra = array() ) {
		$missing = array();

		if ( '' === trim( self::title( $product ) ) ) {
			$missing[] = __( 'título', 'stockpuente-sync-for-mercado-libre' );
		}
		if ( '' === self::description( $product ) ) {
			$missing[] = __( 'descripción', 'stockpuente-sync-for-mercado-libre' );
		}
		if ( '' === trim( (string) $product->get_sku() ) ) {
			$missing[] = __( 'SKU', 'stockpuente-sync-for-mercado-libre' );
		}
		if ( ! self::image_ids( $product ) ) {
			$missing[] = __( 'al menos una imagen', 'stockpuente-sync-for-mercado-libre' );
		}
		$small = self::small_pictures( $product );
		if ( $small ) {
			$missing[] = sprintf(
				/* translators: 1: tamaño mínimo, 2: lista de imágenes */
				__( 'imágenes de al menos %1$d px (más pequeñas: %2$s)', 'stockpuente-sync-for-mercado-libre' ),
				self::MIN_PICTURE_SIZE,
				implode( ', ', $small )
			);
		}
		if ( (float) $product->get_price() <= 0 ) {
			$missing[] = __( 'precio', 'stockpuente-sync-for-mercado-libre' );
		}

		// Stock sin mirar si el producto está publicado: eso se revisa aparte.
		$stock = $product->managing_stock() ? (int) $product->get_stock_quantity() : ( $product->is_in_stock() ? 1 : 0 );
		if ( $stock < 1 ) {
			$missing[] = __( 'stock (mínimo 1)', 'stockpuente-sync-for-mercado-libre' );
		}

		$category = null === $category ? (string) $product->get_meta( '_mlws_category_id' ) : (string) $category;
		if ( '' === $category ) {
			$missing[] = __( 'categoría de Mercado Libre', 'stockpuente-sync-for-mercado-libre' );
			return $missing;
		}

		$info = self::category_info( $category );
		if ( is_wp_error( $info ) ) {
			$data = $info->get_error_data();
			if ( isset( $data['status'] ) && 404 === (int) $data['status'] ) {
				$missing[] = __( 'una categoría de Mercado Libre válida', 'stockpuente-sync-for-mercado-libre' );
			}
			// Si ML no respondió, no se pueden revisar los atributos; los valida ML al publicar.
			return $missing;
		}

		if ( ! $info['leaf'] ) {
			$missing[] = __( 'una subcategoría final (la elegida tiene subcategorías)', 'stockpuente-sync-for-mercado-libre' );
		}

		$provided = array();
		foreach ( self::attributes( $product, $category, $extra ) as $attr ) {
			$provided[ $attr['id'] ] = true;
		}
		foreach ( $info['attributes'] as $attr ) {
			// Solo bloquean los obligatorios; los recomendados se muestran en la ficha.
			if ( $attr['required'] && empty( $provided[ $attr['id'] ] ) ) {
				/* translators: %s: nombre del atributo en Mercado Libre */
				$missing[] = sprintf( __( 'atributo "%s"', 'stockpuente-sync-for-mercado-libre' ), $attr['name'] );
			}
		}

		return $missing;
	}

	/** Quita los valores vacíos. */
	private static function filled( array $values ) {
		return array_filter(
			$values,
			function ( $value ) {
				return '' !== trim( (string) $value );
			}
		);
	}

	/**
	 * Atributos del producto en Woo que coinciden, por nombre o ID, con los que pide la
	 * categoría de ML. Si uno tiene varios valores se omite: no se sabe cuál corresponde.
	 *
	 * @param WC_Product $product Producto.
	 * @param array      $info    Datos de category_info().
	 * @return array [ id => valor ]
	 */
	public static function woo_attributes( WC_Product $product, array $info ) {
		$values = array();
		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! $attribute instanceof WC_Product_Attribute ) {
				continue;
			}
			$options = $attribute->is_taxonomy()
				? wc_get_product_terms( $product->get_id(), $attribute->get_name(), array( 'fields' => 'names' ) )
				: $attribute->get_options();
			$options = self::filled( (array) $options );
			if ( 1 === count( $options ) ) {
				$label            = self::normalize( wc_attribute_label( $attribute->get_name(), $product ) );
				$values[ $label ] = trim( wp_specialchars_decode( (string) reset( $options ), ENT_QUOTES ) );
			}
		}

		$found = array();
		foreach ( $values ? $info['attributes'] : array() as $attr ) {
			foreach ( array( $attr['name'], $attr['id'] ) as $key ) {
				$key = self::normalize( $key );
				if ( isset( $values[ $key ] ) ) {
					$found[ $attr['id'] ] = $values[ $key ];
					break;
				}
			}
		}
		return $found;
	}

	/** Para comparar nombres sin importar mayúsculas, tildes ni signos. */
	private static function normalize( $text ) {
		$text = strtolower( remove_accents( wp_specialchars_decode( (string) $text, ENT_QUOTES ) ) );
		return trim( preg_replace( '/[^a-z0-9]+/', ' ', $text ) );
	}

	/**
	 * Ruta de la categoría y sus atributos obligatorios (caché de un día).
	 *
	 * @return array|WP_Error { path, leaf, empty_gtin_reason, attributes: [ { id, name, required, values } ] }
	 */
	public static function category_info( $category ) {
		$category  = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $category ) );
		$cache_key = 'mlws_cat4_' . $category;
		$data      = get_transient( $cache_key );
		if ( false !== $data ) {
			return $data;
		}

		$info = MLWS_API::get( '/categories/' . $category, array(), false );
		if ( is_wp_error( $info ) ) {
			return $info;
		}
		$attrs = MLWS_API::get( '/categories/' . $category . '/attributes', array(), false );
		if ( is_wp_error( $attrs ) ) {
			return $attrs;
		}

		$path = array();
		foreach ( (array) ( $info['path_from_root'] ?? array() ) as $node ) {
			$path[] = $node['name'];
		}

		$required          = array();
		$empty_gtin_reason = false;
		$is_kit_yes        = '';
		foreach ( $attrs as $attr ) {
			$tags = (array) ( $attr['tags'] ?? array() );
			if ( 'EMPTY_GTIN_REASON' === ( $attr['id'] ?? '' ) ) {
				$empty_gtin_reason = true;
			}
			// Id del valor "Sí" de IS_KIT en esta categoría (se toma de ML, no se asume).
			if ( 'IS_KIT' === ( $attr['id'] ?? '' ) && empty( $tags['read_only'] ) ) {
				foreach ( (array) ( $attr['values'] ?? array() ) as $v ) {
					if ( in_array( strtolower( remove_accents( (string) ( $v['name'] ?? '' ) ) ), array( 'si', 'sim', 'yes' ), true ) ) {
						$is_kit_yes = (string) $v['id'];
					}
				}
			}
			if ( ! empty( $tags['read_only'] ) || ( empty( $tags['required'] ) && empty( $tags['catalog_required'] ) ) ) {
				continue;
			}
			$values = array();
			foreach ( (array) ( $attr['values'] ?? array() ) as $v ) {
				if ( ! empty( $v['name'] ) ) {
					$values[] = $v['name'];
				}
			}
			$required[] = array(
				'id'       => $attr['id'],
				'name'     => $attr['name'],
				'required' => ! empty( $tags['required'] ),
				'values'   => array_slice( $values, 0, 200 ),
			);
		}

		$data = array(
			'path'              => implode( ' › ', $path ),
			'leaf'              => empty( $info['children_categories'] ),
			'empty_gtin_reason' => $empty_gtin_reason,
			'is_kit_yes'        => $is_kit_yes,
			'max_title'         => (int) ( $info['settings']['max_title_length'] ?? 0 ),
			'attributes'        => $required,
		);
		set_transient( $cache_key, $data, DAY_IN_SECONDS );
		return $data;
	}

	/** Huella de lo que se sincroniza, para no llamar a la API si nada cambió. */
	public static function sync_hash( WC_Product $product ) {
		return md5(
			implode(
				'|',
				array(
					number_format( self::price( $product ), 2, '.', '' ),
					self::stock( $product ),
					$product->get_status(),
					self::pictures_hash( $product ),
				)
			)
		);
	}
}
