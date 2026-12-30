<?php
/**
 * Página WooCommerce > Publicar en bloque: filtra productos por precio y categoría,
 * propone la categoría de ML con el clasificador, muestra qué le falta a cada uno y
 * publica los que están listos en segundo plano.
 *
 * @package stockpuente-sync-for-mercado-libre
 */

defined( 'ABSPATH' ) || exit;

class MLWS_Bulk_Page {

	const SLUG       = 'mlws-bulk';
	const BATCH      = 10;
	const MAX_IDS    = 500;
	const STAGGER    = 10; // Segundos entre publicaciones encoladas, para no saturar la API.
	const META_CAT   = '_mlws_suggested_category';
	const META_NAME  = '_mlws_suggested_category_name';
	const META_ATTRS = '_mlws_suggested_attributes';
	const USER_META  = 'mlws_bulk_filters'; // Últimos filtros usados, por usuario.

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_mlws_bulk_preview', array( __CLASS__, 'ajax_preview' ) );
		add_action( 'wp_ajax_mlws_bulk_set_category', array( __CLASS__, 'ajax_set_category' ) );
		add_action( 'wp_ajax_mlws_bulk_publish', array( __CLASS__, 'ajax_publish' ) );
	}

	public static function menu() {
		add_submenu_page( 'woocommerce', __( 'Publicar en bloque', 'stockpuente-sync-for-mercado-libre' ), __( 'Publicar en bloque', 'stockpuente-sync-for-mercado-libre' ), 'manage_woocommerce', self::SLUG, array( __CLASS__, 'render' ) );
	}

	public static function assets( $hook ) {
		if ( 'woocommerce_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_script( 'mlws-bulk', MLWS_URL . 'admin/assets/bulk-page.js', array( 'jquery' ), MLWS_VERSION, true );
		wp_localize_script(
			'mlws-bulk',
			'mlwsBulk',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'mlws_bulk' ),
				// Si hay filtros guardados, la tabla se carga sola al abrir la página.
				'auto'    => is_array( get_user_meta( get_current_user_id(), self::USER_META, true ) ) && MLWS_OAuth::is_connected(),
				'i18n'    => array(
					/* translators: 1: productos revisados, 2: total de productos */
					'analyzing'  => __( 'Analizando… %1$d de %2$d productos revisados', 'stockpuente-sync-for-mercado-libre' ),
					/* translators: 1: productos que cumplen el filtro, 2: productos listos para publicar */
					'done'       => __( 'Listo: %1$d productos cumplen el filtro, %2$d listos para publicar.', 'stockpuente-sync-for-mercado-libre' ),
					'ready'      => __( 'Listo', 'stockpuente-sync-for-mercado-libre' ),
					/* translators: %s: lista de campos que faltan */
					'missing'    => __( 'Falta: %s', 'stockpuente-sync-for-mercado-libre' ),
					'republish'  => __( 'Para publicarlo de nuevo, edita el producto, pulsa "Desvincular" y revisa la categoría.', 'stockpuente-sync-for-mercado-libre' ),
					'stale'      => __( 'No se pudo consultar a Mercado Libre: este es el último estado conocido.', 'stockpuente-sync-for-mercado-libre' ),
					'viewItem'   => __( 'Ver publicación', 'stockpuente-sync-for-mercado-libre' ),
					/* translators: %d: cantidad de productos seleccionados */
					'publishBtn' => __( 'Publicar seleccionados (%d)', 'stockpuente-sync-for-mercado-libre' ),
					/* translators: %d: cantidad de productos */
					'confirm'    => __( 'Se publicarán %d productos en Mercado Libre, en segundo plano. ¿Continuar?', 'stockpuente-sync-for-mercado-libre' ),
					/* translators: %d: cantidad de productos en cola */
					'queued'     => __( '%d productos en cola. Se publican de a uno; revisa la columna "Mercado Libre" del listado de productos en unos minutos.', 'stockpuente-sync-for-mercado-libre' ),
					'saving'     => __( 'Guardando…', 'stockpuente-sync-for-mercado-libre' ),
					'inQueue'    => __( 'En cola', 'stockpuente-sync-for-mercado-libre' ),
				),
			)
		);
	}

	/** Filtros del último análisis de este usuario. */
	private static function saved_filters() {
		$saved = get_user_meta( get_current_user_id(), self::USER_META, true );
		$saved = is_array( $saved ) ? $saved : array();
		return array(
			'min_price' => isset( $saved['min_price'] ) ? (float) $saved['min_price'] : 0,
			'include'   => array_map( 'intval', (array) ( $saved['include'] ?? array() ) ),
			'exclude'   => array_map( 'intval', (array) ( $saved['exclude'] ?? array() ) ),
		);
	}

	public static function render() {
		$filters    = self::saved_filters();
		$categories = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
			)
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Publicar en bloque en Mercado Libre', 'stockpuente-sync-for-mercado-libre' ); ?></h1>

			<?php if ( ! MLWS_OAuth::is_connected() ) : ?>
				<div class="notice notice-warning"><p>
					<?php esc_html_e( 'Primero conecta la tienda con Mercado Libre.', 'stockpuente-sync-for-mercado-libre' ); ?>
					<a href="<?php echo esc_url( MLWS_Settings_Page::url() ); ?>"><?php esc_html_e( 'Ir a ajustes', 'stockpuente-sync-for-mercado-libre' ); ?></a>
				</p></div>
				<?php
				return;
			endif;
			?>

			<p style="max-width:820px">
				<?php esc_html_e( 'Elige qué productos publicar. Para cada uno, Mercado Libre propone la categoría a partir del título, y el plugin completa la marca, el SKU y los atributos que pueda. Revisa la categoría propuesta antes de publicar: puedes cambiarla escribiendo otro ID.', 'stockpuente-sync-for-mercado-libre' ); ?>
			</p>
			<p style="max-width:820px" class="description">
				<?php esc_html_e( 'Solo se incluyen productos simples, publicados y que todavía no estén en Mercado Libre.', 'stockpuente-sync-for-mercado-libre' ); ?>
			</p>

			<p>
				<label><?php esc_html_e( 'Precio mínimo', 'stockpuente-sync-for-mercado-libre' ); ?>
					<input type="number" id="mlws-min-price" min="0" step="1" value="<?php echo esc_attr( wc_format_decimal( $filters['min_price'] ) ); ?>" style="width:120px"></label>
			</p>

			<?php if ( ! is_wp_error( $categories ) && $categories ) : ?>
				<div style="display:flex;gap:24px;flex-wrap:wrap;margin-bottom:12px">
					<?php
					foreach ( array(
						'include' => __( 'Incluir solo estas categorías de WooCommerce (ninguna marcada = todas)', 'stockpuente-sync-for-mercado-libre' ),
						'exclude' => __( 'Excluir estas categorías de WooCommerce', 'stockpuente-sync-for-mercado-libre' ),
					) as $mode => $legend ) :
						?>
						<fieldset style="border:1px solid #c3c4c7;padding:8px 12px;min-width:260px;max-height:220px;overflow:auto;background:#fff">
							<legend><strong><?php echo esc_html( $legend ); ?></strong></legend>
							<?php foreach ( $categories as $term ) : ?>
								<label style="display:block">
									<input type="checkbox" class="mlws-cat-<?php echo esc_attr( $mode ); ?>" value="<?php echo esc_attr( $term->term_id ); ?>" <?php checked( in_array( (int) $term->term_id, $filters[ $mode ], true ) ); ?>>
									<?php echo esc_html( $term->name . ' (' . $term->count . ')' ); ?>
								</label>
							<?php endforeach; ?>
						</fieldset>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<p>
				<button type="button" class="button button-primary" id="mlws-analyze"><?php esc_html_e( 'Analizar productos', 'stockpuente-sync-for-mercado-libre' ); ?></button>
				<span id="mlws-bulk-status" style="margin-left:8px"></span>
			</p>

			<p><button type="button" class="button button-primary" id="mlws-publish" style="display:none"></button></p>

			<table class="widefat striped" id="mlws-bulk-table" style="display:none">
				<thead>
					<tr>
						<th style="width:30px"><input type="checkbox" id="mlws-check-all"></th>
						<th><?php esc_html_e( 'Producto', 'stockpuente-sync-for-mercado-libre' ); ?></th>
						<th><?php esc_html_e( 'Precio', 'stockpuente-sync-for-mercado-libre' ); ?></th>
						<th><?php esc_html_e( 'Categoría de Mercado Libre', 'stockpuente-sync-for-mercado-libre' ); ?></th>
						<th><?php esc_html_e( 'Estado', 'stockpuente-sync-for-mercado-libre' ); ?></th>
					</tr>
				</thead>
				<tbody></tbody>
			</table>
		</div>
		<?php
	}

	private static function check_permission() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'No tienes permiso.', 'stockpuente-sync-for-mercado-libre' ) ), 403 );
		}
	}

	/** Analiza una tanda de productos. */
	public static function ajax_preview() {
		check_ajax_referer( 'mlws_bulk', 'nonce' );
		self::check_permission();
		$page      = isset( $_POST['page'] ) ? max( 1, absint( $_POST['page'] ) ) : 1;
		$min_price = isset( $_POST['min_price'] ) ? (float) $_POST['min_price'] : 0;
		$include   = isset( $_POST['include'] ) ? array_filter( array_map( 'absint', (array) $_POST['include'] ) ) : array();
		$exclude   = isset( $_POST['exclude'] ) ? array_filter( array_map( 'absint', (array) $_POST['exclude'] ) ) : array();

		if ( 1 === $page ) {
			update_user_meta(
				get_current_user_id(),
				self::USER_META,
				array(
					'min_price' => $min_price,
					'include'   => array_values( $include ),
					'exclude'   => array_values( $exclude ),
				)
			);
		}

		$args = array(
			'status'   => 'publish',
			'type'     => 'simple',
			'limit'    => self::BATCH,
			'page'     => $page,
			'paginate' => true,
			'orderby'  => 'ID',
			'order'    => 'ASC',
		);
		if ( $include ) {
			// wc_get_products filtra por slug; un producto entra si está en cualquiera de las marcadas.
			$slugs = array();
			foreach ( $include as $term_id ) {
				$term = get_term( $term_id, 'product_cat' );
				if ( $term && ! is_wp_error( $term ) ) {
					$slugs[] = $term->slug;
				}
			}
			if ( $slugs ) {
				$args['category'] = $slugs;
			}
		}
		$query = wc_get_products( $args );

		$selected = array();
		foreach ( $query->products as $product ) {
			if ( (float) $product->get_price() < $min_price ) {
				continue;
			}
			// Se excluye si está en cualquiera de las categorías excluidas, aunque también esté en una incluida.
			if ( $exclude && array_intersect( $exclude, array_map( 'intval', $product->get_category_ids() ) ) ) {
				continue;
			}
			$selected[] = $product;
		}

		// El estado se pide a ML en este momento, sin depender de que haya llegado el aviso.
		$updated = MLWS_Item_Status::refresh( $selected );
		$rows    = array();
		foreach ( $selected as $product ) {
			$row          = self::describe( $product );
			$row['stale'] = 'published' === $row['state'] && ! in_array( $product->get_id(), $updated, true );
			$rows[]       = $row;
		}

		wp_send_json_success(
			array(
				'rows'    => $rows,
				'checked' => count( $query->products ),
				'total'   => (int) $query->total,
				'done'    => $page >= (int) $query->max_num_pages,
			)
		);
	}

	/** Estado de un producto para la tabla. */
	private static function describe( WC_Product $product ) {
		$row = array(
			'id'       => $product->get_id(),
			'name'     => $product->get_name(),
			'sku'      => $product->get_sku(),
			'price'    => wc_format_decimal( $product->get_price(), wc_get_price_decimals() ),
			'edit'     => get_edit_post_link( $product->get_id(), 'raw' ),
			'category' => '',
			'cat_name' => '',
			'state'    => 'missing',
			'missing'  => array(),
			'warnings' => array(),
		);

		if ( $product->get_meta( '_mlws_item_id' ) ) {
			$row['state']     = 'published';
			$row['status']    = MLWS_Item_Status::describe( $product->get_id() );
			$row['permalink'] = esc_url_raw( (string) $product->get_meta( '_mlws_permalink' ) );
			return $row;
		}

		$suggestion      = self::suggestion( $product );
		$row['category'] = $suggestion['category'];
		$row['cat_name'] = $suggestion['name'];
		$row['missing']  = MLWS_Product_Mapper::missing_fields( $product, $suggestion['category'], $suggestion['attributes'] );
		$row['state']    = $row['missing'] ? 'missing' : 'ready';
		$row['warnings'] = MLWS_Product_Mapper::picture_warnings( $product );
		return $row;
	}

	/**
	 * Categoría y atributos a usar: los guardados en el producto si existen; si no,
	 * la sugerencia guardada o, la primera vez, la del clasificador de ML.
	 */
	private static function suggestion( WC_Product $product ) {
		$saved = (string) $product->get_meta( '_mlws_category_id' );
		$attrs = (array) $product->get_meta( self::META_ATTRS );

		if ( '' !== $saved ) {
			return array(
				'category'   => $saved,
				'name'       => '',
				'attributes' => $attrs,
			);
		}

		$category = (string) $product->get_meta( self::META_CAT );
		if ( '' === $category ) {
			$prediction = MLWS_Product_Mapper::predict( $product->get_name() );
			if ( is_wp_error( $prediction ) ) {
				return array(
					'category'   => '',
					'name'       => '',
					'attributes' => array(),
				);
			}
			$category = $prediction['category_id'];
			$attrs    = $prediction['attributes'];
			update_post_meta( $product->get_id(), self::META_CAT, $category );
			update_post_meta( $product->get_id(), self::META_NAME, $prediction['name'] );
			update_post_meta( $product->get_id(), self::META_ATTRS, $attrs );

			// El objeto $product se cargó antes de guardar: se devuelve el nombre directamente.
			return array(
				'category'   => $category,
				'name'       => $prediction['name'],
				'attributes' => $attrs,
			);
		}

		return array(
			'category'   => $category,
			'name'       => (string) $product->get_meta( self::META_NAME ),
			'attributes' => $attrs,
		);
	}

	/** El usuario corrige la categoría propuesta de un producto. */
	public static function ajax_set_category() {
		check_ajax_referer( 'mlws_bulk', 'nonce' );
		self::check_permission();
		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$category   = isset( $_POST['category'] ) ? strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', sanitize_text_field( wp_unslash( $_POST['category'] ) ) ) ) : '';
		$product    = $product_id ? wc_get_product( $product_id ) : null;

		if ( ! $product || $product->get_meta( '_mlws_item_id' ) || '' === $category ) {
			wp_send_json_error( array( 'message' => __( 'No se puede cambiar la categoría de este producto.', 'stockpuente-sync-for-mercado-libre' ) ) );
		}

		$info = MLWS_Product_Mapper::category_info( $category );
		if ( is_wp_error( $info ) ) {
			wp_send_json_error( array( 'message' => $info->get_error_message() ) );
		}

		// Si ya tenía categoría guardada en la ficha, se actualiza ahí; si no, en la sugerencia.
		if ( $product->get_meta( '_mlws_category_id' ) ) {
			update_post_meta( $product_id, '_mlws_category_id', $category );
		} else {
			update_post_meta( $product_id, self::META_CAT, $category );
			update_post_meta( $product_id, self::META_NAME, $info['path'] );
		}

		wp_send_json_success( self::describe( wc_get_product( $product_id ) ) );
	}

	/** Guarda la categoría y los atributos sugeridos y encola la publicación. */
	public static function ajax_publish() {
		check_ajax_referer( 'mlws_bulk', 'nonce' );
		self::check_permission();
		$ids = isset( $_POST['ids'] ) ? array_slice( array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ), 0, self::MAX_IDS ) : array();

		$queued  = 0;
		$skipped = array();
		foreach ( $ids as $id ) {
			$product = $id ? wc_get_product( $id ) : null;
			if ( ! $product || ! $product->is_type( 'simple' ) || $product->get_meta( '_mlws_item_id' ) ) {
				continue;
			}

			$suggestion = self::suggestion( $product );
			$missing    = MLWS_Product_Mapper::missing_fields( $product, $suggestion['category'], $suggestion['attributes'] );
			if ( $missing ) {
				$skipped[] = $product->get_name();
				continue;
			}

			// Lo que el usuario ya llenó en la ficha tiene prioridad sobre lo sugerido.
			// Lo que viene de los atributos de Woo no se copia: se lee al publicar.
			$saved_attrs = array_filter( (array) $product->get_meta( '_mlws_attributes' ), 'strlen' );
			$info        = MLWS_Product_Mapper::category_info( $suggestion['category'] );
			$from_woo    = is_array( $info ) ? MLWS_Product_Mapper::woo_attributes( $product, $info ) : array();
			update_post_meta( $id, '_mlws_attributes', $saved_attrs + array_diff_key( $suggestion['attributes'], $from_woo ) );
			update_post_meta( $id, '_mlws_category_id', $suggestion['category'] );
			update_post_meta( $id, '_mlws_enabled', 'yes' );

			MLWS_Sync_Queue::enqueue( $id, $queued * self::STAGGER );
			++$queued;
		}

		MLWS_Logger::log( sprintf( 'Publicación en bloque: %d productos en cola, %d omitidos.', $queued, count( $skipped ) ) );
		wp_send_json_success(
			array(
				'queued'  => $queued,
				'skipped' => $skipped,
			)
		);
	}
}
