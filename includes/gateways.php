<?php
defined( 'ABSPATH' ) || exit;

/**
 * Métodos de pago activos en WooCommerce (transferencia, efectivo, etc.).
 *
 * SOLO LECTURA: este plugin únicamente lee el título y la descripción de los métodos de pago
 * que ya están activos en WooCommerce > Ajustes > Pagos. No los crea, modifica, activa ni
 * desactiva, y no cambia nada del checkout. Los datos que se editan acá se guardan en los
 * ajustes de este plugin y solo afectan a cómo se ve el modal.
 */
class MPIM_Gateways {

	const TRANSIENT = 'mpim_gateways';

	/** @var array|null Cache en memoria de esta petición. */
	private static $mem = null;

	public static function init() {
		// Solo se invalida NUESTRA caché cuando cambia algún ajuste de pagos o se (des)activa un plugin.
		add_action( 'updated_option', array( __CLASS__, 'maybe_flush' ) );
		add_action( 'added_option', array( __CLASS__, 'maybe_flush' ) );
		add_action( 'activated_plugin', array( __CLASS__, 'flush' ) );
		add_action( 'deactivated_plugin', array( __CLASS__, 'flush' ) );
	}

	public static function maybe_flush( $option ) {
		if ( is_string( $option ) && 0 === strpos( $option, 'woocommerce_' ) && '_settings' === substr( $option, -9 ) ) {
			self::flush();
		}
	}

	public static function flush() {
		self::$mem = null;
		delete_transient( self::TRANSIENT );
	}

	/**
	 * Mercado Pago ya tiene su propio método en este plugin, así que sus gateways no se repiten.
	 */
	public static function is_excluded( $gateway_id ) {
		$excluded = (bool) preg_match( '/mercado[-_]?pago/i', (string) $gateway_id );
		return (bool) apply_filters( 'mpim_exclude_gateway', $excluded, $gateway_id );
	}

	/**
	 * Métodos de pago activos en la tienda, indexados por id normalizado.
	 *
	 * @param bool $fresh Ignora la caché (lo usa el panel de ajustes para mostrar siempre lo último).
	 * @return array<string,array{id:string,raw:string,title:string,description:string}>
	 */
	public static function get_enabled( $fresh = false ) {
		if ( ! $fresh && null !== self::$mem ) {
			return self::$mem;
		}
		if ( ! $fresh ) {
			$cached = get_transient( self::TRANSIENT );
			if ( is_array( $cached ) ) {
				self::$mem = $cached;
				return $cached;
			}
		}

		// Antes de que WooCommerce termine de iniciar no hay lista confiable: no se cachea.
		if ( ! did_action( 'woocommerce_init' ) || ! function_exists( 'WC' ) || ! WC() || ! WC()->payment_gateways() ) {
			return array();
		}

		$list = array();
		foreach ( (array) WC()->payment_gateways()->payment_gateways() as $gw ) {
			if ( ! is_object( $gw ) || empty( $gw->id ) || 'yes' !== $gw->enabled ) {
				continue;
			}
			if ( self::is_excluded( $gw->id ) ) {
				continue;
			}
			$key = sanitize_key( $gw->id );
			if ( '' === $key ) {
				continue;
			}

			$title = trim( wp_strip_all_tags( (string) $gw->get_title() ) );
			if ( '' === $title ) {
				$title = trim( wp_strip_all_tags( (string) $gw->get_method_title() ) );
			}
			if ( '' === $title ) {
				$title = (string) $gw->id;
			}
			$desc = trim( wp_strip_all_tags( (string) $gw->get_description() ) );

			$list[ $key ] = array(
				'id'          => $key,
				'raw'         => (string) $gw->id,
				'title'       => mb_substr( $title, 0, 60 ),
				'description' => mb_substr( $desc, 0, 160 ),
			);
		}

		set_transient( self::TRANSIENT, $list, HOUR_IN_SECONDS );
		self::$mem = $list;
		return $list;
	}

	/**
	 * Configuración inicial de un método de la tienda que todavía no se guardó en los ajustes.
	 */
	public static function default_entry( $gateway ) {
		return array_merge(
			mpim_method_defaults(),
			array(
				'id'          => 'gw_' . $gateway['id'],
				'enabled'     => true,
				'name'        => $gateway['title'],
				'description' => $gateway['description'],
				'mode'        => 'single',
				'icon'        => mpim_default_icon( $gateway['id'] ),
			)
		);
	}

	/**
	 * Combina los métodos guardados con los métodos activos de la tienda.
	 *
	 * Orden: Mercado Pago, luego los guardados (propios y de la tienda) en su orden, y al final los
	 * métodos de la tienda detectados que aún no se guardaron. A cada método se le agrega `source`
	 * (mp | gateway | custom); a los de la tienda también `gw_id`, `gw_active`, `gw_title`.
	 *
	 * @param array $stored   Métodos guardados en los ajustes.
	 * @param array $gateways Resultado de get_enabled().
	 * @return array
	 */
	public static function merge( $stored, $gateways ) {
		$mp   = null;
		$rest = array();
		$seen = array();

		foreach ( (array) $stored as $m ) {
			if ( ! is_array( $m ) ) {
				continue;
			}
			$m  = wp_parse_args( $m, mpim_method_defaults() );
			$id = (string) $m['id'];

			if ( 'mp' === $id ) {
				$m['source'] = 'mp';
				$mp          = $m;
				continue;
			}

			if ( 0 === strpos( $id, 'gw_' ) ) {
				$gid                = substr( $id, 3 );
				$m['source']        = 'gateway';
				$m['gw_id']         = $gid;
				$m['gw_active']     = isset( $gateways[ $gid ] );
				$m['gw_title']      = isset( $gateways[ $gid ] ) ? $gateways[ $gid ]['title'] : $gid;
				$seen[ $gid ]       = true;
			} else {
				$m['source'] = 'custom';
			}
			$rest[] = $m;
		}

		foreach ( $gateways as $gid => $g ) {
			if ( isset( $seen[ $gid ] ) ) {
				continue;
			}
			$m              = self::default_entry( $g );
			$m['source']    = 'gateway';
			$m['gw_id']     = $gid;
			$m['gw_active'] = true;
			$m['gw_title']  = $g['title'];
			$rest[]         = $m;
		}

		if ( null === $mp ) {
			$mp           = wp_parse_args( mpim_default_methods()[0], mpim_method_defaults() );
			$mp['source'] = 'mp';
		}

		return array_merge( array( $mp ), $rest );
	}
}
