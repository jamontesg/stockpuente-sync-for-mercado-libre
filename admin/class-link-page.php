<?php
/**
 * Página WooCommerce > Vincular con ML: lista las publicaciones que ya existen en
 * Mercado Libre y permite vincularlas con productos de Woo (por SKU o a mano).
 *
 * @package stockpuente-sync-for-mercado-libre
 */

defined( 'ABSPATH' ) || exit;

class MLWS_Link_Page {

	const SLUG = 'mlws-link';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_mlws_scan_listings', array( __CLASS__, 'ajax_scan' ) );
		add_action( 'wp_ajax_mlws_link', array( __CLASS__, 'ajax_link' ) );
	}

	public static function url() {
		return admin_url( 'admin.php?page=' . self::SLUG );
	}

	public static function menu() {
		add_submenu_page( 'woocommerce', __( 'Vincular con ML', 'stockpuente-sync-for-mercado-libre' ), __( 'Vincular con ML', 'stockpuente-sync-for-mercado-libre' ), 'manage_woocommerce', self::SLUG, array( __CLASS__, 'render' ) );
	}

	public static function assets( $hook ) {
		if ( 'woocommerce_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_script( 'mlws-link', MLWS_URL . 'admin/assets/link-page.js', array( 'jquery' ), MLWS_VERSION, true );
		wp_localize_script(
			'mlws-link',
			'mlwsLink',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'mlws_link' ),
				'i18n'    => array(
					/* translators: 1: publicaciones leídas, 2: total de publicaciones */
					'scanning'     => __( 'Leyendo publicaciones… %1$d de %2$d', 'stockpuente-sync-for-mercado-libre' ),
					/* translators: %d: cantidad de publicaciones */
					'done'         => __( 'Listo: %d publicaciones.', 'stockpuente-sync-for-mercado-libre' ),
					'linked'       => __( 'Vinculado', 'stockpuente-sync-for-mercado-libre' ),
					'skuMatch'     => __( 'Coincide por SKU', 'stockpuente-sync-for-mercado-libre' ),
					'none'         => __( 'Sin coincidencia', 'stockpuente-sync-for-mercado-libre' ),
					'unsupported'  => __( 'No se puede vincular', 'stockpuente-sync-for-mercado-libre' ),
					'link'         => __( 'Vincular', 'stockpuente-sync-for-mercado-libre' ),
					'manualPh'     => __( 'ID o SKU del producto en Woo', 'stockpuente-sync-for-mercado-libre' ),
					'confirmOne'   => __( 'Al vincular, Woo reemplaza en Mercado Libre el precio, el stock y las fotos de esta publicación. ¿Continuar?', 'stockpuente-sync-for-mercado-libre' ),
					/* translators: %d: cantidad de publicaciones */
					'confirmAll'   => __( 'Se vincularán %d publicaciones por SKU. Woo reemplazará en Mercado Libre su precio, stock y fotos. ¿Continuar?', 'stockpuente-sync-for-mercado-libre' ),
					/* translators: %d: cantidad de coincidencias */
					'linkAll'      => __( 'Vincular todas las coincidencias por SKU (%d)', 'stockpuente-sync-for-mercado-libre' ),
				),
			)
		);
	}

	public static function render() {
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Vincular publicaciones existentes', 'stockpuente-sync-for-mercado-libre' ); ?></h1>

			<?php if ( ! MLWS_OAuth::is_connected() ) : ?>
				<div class="notice notice-warning"><p>
					<?php esc_html_e( 'Primero conecta la tienda con Mercado Libre.', 'stockpuente-sync-for-mercado-libre' ); ?>
					<a href="<?php echo esc_url( MLWS_Settings_Page::url() ); ?>"><?php esc_html_e( 'Ir a ajustes', 'stockpuente-sync-for-mercado-libre' ); ?></a>
				</p></div>
			<?php return; endif; ?>

			<p style="max-width:820px">
				<?php esc_html_e( 'Si ya vendes en Mercado Libre, vincula cada publicación con su producto de WooCommerce para no duplicarla. No se importa nada: WooCommerce sigue siendo tu catálogo y, al vincular, reemplaza en Mercado Libre el precio, el stock y las fotos.', 'stockpuente-sync-for-mercado-libre' ); ?>
			</p>
			<p style="max-width:820px" class="description">
				<?php esc_html_e( 'La coincidencia automática usa el SKU: el campo "SKU" de la publicación en Mercado Libre debe ser igual al SKU del producto en Woo.', 'stockpuente-sync-for-mercado-libre' ); ?>
			</p>

			<p>
				<button type="button" class="button button-primary" id="mlws-scan"><?php esc_html_e( 'Buscar mis publicaciones', 'stockpuente-sync-for-mercado-libre' ); ?></button>
				<button type="button" class="button" id="mlws-link-all" style="display:none"></button>
				<span id="mlws-scan-status" style="margin-left:8px"></span>
			</p>

			<p id="mlws-filters" style="display:none">
				<label><input type="checkbox" data-state="sku_match" checked> <?php esc_html_e( 'Coinciden por SKU', 'stockpuente-sync-for-mercado-libre' ); ?></label>&nbsp;
				<label><input type="checkbox" data-state="none" checked> <?php esc_html_e( 'Sin coincidencia', 'stockpuente-sync-for-mercado-libre' ); ?></label>&nbsp;
				<label><input type="checkbox" data-state="linked"> <?php esc_html_e( 'Ya vinculadas', 'stockpuente-sync-for-mercado-libre' ); ?></label>&nbsp;
				<label><input type="checkbox" data-state="unsupported"> <?php esc_html_e( 'No soportadas', 'stockpuente-sync-for-mercado-libre' ); ?></label>
			</p>

			<table class="widefat striped" id="mlws-listings" style="display:none">
				<thead>
					<tr>
						<th style="width:60px"></th>
						<th><?php esc_html_e( 'Publicación en Mercado Libre', 'stockpuente-sync-for-mercado-libre' ); ?></th>
						<th>SKU</th>
						<th><?php esc_html_e( 'Precio / stock en ML', 'stockpuente-sync-for-mercado-libre' ); ?></th>
						<th><?php esc_html_e( 'Producto en Woo', 'stockpuente-sync-for-mercado-libre' ); ?></th>
						<th><?php esc_html_e( 'Acción', 'stockpuente-sync-for-mercado-libre' ); ?></th>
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

	public static function ajax_scan() {
		check_ajax_referer( 'mlws_link', 'nonce' );
		self::check_permission();
		$scroll_id = isset( $_POST['scroll_id'] ) ? sanitize_text_field( wp_unslash( $_POST['scroll_id'] ) ) : '';
		$page      = MLWS_Linker::scan_page( $scroll_id );
		if ( is_wp_error( $page ) ) {
			wp_send_json_error( array( 'message' => $page->get_error_message() ) );
		}
		wp_send_json_success( $page );
	}

	public static function ajax_link() {
		check_ajax_referer( 'mlws_link', 'nonce' );
		self::check_permission();
		$item_id = isset( $_POST['item_id'] ) ? strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', sanitize_text_field( wp_unslash( $_POST['item_id'] ) ) ) ) : '';
		$target  = isset( $_POST['product'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['product'] ) ) ) : '';

		// Se acepta el ID del producto o su SKU.
		$product_id = ctype_digit( $target ) && wc_get_product( (int) $target ) ? (int) $target : wc_get_product_id_by_sku( $target );

		if ( ! $item_id || ! $product_id ) {
			wp_send_json_error( array( 'message' => __( 'No encontré ese producto en Woo (usa su ID o su SKU).', 'stockpuente-sync-for-mercado-libre' ) ) );
		}

		$result = MLWS_Linker::link( $item_id, $product_id );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( $result );
	}
}
