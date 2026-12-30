<?php
/**
 * Página WooCommerce > Mercado Libre: credenciales, conexión y opciones.
 *
 * @package stockpuente-sync-for-mercado-libre
 */

defined( 'ABSPATH' ) || exit;

class MLWS_Settings_Page {

	const SLUG = 'mlws-settings';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_notices', array( __CLASS__, 'reauth_notice' ) );
	}

	public static function url() {
		return admin_url( 'admin.php?page=' . self::SLUG );
	}

	public static function menu() {
		add_submenu_page( 'woocommerce', 'Mercado Libre', 'Mercado Libre', 'manage_woocommerce', self::SLUG, array( __CLASS__, 'render' ) );
	}

	public static function register() {
		register_setting(
			'mlws',
			MLWS_Settings::OPTION,
			array( 'sanitize_callback' => array( __CLASS__, 'sanitize' ) )
		);
	}

	public static function sanitize( $input ) {
		$current = MLWS_Settings::all();
		$input   = (array) $input;

		$out = array(
			'client_id'       => preg_replace( '/\D/', '', (string) ( $input['client_id'] ?? '' ) ),
			// Si el campo llega vacío, se conserva el secreto guardado.
			'client_secret'   => '' !== trim( (string) ( $input['client_secret'] ?? '' ) ) ? sanitize_text_field( $input['client_secret'] ) : $current['client_secret'],
			'site_id'         => array_key_exists( (string) ( $input['site_id'] ?? '' ), MLWS_Settings::SITES ) ? $input['site_id'] : 'MCO',
			'listing_type_id' => in_array( $input['listing_type_id'] ?? '', array( 'gold_special', 'gold_pro', 'free' ), true ) ? $input['listing_type_id'] : 'gold_special',
			'condition'       => in_array( $input['condition'] ?? '', array( 'new', 'used' ), true ) ? $input['condition'] : 'new',
			'price_markup'    => max( -50, min( 200, (float) ( $input['price_markup'] ?? 0 ) ) ),
			'unmanaged_stock' => max( 1, (int) ( $input['unmanaged_stock'] ?? 1 ) ),
			'kit_categories'  => array_values( array_filter( array_map( 'absint', (array) ( $input['kit_categories'] ?? array() ) ) ) ),
		);

		// Cambiar de app invalida los tokens de la anterior.
		if ( $out['client_id'] !== $current['client_id'] && $current['client_id'] ) {
			delete_option( MLWS_Settings::TOKENS );
			delete_option( MLWS_Settings::ACCOUNT );
		}

		return $out;
	}

	/** Solo en el escritorio, Plugins, productos y las pantallas de WooCommerce. */
	public static function reauth_notice() {
		$screen = get_current_screen();
		$id     = $screen ? $screen->id : '';
		if ( ! in_array( $id, array( 'dashboard', 'plugins', 'product', 'edit-product' ), true ) && false === strpos( $id, 'woocommerce' ) ) {
			return;
		}
		if ( get_option( MLWS_OAuth::NEEDS_AUTH ) && current_user_can( 'manage_woocommerce' ) ) {
			printf(
				'<div class="notice notice-error is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
				esc_html__( 'Se perdió la conexión con Mercado Libre y la sincronización está detenida.', 'stockpuente-sync-for-mercado-libre' ),
				esc_url( self::url() ),
				esc_html__( 'Volver a conectar', 'stockpuente-sync-for-mercado-libre' )
			);
		}
	}

	private static function notice_text( $code ) {
		$texts = array(
			'connected'           => array( 'success', __( 'Conectado con Mercado Libre.', 'stockpuente-sync-for-mercado-libre' ) ),
			'disconnected'        => array( 'success', __( 'Desconectado.', 'stockpuente-sync-for-mercado-libre' ) ),
			'missing_credentials' => array( 'error', __( 'Primero guarda el Client ID y el Client Secret.', 'stockpuente-sync-for-mercado-libre' ) ),
			'invalid_state'       => array( 'error', __( 'La solicitud expiró o no es válida. Inténtalo de nuevo.', 'stockpuente-sync-for-mercado-libre' ) ),
			'denied'              => array( 'error', __( 'Se canceló la autorización en Mercado Libre.', 'stockpuente-sync-for-mercado-libre' ) ),
			'token_error'         => array( 'error', __( 'Mercado Libre rechazó la conexión. Revisa el Client Secret y la URI de redirect. Hay detalles en WooCommerce > Estado > Registros.', 'stockpuente-sync-for-mercado-libre' ) ),
		);
		return isset( $texts[ $code ] ) ? $texts[ $code ] : null;
	}

	public static function render() {
		$s       = MLWS_Settings::all();
		$account = MLWS_Settings::account();
		$tokens  = (array) get_option( MLWS_Settings::TOKENS, array() );
		$notice  = isset( $_GET['mlws_notice'] ) ? self::notice_text( sanitize_key( $_GET['mlws_notice'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification
		?>
		<div class="wrap">
			<h1>StockPuente</h1>

			<?php if ( $notice ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notice[0] ); ?> is-dismissible"><p><?php echo esc_html( $notice[1] ); ?></p></div>
			<?php endif; ?>

			<?php if ( ! is_ssl() ) : ?>
				<div class="notice notice-warning"><p><?php esc_html_e( 'Tu sitio no usa HTTPS. Mercado Libre exige HTTPS para la URI de redirect y las notificaciones.', 'stockpuente-sync-for-mercado-libre' ); ?></p></div>
			<?php endif; ?>

			<div class="card" style="max-width:820px">
				<h2><?php esc_html_e( '1. Crea tu app en Mercado Libre', 'stockpuente-sync-for-mercado-libre' ); ?></h2>
				<ol>
					<li>
						<?php
						printf(
							/* translators: %s: dirección del DevCenter de Mercado Libre */
							wp_kses_post( __( 'Entra a <a href="%s" target="_blank" rel="noopener">developers.mercadolibre.com</a> con tu cuenta de vendedor y crea una aplicación.', 'stockpuente-sync-for-mercado-libre' ) ),
							'https://developers.mercadolibre.com.co/devcenter'
						);
						?>
					</li>
					<li><?php esc_html_e( 'En "URI de redirect" pega esta dirección:', 'stockpuente-sync-for-mercado-libre' ); ?><br>
						<input type="text" class="large-text code" readonly onclick="this.select()" value="<?php echo esc_attr( MLWS_OAuth::redirect_uri() ); ?>"></li>
					<li><?php esc_html_e( 'En "URL de notificaciones" pega esta otra y marca los tópicos Orders e Items. Incluye una clave secreta, no la compartas:', 'stockpuente-sync-for-mercado-libre' ); ?><br>
						<input type="text" class="large-text code" readonly onclick="this.select()" value="<?php echo esc_attr( MLWS_Webhook::url() ); ?>"></li>
					<li><?php esc_html_e( 'Activa los permisos de lectura y escritura, guarda la app y copia aquí abajo el Client ID y el Client Secret.', 'stockpuente-sync-for-mercado-libre' ); ?></li>
				</ol>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( 'mlws' ); ?>
				<h2><?php esc_html_e( '2. Credenciales y opciones', 'stockpuente-sync-for-mercado-libre' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th><label for="mlws_client_id">Client ID</label></th>
						<td><input id="mlws_client_id" name="mlws_settings[client_id]" type="text" class="regular-text" value="<?php echo esc_attr( $s['client_id'] ); ?>"></td>
					</tr>
					<tr>
						<th><label for="mlws_client_secret">Client Secret</label></th>
						<td><input id="mlws_client_secret" name="mlws_settings[client_secret]" type="password" class="regular-text" autocomplete="new-password" placeholder="<?php echo $s['client_secret'] ? esc_attr__( 'Guardado (déjalo vacío para no cambiarlo)', 'stockpuente-sync-for-mercado-libre' ) : ''; ?>"></td>
					</tr>
					<tr>
						<th><label for="mlws_site"><?php esc_html_e( 'País', 'stockpuente-sync-for-mercado-libre' ); ?></label></th>
						<td><select id="mlws_site" name="mlws_settings[site_id]">
							<?php foreach ( MLWS_Settings::SITES as $id => $site ) : ?>
								<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $s['site_id'], $id ); ?>><?php echo esc_html( $site[0] . ' (' . $site[1] . ')' ); ?></option>
							<?php endforeach; ?>
						</select></td>
					</tr>
					<tr>
						<th><label for="mlws_listing"><?php esc_html_e( 'Tipo de publicación', 'stockpuente-sync-for-mercado-libre' ); ?></label></th>
						<td><select id="mlws_listing" name="mlws_settings[listing_type_id]">
							<option value="gold_special" <?php selected( $s['listing_type_id'], 'gold_special' ); ?>><?php esc_html_e( 'Clásica', 'stockpuente-sync-for-mercado-libre' ); ?></option>
							<option value="gold_pro" <?php selected( $s['listing_type_id'], 'gold_pro' ); ?>><?php esc_html_e( 'Premium', 'stockpuente-sync-for-mercado-libre' ); ?></option>
							<option value="free" <?php selected( $s['listing_type_id'], 'free' ); ?>><?php esc_html_e( 'Gratuita', 'stockpuente-sync-for-mercado-libre' ); ?></option>
						</select></td>
					</tr>
					<tr>
						<th><label for="mlws_condition"><?php esc_html_e( 'Condición', 'stockpuente-sync-for-mercado-libre' ); ?></label></th>
						<td><select id="mlws_condition" name="mlws_settings[condition]">
							<option value="new" <?php selected( $s['condition'], 'new' ); ?>><?php esc_html_e( 'Nuevo', 'stockpuente-sync-for-mercado-libre' ); ?></option>
							<option value="used" <?php selected( $s['condition'], 'used' ); ?>><?php esc_html_e( 'Usado', 'stockpuente-sync-for-mercado-libre' ); ?></option>
						</select></td>
					</tr>
					<tr>
						<th><label for="mlws_markup"><?php esc_html_e( 'Recargo de precio (%)', 'stockpuente-sync-for-mercado-libre' ); ?></label></th>
						<td><input id="mlws_markup" name="mlws_settings[price_markup]" type="number" step="0.1" min="-50" max="200" value="<?php echo esc_attr( $s['price_markup'] ); ?>" class="small-text">
							<p class="description"><?php esc_html_e( 'Se suma al precio de Woo para cubrir la comisión de Mercado Libre. 0 = mismo precio.', 'stockpuente-sync-for-mercado-libre' ); ?></p></td>
					</tr>
					<tr>
						<th><label for="mlws_unmanaged"><?php esc_html_e( 'Stock para productos sin inventario', 'stockpuente-sync-for-mercado-libre' ); ?></label></th>
						<td><input id="mlws_unmanaged" name="mlws_settings[unmanaged_stock]" type="number" min="1" value="<?php echo esc_attr( $s['unmanaged_stock'] ); ?>" class="small-text">
							<p class="description"><?php esc_html_e( 'Cantidad que se publica cuando el producto está "en existencia" pero no gestiona stock.', 'stockpuente-sync-for-mercado-libre' ); ?></p></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Categorías que son kits', 'stockpuente-sync-for-mercado-libre' ); ?></th>
						<td>
							<?php
							$kit_terms = get_terms(
								array(
									'taxonomy'   => 'product_cat',
									'hide_empty' => false,
								)
							);
							$kit_ids   = array_map( 'intval', (array) $s['kit_categories'] );
							if ( ! is_wp_error( $kit_terms ) ) :
								foreach ( $kit_terms as $term ) :
									?>
									<label style="display:block"><input type="checkbox" name="mlws_settings[kit_categories][]" value="<?php echo esc_attr( $term->term_id ); ?>" <?php checked( in_array( (int) $term->term_id, $kit_ids, true ) ); ?>> <?php echo esc_html( $term->name ); ?></label>
									<?php
								endforeach;
							endif;
							?>
							<p class="description"><?php esc_html_e( 'Los productos de estas categorías se publican con "Es kit: Sí" cuando la categoría de Mercado Libre tiene ese campo.', 'stockpuente-sync-for-mercado-libre' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( '3. Conexión', 'stockpuente-sync-for-mercado-libre' ); ?></h2>
			<?php if ( MLWS_OAuth::is_connected() ) : ?>
				<p>
					<?php
					printf(
						/* translators: %s: nickname del vendedor */
						esc_html__( 'Conectado como %s.', 'stockpuente-sync-for-mercado-libre' ),
						'<strong>' . esc_html( $account['nickname'] ?? '?' ) . '</strong>'
					);
					echo ' ';
					echo MLWS_Settings::is_user_product_seller()
						? esc_html__( 'La cuenta usa el modelo User Products.', 'stockpuente-sync-for-mercado-libre' )
						: esc_html__( 'La cuenta usa el modelo clásico de publicaciones.', 'stockpuente-sync-for-mercado-libre' );
					if ( ! empty( $tokens['expires_at'] ) ) {
						/* translators: %s: fecha y hora de vencimiento */
						echo ' ' . esc_html( sprintf( __( 'El token se renueva solo (vence: %s).', 'stockpuente-sync-for-mercado-libre' ), wp_date( 'Y-m-d H:i', (int) $tokens['expires_at'] ) ) );
					}
					?>
				</p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="mlws_disconnect">
					<?php wp_nonce_field( 'mlws_disconnect' ); ?>
					<?php submit_button( __( 'Desconectar', 'stockpuente-sync-for-mercado-libre' ), 'secondary', 'submit', false ); ?>
				</form>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="mlws_connect">
					<?php wp_nonce_field( 'mlws_connect' ); ?>
					<?php submit_button( __( 'Conectar con Mercado Libre', 'stockpuente-sync-for-mercado-libre' ), 'primary', 'submit', false, $s['client_id'] && $s['client_secret'] ? array() : array( 'disabled' => 'disabled' ) ); ?>
				</form>
			<?php endif; ?>

			<div class="card" style="max-width:820px;margin-top:2em">
				<h2><?php esc_html_e( '¿Te sirve este plugin?', 'stockpuente-sync-for-mercado-libre' ); ?></h2>
				<p><?php esc_html_e( 'Es gratis y lo seguirá siendo. Si te ahorra la suscripción de un plugin pago, puedes apoyar su desarrollo con una donación por PayPal.', 'stockpuente-sync-for-mercado-libre' ); ?></p>
				<p><a class="button button-primary" href="<?php echo esc_url( MLWS_DONATE_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Donar con PayPal', 'stockpuente-sync-for-mercado-libre' ); ?></a></p>
			</div>
		</div>
		<?php
	}
}
