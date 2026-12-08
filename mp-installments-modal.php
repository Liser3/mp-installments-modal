<?php
/**
 * Plugin Name:       MP Calculadora de Cuotas (Modal)
 * Plugin URI:        https://liser.net/
 * Description:       Muestra en la ficha de producto de WooCommerce un botón y una ventana flotante para que el cliente vea cómo puede pagar: cuotas reales de Mercado Pago y los métodos de pago activos de la tienda (un pago o cuotas, con descuento o recargo). Solo cambia el modal: no modifica los métodos de pago de WooCommerce. Desarrollado por Liser Developer con asistencia de IA.
 * Version:           1.5.2
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Liser Developer
 * Author URI:        https://liser.net/
 * Text Domain:       mp-installments-modal
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * WC requires at least: 6.0
 */

defined( 'ABSPATH' ) || exit;

define( 'MPIM_VERSION', '1.5.2' );
define( 'MPIM_FILE', __FILE__ );
define( 'MPIM_DIR', plugin_dir_path( __FILE__ ) );
define( 'MPIM_URL', plugin_dir_url( __FILE__ ) );
define( 'MPIM_OPTION', 'mpim_settings' );

/**
 * Estructura base de un método de pago.
 *
 * - id:          'mp' (Mercado Pago, siempre el primero), 'gw_<id>' (método activo en la tienda,
 *                detectado automáticamente) o 'm_xxxxxxxx' (método propio agregado a mano).
 * - enabled:     se muestra o no en el modal.
 * - adj_type:    none | discount | surcharge (solo se muestra en el modal, no toca el carrito).
 * - adj_percent: porcentaje del descuento o recargo.
 * - mode:        single (un solo pago) | installments (en cuotas).
 * - rows:        [{n: cantidad de cuotas, rate: interés total %}].
 * - channels:    ids de canales de venta donde se muestra (vacío = en todos).
 */
function mpim_method_defaults() {
	return array(
		'id'          => '',
		'enabled'     => true,
		'name'        => '',
		'description' => '',
		'adj_type'    => 'none',
		'adj_percent' => 0.0,
		'mode'        => 'single',
		'rows'        => array(),
		'icon'        => '', // '' = automático según el método.
		'badge'       => '', // Cinta opcional sobre el método (ej: "La mejor opción").
		'channels'    => array(), // Vacío = se muestra en todos los canales de venta.
	);
}

/**
 * Canales de venta de ejemplo (dónde se realiza la compra). Solo se usan si el administrador
 * activa "Canales de venta"; cada método elige en cuáles se muestra.
 */
function mpim_default_channels() {
	return array(
		array(
			'id'          => 'c_online',
			'name'        => 'Online',
			'description' => 'Comprá desde casa',
			'icon'        => 'globe',
			'badge'       => '',
		),
		array(
			'id'          => 'c_sucursal',
			'name'        => 'Sucursal',
			'description' => '',
			'icon'        => 'store',
			'badge'       => '',
		),
	);
}

/**
 * Íconos disponibles para los métodos de pago (clave => nombre).
 */
function mpim_icons() {
	return array(
		'card'   => 'Tarjeta',
		'bank'   => 'Transferencia / banco',
		'cash'   => 'Efectivo',
		'wallet' => 'Billetera',
		'globe'  => 'Web / online',
		'store'  => 'Local / tienda',
		'qr'     => 'Código QR',
	);
}

/**
 * Ícono automático según el id de Mercado Pago o del método de pago de la tienda.
 */
function mpim_default_icon( $key = '' ) {
	$k = strtolower( (string) $key );
	if ( 'mp' === $k ) {
		return 'card';
	}
	if ( preg_match( '/bacs|transfer|bank|cheque|wire|deposit/', $k ) ) {
		return 'bank';
	}
	if ( preg_match( '/cod|cash|efectivo/', $k ) ) {
		return 'cash';
	}
	if ( preg_match( '/card|stripe|credit/', $k ) ) {
		return 'card';
	}
	if ( false !== strpos( $k, 'qr' ) ) {
		return 'qr';
	}
	return 'wallet';
}

/**
 * Método por defecto: Mercado Pago, primero y activo.
 */
function mpim_default_methods() {
	return array(
		array(
			'id'          => 'mp',
			'enabled'     => true,
			'name'        => 'Mercado Pago',
			'description' => 'Pagá con tarjeta de crédito o débito.',
			'adj_type'    => 'none',
			'adj_percent' => 0.0,
			'mode'        => 'installments',
			'icon'        => 'card',
			'badge'       => '',
			// Solo se usa si Mercado Pago no responde o si se desactiva la integración.
			'rows'        => array( array( 'n' => 1, 'rate' => 0.0 ) ),
		),
	);
}

/**
 * Valores por defecto de los ajustes.
 */
function mpim_defaults() {
	return array(
		'mp_enabled'         => true,       // Integración con Mercado Pago activa.
		'credentials_source' => 'official', // official | manual
		'access_token'       => '',
		'methods'            => mpim_default_methods(),
		'channels_enabled'   => false,      // Preguntar primero dónde se hace la compra (online / sucursal...).
		'channels_title'     => '¿Dónde querés realizar la compra?',
		'channels_intro'     => 'Elegí el canal para ver las cuotas disponibles.',
		'channels'           => mpim_default_channels(),
		'position'           => 'after_price', // after_price | before_cart | after_cart | shortcode
		'button_text'        => 'Ver cuotas y promociones',
		'modal_title'        => 'Calculá tus cuotas',
		'methods_title'      => '¿Cómo te gustaría realizar el pago?',
		'modal_intro'        => 'Elegí una opción para ver el precio final y las cuotas disponibles.',
		// Botón que abre el modal (px). Por defecto igual al diseño original.
		'btn_pad_top'        => 12,
		'btn_pad_right'      => 22,
		'btn_pad_bottom'     => 12,
		'btn_pad_left'       => 22,
		'btn_mar_top'        => 12,
		'btn_mar_right'      => 0,
		'btn_mar_bottom'     => 12,
		'btn_mar_left'       => 0,
		'btn_font_size'      => 0,          // 0 = heredar el tamaño del tema.
		'btn_bold'           => true,
		'btn_underline'      => false,
		'color_primary'      => '#009ee3',
		'color_button_text'  => '#ffffff',
		'color_modal_bg'     => '#ffffff',
		'color_modal_text'   => '#1f2933',
		'static_promos'      => '',
	);
}

/**
 * Convierte el texto "cuotas | recargo % | descripción" (formato de la v1.0/1.1) en filas.
 */
function mpim_parse_legacy_rows( $raw ) {
	$rows = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) $raw ) as $line ) {
		$parts = array_map( 'trim', explode( '|', trim( $line ) ) );
		$n     = (int) $parts[0];
		if ( $n < 1 || $n > 60 ) {
			continue;
		}
		$rate     = isset( $parts[1] ) ? (float) str_replace( ',', '.', $parts[1] ) : 0.0;
		$rows[ $n ] = array( 'n' => $n, 'rate' => max( 0.0, $rate ) );
	}
	ksort( $rows );
	return array_values( $rows );
}

/**
 * Migra los ajustes de versiones anteriores (modo dinámico/estático) al nuevo esquema.
 * No escribe en la base: se recalcula hasta que el administrador guarde.
 */
function mpim_migrate_legacy( $old ) {
	$methods = mpim_default_methods();
	$static  = isset( $old['mode'] ) && 'static' === $old['mode'];

	$old['mp_enabled'] = ! $static;

	if ( ! empty( $old['static_rows'] ) ) {
		$rows = mpim_parse_legacy_rows( $old['static_rows'] );
		if ( $rows ) {
			$methods[0]['rows'] = $rows;
		}
	}

	$old['methods'] = $methods;
	unset( $old['mode'], $old['static_rows'], $old['public_key'] );
	return $old;
}

/**
 * Devuelve los ajustes mezclados con los valores por defecto.
 *
 * @return array
 */
function mpim_get_settings() {
	$saved = get_option( MPIM_OPTION, array() );
	$saved = is_array( $saved ) ? $saved : array();

	if ( ! isset( $saved['methods'] ) && ( isset( $saved['mode'] ) || isset( $saved['static_rows'] ) ) ) {
		$saved = mpim_migrate_legacy( $saved );
	}

	$s = wp_parse_args( $saved, mpim_defaults() );

	if ( ! is_array( $s['methods'] ) || ! $s['methods'] ) {
		$s['methods'] = mpim_default_methods();
	}

	if ( ! is_array( $s['channels'] ) || ! $s['channels'] ) {
		$s['channels'] = mpim_default_channels();
	}

	$s['mp_enabled']       = ! empty( $s['mp_enabled'] );
	$s['channels_enabled'] = ! empty( $s['channels_enabled'] );
	$s['btn_bold']         = ! empty( $s['btn_bold'] );
	$s['btn_underline']    = ! empty( $s['btn_underline'] );
	return $s;
}

register_activation_hook(
	__FILE__,
	function () {
		if ( false === get_option( MPIM_OPTION, false ) ) {
			add_option( MPIM_OPTION, mpim_defaults() );
		}
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		delete_transient( 'liser_mpim_payment_methods' );
		delete_transient( 'mpim_gateways' );
		wp_clear_scheduled_hook( 'mpim_warm_methods' );
	}
);

/**
 * Aviso si WooCommerce no está activo.
 */
function mpim_missing_wc_notice() {
	echo '<div class="notice notice-error"><p><strong>MP Calculadora de Cuotas</strong> requiere WooCommerce activo.</p></div>';
}

/**
 * Inicialización: se carga cuando todos los plugins ya están disponibles.
 */
function mpim_init() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'mpim_missing_wc_notice' );
		return;
	}

	require_once MPIM_DIR . 'includes/credentials.php';
	require_once MPIM_DIR . 'includes/gateways.php';
	require_once MPIM_DIR . 'includes/frontend-modal.php';

	MPIM_Gateways::init();
	MPIM_Frontend::init();

	// El panel de ajustes solo se carga en el administrador (la tienda no parsea ese código).
	if ( is_admin() ) {
		require_once MPIM_DIR . 'includes/admin-settings.php';
		MPIM_Admin::init();
	}
}
add_action( 'plugins_loaded', 'mpim_init', 20 );

/**
 * Compatibilidad con HPOS / almacenamiento de pedidos (el plugin no toca pedidos).
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', MPIM_FILE, true );
		}
	}
);
