<?php
/**
 * Caja "Mercado Libre" en la edición del producto y columna en el listado.
 *
 * @package stockpuente-sync-for-mercado-libre
 */

defined( 'ABSPATH' ) || exit;

class MLWS_Product_Metabox {

	public static function init() {
		add_action( 'add_meta_boxes_product', array( __CLASS__, 'add' ) );
		// Prioridad 5: guardamos antes de que WooCommerce llame a $product->save(),
		// así la sincronización que dispara ese save ya ve los datos nuevos.
		add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save' ), 5 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_mlws_predict_category', array( __CLASS__, 'ajax_predict_category' ) );
		add_action( 'wp_ajax_mlws_category_attributes', array( __CLASS__, 'ajax_category_attributes' ) );
		add_action( 'wp_ajax_mlws_sync_now', array( __CLASS__, 'ajax_sync_now' ) );
		add_action( 'wp_ajax_mlws_unlink', array( __CLASS__, 'ajax_unlink' ) );
		add_filter( 'manage_edit-product_columns', array( __CLASS__, 'column' ) );
		add_action( 'manage_product_posts_custom_column', array( __CLASS__, 'column_content' ), 10, 2 );
	}

	public static function add() {
		add_meta_box( 'mlws-product', 'Mercado Libre', array( __CLASS__, 'render' ), 'product', 'normal', 'default' );
	}

	public static function assets( $hook ) {
		global $post;
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! $post || 'product' !== $post->post_type ) {
			return;
		}
		wp_enqueue_script( 'mlws-product', MLWS_URL . 'admin/assets/product-metabox.js', array( 'jquery' ), MLWS_VERSION, true );
		wp_localize_script(
			'mlws-product',
			'mlwsProduct',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'mlws_product' ),
				'productId' => $post->ID,
				'i18n'      => array(
					'loading'    => __( 'Cargando…', 'stockpuente-sync-for-mercado-libre' ),
					'noResults'  => __( 'Sin sugerencias. Escribe el ID de la categoría a mano.', 'stockpuente-sync-for-mercado-libre' ),
					'noRequired' => __( 'Esta categoría no pide atributos obligatorios.', 'stockpuente-sync-for-mercado-libre' ),
					/* translators: %s: valor del atributo en WooCommerce */
					'fromWoo'    => __( 'Desde WooCommerce: %s', 'stockpuente-sync-for-mercado-libre' ),
					'saveFirst'  => __( 'Guarda el producto antes de sincronizar.', 'stockpuente-sync-for-mercado-libre' ),
					'confirmUnlink' => __( 'El producto dejará de sincronizarse con esta publicación. La publicación en Mercado Libre no se borra. ¿Continuar?', 'stockpuente-sync-for-mercado-libre' ),
				),
			)
		);
	}

	public static function render( $post ) {
		$product = wc_get_product( $post->ID );
		if ( ! $product ) {
			return;
		}
		wp_nonce_field( 'mlws_save_product', 'mlws_nonce' );

		$enabled     = 'yes' === $product->get_meta( '_mlws_enabled' );
		$category    = (string) $product->get_meta( '_mlws_category_id' );
		$attributes  = (array) $product->get_meta( '_mlws_attributes' );
		$item_id     = (string) $product->get_meta( '_mlws_item_id' );
		$error       = (string) $product->get_meta( '_mlws_last_error' );
		$last_sync   = (int) $product->get_meta( '_mlws_last_sync' );
		$item_status = MLWS_Item_Status::describe( $product->get_id() );
		?>
		<?php if ( ! MLWS_OAuth::is_connected() ) : ?>
			<p class="notice notice-warning inline" style="padding:8px">
				<?php esc_html_e( 'La tienda no está conectada con Mercado Libre.', 'stockpuente-sync-for-mercado-libre' ); ?>
				<a href="<?php echo esc_url( MLWS_Settings_Page::url() ); ?>"><?php esc_html_e( 'Conectar', 'stockpuente-sync-for-mercado-libre' ); ?></a>
			</p>
		<?php endif; ?>

		<?php if ( ! $product->is_type( 'simple' ) ) : ?>
			<p><em><?php esc_html_e( 'Por ahora solo se sincronizan productos simples. Los productos variables llegarán en una próxima versión.', 'stockpuente-sync-for-mercado-libre' ); ?></em></p>
		<?php endif; ?>

		<p>
			<label><input type="checkbox" name="mlws_enabled" value="yes" <?php checked( $enabled ); ?>>
			<strong><?php esc_html_e( 'Publicar y sincronizar en Mercado Libre', 'stockpuente-sync-for-mercado-libre' ); ?></strong></label>
		</p>

		<?php if ( $item_id ) : ?>
			<p>
				<?php esc_html_e( 'Publicación:', 'stockpuente-sync-for-mercado-libre' ); ?>
				<a href="<?php echo esc_url( $product->get_meta( '_mlws_permalink' ) ); ?>" target="_blank" rel="noopener"><code><?php echo esc_html( $item_id ); ?></code></a>
				· <?php esc_html_e( 'Estado:', 'stockpuente-sync-for-mercado-libre' ); ?> <strong<?php echo $item_status['problem'] ? ' style="color:#b32d2e"' : ''; ?>><?php echo esc_html( $item_status['label'] ); ?></strong>
				<?php if ( $item_status['reason'] ) : ?>
					(<?php echo esc_html( $item_status['reason'] ); ?>)
				<?php endif; ?>
				<?php if ( $last_sync ) : ?>
					·
					<?php
					/* translators: %s: fecha y hora de la última sincronización */
					echo esc_html( sprintf( __( 'Última sincronización: %s', 'stockpuente-sync-for-mercado-libre' ), wp_date( 'Y-m-d H:i', $last_sync ) ) );
					?>
				<?php endif; ?>
			</p>
			<?php $unlink_help = __( 'Separa este producto de su publicación y detiene la sincronización. La publicación no se borra de Mercado Libre. Úsalo para volver a publicar el producto, por ejemplo con otra categoría.', 'stockpuente-sync-for-mercado-libre' ); ?>
			<p>
				<button type="button" class="button" id="mlws-unlink" style="color:#b32d2e;border-color:#b32d2e" title="<?php echo esc_attr( $unlink_help ); ?>">
					<span class="dashicons dashicons-editor-unlink" style="vertical-align:text-bottom" aria-hidden="true"></span>
					<?php esc_html_e( 'Desvincular', 'stockpuente-sync-for-mercado-libre' ); ?>
				</button>
				<?php echo wp_kses_post( wc_help_tip( $unlink_help ) ); ?>
			</p>
		<?php else : ?>
			<p class="description">
				<?php esc_html_e( '¿Este producto ya está publicado en Mercado Libre?', 'stockpuente-sync-for-mercado-libre' ); ?>
				<a href="<?php echo esc_url( MLWS_Link_Page::url() ); ?>"><?php esc_html_e( 'Vincúlalo en vez de crear otra publicación', 'stockpuente-sync-for-mercado-libre' ); ?></a>.
			</p>
		<?php endif; ?>

		<?php $ignored = $item_id ? (string) get_transient( self::category_notice_key( $product->get_id() ) ) : ''; ?>
		<?php if ( '' !== $ignored ) : ?>
			<?php delete_transient( self::category_notice_key( $product->get_id() ) ); ?>
			<div class="notice notice-error inline" style="padding:8px">
				<?php
				printf(
					/* translators: 1: categoría que se intentó guardar, 2: categoría de la publicación */
					esc_html__( 'No se guardó la categoría %1$s: el producto ya se había publicado con %2$s. Para cambiarla, finaliza la publicación en Mercado Libre, pulsa "Desvincular" y elige la categoría de nuevo.', 'stockpuente-sync-for-mercado-libre' ),
					'<strong>' . esc_html( $ignored ) . '</strong>',
					'<strong>' . esc_html( $category ) . '</strong>'
				);
				?>
			</div>
		<?php endif; ?>

		<?php
		// Antes de publicar: mostrar todo lo que falta de una vez.
		$missing = ( ! $item_id && $product->is_type( 'simple' ) ) ? MLWS_Product_Mapper::missing_fields( $product ) : array();
		?>
		<?php if ( $missing ) : ?>
			<div class="notice notice-warning inline" style="padding:8px">
				<strong><?php esc_html_e( 'Para publicar en Mercado Libre falta:', 'stockpuente-sync-for-mercado-libre' ); ?></strong>
				<ul style="list-style:disc;margin:4px 0 0 20px">
					<?php foreach ( $missing as $field ) : ?>
						<li><?php echo esc_html( $field ); ?></li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php elseif ( $error ) : ?>
			<div class="notice notice-error inline" style="padding:8px"><strong><?php esc_html_e( 'Error de Mercado Libre:', 'stockpuente-sync-for-mercado-libre' ); ?></strong> <?php echo esc_html( $error ); ?></div>
		<?php endif; ?>

		<?php $picture_warnings = $product->is_type( 'simple' ) ? MLWS_Product_Mapper::picture_warnings( $product ) : array(); ?>
		<?php if ( $picture_warnings ) : ?>
			<div class="notice notice-info inline" style="padding:8px">
				<strong><?php esc_html_e( 'Imágenes:', 'stockpuente-sync-for-mercado-libre' ); ?></strong>
				<ul style="list-style:disc;margin:4px 0 0 20px">
					<?php foreach ( $picture_warnings as $warning ) : ?>
						<li><?php echo esc_html( $warning ); ?></li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>

		<p>
			<label for="mlws_category_id"><strong><?php esc_html_e( 'Categoría de Mercado Libre', 'stockpuente-sync-for-mercado-libre' ); ?></strong></label><br>
			<input type="text" id="mlws_category_id" name="mlws_category_id" value="<?php echo esc_attr( $category ); ?>" placeholder="MCO1234" <?php disabled( (bool) $item_id ); ?> style="width:140px">
			<button type="button" class="button" id="mlws-predict" <?php disabled( (bool) $item_id ); ?>><?php esc_html_e( 'Sugerir según el título', 'stockpuente-sync-for-mercado-libre' ); ?></button>
			<span id="mlws-category-name" class="description"></span>
			<?php if ( $item_id ) : ?>
				<br><span class="description"><?php esc_html_e( 'La categoría no se puede cambiar en una publicación existente.', 'stockpuente-sync-for-mercado-libre' ); ?></span>
			<?php endif; ?>
		</p>
		<div id="mlws-predictions"></div>

		<h4 style="margin-bottom:4px"><?php esc_html_e( 'Atributos obligatorios', 'stockpuente-sync-for-mercado-libre' ); ?></h4>
		<p class="description" style="margin-top:0"><?php esc_html_e( 'El SKU, el GTIN y la marca de WooCommerce se envían solos, igual que los atributos del producto que se llamen como los de esta tabla. Lo que escribas aquí tiene prioridad.', 'stockpuente-sync-for-mercado-libre' ); ?></p>
		<table class="widefat striped" id="mlws-attributes" style="max-width:700px">
			<tbody>
			<?php foreach ( $attributes as $id => $value ) : ?>
				<tr data-id="<?php echo esc_attr( $id ); ?>">
					<td style="width:40%"><code><?php echo esc_html( $id ); ?></code></td>
					<td><input type="text" class="regular-text" name="mlws_attributes[<?php echo esc_attr( $id ); ?>]" value="<?php echo esc_attr( $value ); ?>"></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<p style="margin-top:12px">
			<button type="button" class="button" id="mlws-sync-now"><?php esc_html_e( 'Sincronizar ahora', 'stockpuente-sync-for-mercado-libre' ); ?></button>
			<span id="mlws-sync-result"></span>
		</p>
		<?php
	}

	public static function save( $product_id ) {
		if ( ! isset( $_POST['mlws_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mlws_nonce'] ) ), 'mlws_save_product' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_product', $product_id ) ) {
			return;
		}

		update_post_meta( $product_id, '_mlws_enabled', isset( $_POST['mlws_enabled'] ) ? 'yes' : 'no' );

		if ( isset( $_POST['mlws_category_id'] ) ) {
			$category = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', sanitize_text_field( wp_unslash( $_POST['mlws_category_id'] ) ) ) );
			if ( ! get_post_meta( $product_id, '_mlws_item_id', true ) ) {
				update_post_meta( $product_id, '_mlws_category_id', $category );
			} elseif ( $category !== (string) get_post_meta( $product_id, '_mlws_category_id', true ) ) {
				// Se publicó mientras la página estaba abierta: el cambio no se puede aplicar.
				set_transient( self::category_notice_key( $product_id ), $category, HOUR_IN_SECONDS );
			}
		}

		$attributes = array();
		if ( isset( $_POST['mlws_attributes'] ) && is_array( $_POST['mlws_attributes'] ) ) {
			foreach ( wp_unslash( $_POST['mlws_attributes'] ) as $id => $value ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				$id = strtoupper( preg_replace( '/[^A-Za-z0-9_]/', '', (string) $id ) );
				if ( $id ) {
					$attributes[ $id ] = sanitize_text_field( (string) $value );
				}
			}
		}
		update_post_meta( $product_id, '_mlws_attributes', $attributes );
	}

	private static function category_notice_key( $product_id ) {
		return 'mlws_cat_ignored_' . get_current_user_id() . '_' . (int) $product_id;
	}

	private static function check_permission() {
		if ( ! current_user_can( 'edit_products' ) ) {
			wp_send_json_error( array( 'message' => __( 'No tienes permiso.', 'stockpuente-sync-for-mercado-libre' ) ), 403 );
		}
	}

	/** Sugerencias de categoría con el predictor de ML. */
	public static function ajax_predict_category() {
		check_ajax_referer( 'mlws_product', 'nonce' );
		self::check_permission();
		$title = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		if ( '' === $title ) {
			wp_send_json_success( array() );
		}
		$result = MLWS_API::get( '/sites/' . MLWS_Settings::site() . '/domain_discovery/search', array( 'limit' => 5, 'q' => $title ), MLWS_OAuth::is_connected() );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		$out = array();
		foreach ( $result as $row ) {
			if ( ! empty( $row['category_id'] ) ) {
				$suggested = array();
				foreach ( (array) ( $row['attributes'] ?? array() ) as $attr ) {
					if ( ! empty( $attr['id'] ) && isset( $attr['value_name'] ) ) {
						$suggested[ $attr['id'] ] = (string) $attr['value_name'];
					}
				}
				$out[] = array(
					'id'         => $row['category_id'],
					'name'       => ( $row['domain_name'] ?? '' ) . ' › ' . ( $row['category_name'] ?? '' ),
					'attributes' => (object) $suggested,
				);
			}
		}
		wp_send_json_success( $out );
	}

	/** Nombre de la categoría y sus atributos obligatorios. */
	public static function ajax_category_attributes() {
		check_ajax_referer( 'mlws_product', 'nonce' );
		self::check_permission();
		$category = isset( $_POST['category'] ) ? strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', sanitize_text_field( wp_unslash( $_POST['category'] ) ) ) ) : '';
		if ( '' === $category ) {
			wp_send_json_error( array( 'message' => 'Sin categoría.' ) );
		}

		$data = MLWS_Product_Mapper::category_info( $category );
		if ( is_wp_error( $data ) ) {
			wp_send_json_error( array( 'message' => $data->get_error_message() ) );
		}

		// Valores que ya están en los atributos de Woo, para mostrarlos en la tabla.
		$product_id  = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$product     = $product_id && current_user_can( 'edit_product', $product_id ) ? wc_get_product( $product_id ) : null;
		$data['woo'] = (object) ( $product ? MLWS_Product_Mapper::woo_attributes( $product, $data ) : array() );

		wp_send_json_success( $data );
	}

	public static function ajax_sync_now() {
		check_ajax_referer( 'mlws_product', 'nonce' );
		self::check_permission();
		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		if ( ! $product_id || ! current_user_can( 'edit_product', $product_id ) ) {
			wp_send_json_error( array( 'message' => __( 'No tienes permiso.', 'stockpuente-sync-for-mercado-libre' ) ), 403 );
		}
		if ( 'yes' !== get_post_meta( $product_id, '_mlws_enabled', true ) ) {
			wp_send_json_error( array( 'message' => __( 'Marca "Publicar y sincronizar" y guarda el producto primero.', 'stockpuente-sync-for-mercado-libre' ) ) );
		}
		$result = MLWS_Sync_Queue::sync( $product_id, true );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success(
			array(
				'message'   => __( 'Sincronizado.', 'stockpuente-sync-for-mercado-libre' ),
				'item_id'   => get_post_meta( $product_id, '_mlws_item_id', true ),
				'permalink' => get_post_meta( $product_id, '_mlws_permalink', true ),
			)
		);
	}

	public static function ajax_unlink() {
		check_ajax_referer( 'mlws_product', 'nonce' );
		self::check_permission();
		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		if ( ! $product_id || ! current_user_can( 'edit_product', $product_id ) ) {
			wp_send_json_error( array( 'message' => __( 'No tienes permiso.', 'stockpuente-sync-for-mercado-libre' ) ), 403 );
		}
		MLWS_Linker::unlink( $product_id );
		wp_send_json_success();
	}

	public static function column( $columns ) {
		$columns['mlws'] = 'Mercado Libre';
		return $columns;
	}

	public static function column_content( $column, $post_id ) {
		if ( 'mlws' !== $column ) {
			return;
		}
		if ( 'yes' !== get_post_meta( $post_id, '_mlws_enabled', true ) ) {
			echo '<span aria-hidden="true">—</span>';
			return;
		}
		$error   = get_post_meta( $post_id, '_mlws_last_error', true );
		$item_id = get_post_meta( $post_id, '_mlws_item_id', true );
		$status  = $item_id ? MLWS_Item_Status::describe( $post_id ) : null;
		if ( $status && $status['problem'] ) {
			echo '<a style="color:#b32d2e" href="' . esc_url( get_post_meta( $post_id, '_mlws_permalink', true ) ) . '" title="' . esc_attr( $status['reason'] ) . '" target="_blank" rel="noopener">⚠ ' . esc_html( $status['label'] ) . '</a>';
		} elseif ( $error ) {
			echo '<span style="color:#b32d2e" title="' . esc_attr( $error ) . '">⚠ ' . esc_html__( 'Error', 'stockpuente-sync-for-mercado-libre' ) . '</span>';
		} elseif ( $item_id ) {
			echo '<a href="' . esc_url( get_post_meta( $post_id, '_mlws_permalink', true ) ) . '" target="_blank" rel="noopener">' . esc_html( $status['label'] ) . '</a>';
		} else {
			esc_html_e( 'Pendiente', 'stockpuente-sync-for-mercado-libre' );
		}
	}
}
