<?php
defined( 'ABSPATH' ) || exit;

/**
 * Frontend: botón en la ficha de producto + modal (impreso una sola vez en el footer).
 *
 * El modal muestra los métodos de pago activos. Mercado Pago (con la integración activa)
 * consulta tarjetas, bancos y cuotas desde el servidor con el Access Token, que nunca llega
 * al navegador. Los demás métodos usan la configuración manual del administrador.
 */
class MPIM_Frontend {

	/** @var bool Se imprimió al menos un botón en la página. */
	private static $needs_modal = false;

	/** @var array|null Cache de los métodos normalizados de esta petición. */
	private static $built = null;

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_shortcode( 'liser_mpim_button', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_footer', array( __CLASS__, 'print_modal' ), 5 );
		add_action( 'wp_ajax_liser_mpim_payment_methods', array( __CLASS__, 'ajax_payment_methods' ) );
		add_action( 'wp_ajax_nopriv_liser_mpim_payment_methods', array( __CLASS__, 'ajax_payment_methods' ) );
		add_action( 'mpim_warm_methods', array( __CLASS__, 'get_payment_methods' ) );
		add_action( 'wp_ajax_liser_mpim_installments', array( __CLASS__, 'ajax_installments' ) );
		add_action( 'wp_ajax_nopriv_liser_mpim_installments', array( __CLASS__, 'ajax_installments' ) );

		// Posición automática del botón.
		$s = mpim_get_settings();
		switch ( $s['position'] ) {
			case 'after_price':
				add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'echo_button' ), 11 );
				break;
			case 'before_cart':
				add_action( 'woocommerce_before_add_to_cart_form', array( __CLASS__, 'echo_button' ), 10 );
				break;
			case 'after_cart':
				add_action( 'woocommerce_after_add_to_cart_form', array( __CLASS__, 'echo_button' ), 10 );
				break;
			case 'shortcode':
			default:
				break;
		}
	}

	/** Usa la versión minificada salvo con SCRIPT_DEBUG o si el archivo no existe. */
	private static function asset( $path, $ext ) {
		$min = ! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) && file_exists( MPIM_DIR . $path . '.min.' . $ext );
		return MPIM_URL . $path . ( $min ? '.min.' : '.' ) . $ext;
	}

	/**
	 * CSS que depende de los ajustes: colores y estilo del botón. Se agrega al estilo registrado,
	 * así sale bien tanto si el CSS va en el <head> como si se carga más tarde.
	 */
	private static function inline_css( $s ) {
		$px   = function ( $k ) use ( $s ) {
			return (int) $s[ $k ] . 'px';
		};
		$css  = sprintf(
			'.liser-mpim-wrap,.liser-mpim-overlay{--liser-mpim-primary:%1$s;--liser-mpim-btn-text:%2$s;--liser-mpim-bg:%3$s;--liser-mpim-text:%4$s;}',
			esc_attr( $s['color_primary'] ),
			esc_attr( $s['color_button_text'] ),
			esc_attr( $s['color_modal_bg'] ),
			esc_attr( $s['color_modal_text'] )
		);
		$css .= sprintf(
			'.liser-mpim-wrap{margin:%1$s %2$s %3$s %4$s;}.liser-mpim-wrap .liser-mpim-btn{padding:%5$s %6$s %7$s %8$s;font-weight:%9$s;text-decoration:%10$s;%11$s}',
			$px( 'btn_mar_top' ),
			$px( 'btn_mar_right' ),
			$px( 'btn_mar_bottom' ),
			$px( 'btn_mar_left' ),
			$px( 'btn_pad_top' ),
			$px( 'btn_pad_right' ),
			$px( 'btn_pad_bottom' ),
			$px( 'btn_pad_left' ),
			! empty( $s['btn_bold'] ) ? '700' : '400',
			! empty( $s['btn_underline'] ) ? 'underline' : 'none',
			(int) $s['btn_font_size'] > 0 ? 'font-size:' . (int) $s['btn_font_size'] . 'px;' : ''
		);
		return $css;
	}

	public static function register_assets() {
		wp_register_style( 'liser-mpim-modal', self::asset( 'assets/css/mp-modal', 'css' ), array(), MPIM_VERSION );
		wp_add_inline_style( 'liser-mpim-modal', self::inline_css( mpim_get_settings() ) );

		// En la ficha de producto con posición automática, el CSS va en el <head>: el botón nace
		// con su estilo y no hay saltos al cargar. Es un archivo pequeño y se cachea en el navegador.
		if ( function_exists( 'is_product' ) && is_product() && 'shortcode' !== mpim_get_settings()['position'] ) {
			wp_enqueue_style( 'liser-mpim-modal' );
		}

		wp_register_script(
			'liser-mpim-modal',
			self::asset( 'assets/js/mp-modal', 'js' ),
			array(),
			MPIM_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/* --------------------------------------------------------------------
	 * Métodos de pago activos
	 * ------------------------------------------------------------------ */

	/**
	 * Filas de cuotas válidas: [{n, rate}] ordenadas por cantidad de cuotas.
	 */
	public static function clean_rows( $rows ) {
		$out = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$n = isset( $r['n'] ) ? (int) $r['n'] : 0;
				if ( $n < 1 || $n > 60 ) {
					continue;
				}
				$out[ $n ] = array(
					'n'    => $n,
					'rate' => isset( $r['rate'] ) ? max( 0.0, (float) $r['rate'] ) : 0.0,
				);
			}
		}
		ksort( $out );
		return array_values( $out );
	}

	/**
	 * Normaliza los métodos activos para el modal.
	 *
	 * kind: 'mp'           → tarjeta → banco → cuotas reales (API de Mercado Pago)
	 *       'installments' → tabla de cuotas manual
	 *       'single'       → un solo pago (precio + descuento/recargo)
	 *
	 * @return array{methods:array,live:bool,issue:string}
	 */
	public static function build_methods( $s ) {
		if ( null !== self::$built ) {
			return self::$built;
		}

		$has_token = null; // Se resuelve solo si hace falta (leer las credenciales puede costar una consulta a la base).
		$out       = array();
		$live      = false;
		$issue     = '';

		// Mercado Pago + métodos propios + métodos activos de la tienda (solo lectura).
		$all = MPIM_Gateways::merge( $s['methods'], MPIM_Gateways::get_enabled() );

		foreach ( $all as $m ) {
			$m = wp_parse_args( $m, mpim_method_defaults() );
			if ( empty( $m['enabled'] ) ) {
				continue;
			}

			if ( isset( $m['source'] ) && 'gateway' === $m['source'] ) {
				if ( empty( $m['gw_active'] ) ) {
					continue; // Desactivado en WooCommerce: no se muestra.
				}
				if ( '' === trim( (string) $m['name'] ) ) {
					$m['name'] = (string) $m['gw_title'];
				}
			}

			$rows = self::clean_rows( $m['rows'] );
			$icon = ( '' !== $m['icon'] && isset( mpim_icons()[ $m['icon'] ] ) )
				? $m['icon']
				: mpim_default_icon( 'mp' === $m['id'] ? 'mp' : ( isset( $m['gw_id'] ) ? $m['gw_id'] : '' ) );
			$item = array(
				'id'          => (string) $m['id'],
				'name'        => (string) $m['name'],
				'description' => (string) $m['description'],
				'adj_type'    => in_array( $m['adj_type'], array( 'discount', 'surcharge' ), true ) ? $m['adj_type'] : 'none',
				'adj_percent' => (float) $m['adj_percent'],
				'icon'        => $icon,
				'badge'       => (string) $m['badge'],
				'kind'        => '',
				'rows'        => array(),
				'channels'    => is_array( $m['channels'] ) ? array_values( $m['channels'] ) : array(),
			);

			if ( 'mp' === $m['id'] && ! empty( $s['mp_enabled'] ) ) {
				if ( null === $has_token ) {
					$creds     = MPIM_Credentials::get();
					$has_token = '' !== $creds['access_token'];
				}
				if ( $has_token ) {
					$item['kind'] = 'mp';
					$live         = true;
					// Respaldo si Mercado Pago no responde: solo si hay cuotas manuales cargadas.
					if ( 'installments' === $m['mode'] ) {
						$item['rows'] = $rows;
					}
				} else {
					$issue = 'La integración con Mercado Pago está activa pero no se encontró el Access Token. Se muestran las cuotas manuales. (Aviso visible solo para administradores)';
				}
			}

			if ( '' === $item['kind'] ) {
				if ( 'installments' === $m['mode'] ) {
					if ( ! $rows ) {
						continue; // Sin cuotas cargadas no hay nada para mostrar.
					}
					$item['kind'] = 'installments';
					$item['rows'] = $rows;
				} else {
					$item['kind'] = 'single';
				}
			}

			$out[] = $item;
		}

		// Canales de venta (opcional): cada canal muestra solo los métodos asignados a él.
		$channels = array();
		$by_ch    = array();
		if ( ! empty( $s['channels_enabled'] ) && is_array( $s['channels'] ) ) {
			foreach ( $s['channels'] as $c ) {
				$list = array();
				foreach ( $out as $item ) {
					if ( ! $item['channels'] || in_array( $c['id'], $item['channels'], true ) ) {
						$list[] = $item;
					}
				}
				if ( ! $list ) {
					continue; // Un canal sin métodos no se ofrece.
				}
				$icon       = ( '' !== $c['icon'] && isset( mpim_icons()[ $c['icon'] ] ) ) ? $c['icon'] : 'store';
				$channels[] = array(
					'id'          => (string) $c['id'],
					'name'        => (string) $c['name'],
					'description' => (string) $c['description'],
					'icon'        => $icon,
					'badge'       => (string) $c['badge'],
				);
				$by_ch[ $c['id'] ] = $list;
			}

			if ( 1 === count( $channels ) ) {
				// Un solo canal con métodos: no hay nada que preguntar.
				$out      = $by_ch[ $channels[0]['id'] ];
				$channels = array();
				$by_ch    = array();
			} elseif ( count( $channels ) > 1 ) {
				// Con varios canales, los métodos viven dentro de cada uno.
				$all_ids = array();
				foreach ( $by_ch as $list ) {
					foreach ( $list as $item ) {
						$all_ids[ $item['id'] ] = $item;
					}
				}
				$out = array_values( $all_ids );
			}
		}

		self::$built = array(
			'methods'  => $out,
			'channels' => $channels,
			'by_ch'    => $by_ch,
			'live'     => $live,
			'issue'    => $issue,
		);
		return self::$built;
	}

	/* --------------------------------------------------------------------
	 * Botón
	 * ------------------------------------------------------------------ */

	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'text' => '' ), $atts, 'liser_mpim_button' );
		return self::render_button( $atts['text'] );
	}

	public static function echo_button() {
		echo self::render_button(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en render_button().
	}

	private static function current_product() {
		global $product;
		if ( $product instanceof WC_Product ) {
			return $product;
		}
		$id = get_the_ID();
		return $id ? wc_get_product( $id ) : false;
	}

	private static function render_button( $text_override = '' ) {
		$product = self::current_product();
		if ( ! $product || ! $product->is_visible() ) {
			return '';
		}

		$is_variable = $product->is_type( 'variable' );
		$is_from     = false;

		if ( $is_variable ) {
			$min     = (float) $product->get_variation_price( 'min', true );
			$max     = (float) $product->get_variation_price( 'max', true );
			$price   = $min;
			$is_from = $min !== $max;
		} else {
			$price = (float) wc_get_price_to_display( $product );
		}

		if ( $price <= 0 ) {
			return '';
		}

		$s     = mpim_get_settings();
		$built = self::build_methods( $s );

		// Sin ningún método activo no hay nada que mostrar.
		if ( empty( $built['methods'] ) ) {
			return '';
		}

		// Los datos y assets se registran una sola vez (primer botón de la página).
		if ( ! self::$needs_modal ) {
			self::$needs_modal = true;
			self::enqueue_with_data( $s, $built, $price, $is_variable, $is_from );
		}

		$text = '' !== $text_override ? $text_override : $s['button_text'];

		ob_start();
		?>
		<div class="liser-mpim-wrap">
			<button type="button" class="liser-mpim-btn liser-mpim-open" aria-haspopup="dialog" aria-controls="liser-mpim-overlay">
				<svg class="liser-mpim-btn__icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="currentColor" d="M20 4H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2Zm0 2v2H4V6h16ZM4 18v-6h16v6H4Zm2-3h5v2H6v-2Z"/></svg>
				<span><?php echo esc_html( $text ); ?></span>
			</button>
		</div>
		<?php
		return ob_get_clean();
	}

	private static function enqueue_with_data( $s, $built, $price, $is_variable, $is_from ) {
		$promos = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $s['static_promos'] ) ) ) );

		// Tarjetas de Mercado Pago: si ya están en caché se incrustan en la página (cero pedidos
		// al abrir el modal). Si no, se precalientan con WP-Cron y el JS las pide al primer gesto.
		$cards = null;
		if ( $built['live'] ) {
			$cached = get_transient( 'liser_mpim_payment_methods' );
			if ( is_array( $cached ) ) {
				$cards = $cached;
			} elseif ( ! wp_next_scheduled( 'mpim_warm_methods' ) ) {
				wp_schedule_single_event( time() + 5, 'mpim_warm_methods' );
			}
		}

		wp_enqueue_style( 'liser-mpim-modal' );
		wp_enqueue_script( 'liser-mpim-modal' );

		wp_localize_script(
			'liser-mpim-modal',
			'liserMpimData',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'modalTitle'  => $s['modal_title'],
				'jsLocale'    => str_replace( '_', '-', get_locale() ),
				'currency'    => get_woocommerce_currency(),
				'decimals'    => wc_get_price_decimals(),
				'price'       => $price,
				'isVariable'  => $is_variable,
				'isFrom'      => $is_from,
				'methods'     => $built['channels'] ? array() : $built['methods'],
				'channels'    => $built['channels'],
				'methodsByChannel' => $built['by_ch'] ? $built['by_ch'] : new stdClass(),
				'channelsTitle' => $s['channels_title'],
				'channelsIntro' => $s['channels_intro'],
				'cards'       => $cards,
				'promos'      => $promos,
				'configIssue' => current_user_can( 'manage_woocommerce' ) ? $built['issue'] : '',
				'i18n'        => array(
					'loading'            => 'Cargando…',
					'priceFrom'          => 'Precio desde. Elegí una variación para ver el valor exacto.',
					'installment'        => 'cuota',
					'installments'       => 'cuotas',
					'of'                 => 'de',
					'freeOf'             => 'sin interés de',
					'total'              => 'Total',
					'interest'           => 'Interés',
					'cftAnnual'          => 'CFT anual',
					'pickBank'           => 'Elegí tu banco',
					'noInterest'         => 'Sin interés',
					'discountChip'       => '%s OFF',
					'surchargeChip'      => '%s de recargo',
					'priceWithDiscount'  => 'Precio con %s de descuento',
					'priceWithSurcharge' => 'Precio con %s de recargo',
					'cardLabel'          => 'Elegí tu tarjeta',
					'bankLabel'          => 'Elegí tu banco',
					'bank'               => 'Banco',
					'back'               => 'Volver',
					'singleTitle'        => 'Pago en un solo pago',
					'installmentsTitle'  => 'Cuotas disponibles',
					'otherInstallments'  => 'Otras cuotas',
					'debit'              => 'Tarjeta de débito: se paga en un solo pago.',
					'promos'             => 'Promociones',
					'errApi'             => 'No pudimos consultar las cuotas ahora. Probá de nuevo en unos minutos.',
					'errNone'            => 'No hay cuotas disponibles para esa tarjeta.',
					'noData'             => 'Por el momento no hay cuotas para mostrar.',
					'manualNote'         => 'Valores de referencia. El costo final se confirma al pagar.',
					'dynNote'            => 'Las cuotas pueden variar según el banco emisor de tu tarjeta.',
					'close'              => 'Cerrar',
				),
			)
		);
	}

	/* --------------------------------------------------------------------
	 * Modal (una sola vez en el footer)
	 * ------------------------------------------------------------------ */

	public static function print_modal() {
		if ( ! self::$needs_modal ) {
			return;
		}
		$s = mpim_get_settings();
		?>
		<div class="liser-mpim-overlay" id="liser-mpim-overlay" aria-hidden="true">
			<div class="liser-mpim-modal" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr( $s['modal_title'] ); ?>" tabindex="-1">
				<div class="liser-mpim-handle" aria-hidden="true"></div>
				<button type="button" class="liser-mpim-close" aria-label="Cerrar">
					<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="currentColor" d="M18.3 5.7a1 1 0 0 0-1.4 0L12 10.6 7.1 5.7a1 1 0 0 0-1.4 1.4L10.6 12l-4.9 4.9a1 1 0 1 0 1.4 1.4L12 13.4l4.9 4.9a1 1 0 0 0 1.4-1.4L13.4 12l4.9-4.9a1 1 0 0 0 0-1.4Z"/></svg>
				</button>

				<div class="liser-mpim-body" id="liser-mpim-body">
					<div class="liser-mpim-admin-note" id="liser-mpim-admin-note" hidden></div>

					<!-- Pantalla 0 (opcional): ¿dónde querés realizar la compra? -->
					<div class="liser-mpim-screen" id="liser-mpim-screen-channels" hidden>
						<div class="liser-mpim-hero">
							<span class="liser-mpim-hero__icon" id="liser-mpim-hero-icon-c" aria-hidden="true"></span>
							<h2 class="liser-mpim-hero__title" id="liser-mpim-channels-title"><?php echo esc_html( $s['channels_title'] ); ?></h2>
							<?php if ( '' !== $s['channels_intro'] ) : ?>
								<p class="liser-mpim-hero__sub"><?php echo esc_html( $s['channels_intro'] ); ?></p>
							<?php endif; ?>
						</div>
						<div class="liser-mpim-options" id="liser-mpim-channels" role="group" aria-labelledby="liser-mpim-channels-title"></div>
					</div>

					<!-- Pantalla 1: ¿cómo te gustaría pagar? (solo si hay más de un método activo) -->
					<div class="liser-mpim-screen" id="liser-mpim-screen-methods" hidden>
						<div class="liser-mpim-topbar" id="liser-mpim-topbar-m" hidden>
							<button type="button" class="liser-mpim-back" id="liser-mpim-back-m"></button>
							<span class="liser-mpim-method-pill" id="liser-mpim-channel-pill"></span>
						</div>
						<div class="liser-mpim-hero">
							<span class="liser-mpim-hero__icon" id="liser-mpim-hero-icon" aria-hidden="true"></span>
							<h2 class="liser-mpim-hero__title" id="liser-mpim-methods-title"><?php echo esc_html( $s['methods_title'] ); ?></h2>
							<?php if ( '' !== $s['modal_intro'] ) : ?>
								<p class="liser-mpim-hero__sub"><?php echo esc_html( $s['modal_intro'] ); ?></p>
							<?php endif; ?>
							<p class="liser-mpim-priceline"><span>Precio</span> <strong id="liser-mpim-price"></strong></p>
							<p class="liser-mpim-note" id="liser-mpim-price-note" hidden></p>
						</div>
						<div class="liser-mpim-options" id="liser-mpim-methods" role="group" aria-labelledby="liser-mpim-methods-title"></div>
					</div>

					<!-- Pantalla 2: detalle del método elegido -->
					<div class="liser-mpim-screen" id="liser-mpim-screen-detail" hidden>
						<div class="liser-mpim-topbar">
							<button type="button" class="liser-mpim-back" id="liser-mpim-back" hidden></button>
							<span class="liser-mpim-topbar__title" id="liser-mpim-topbar-title" hidden></span>
							<span class="liser-mpim-method-pill" id="liser-mpim-method-pill"></span>
						</div>

						<p class="liser-mpim-priceline liser-mpim-priceline--detail" id="liser-mpim-priceline-b"><span>Precio</span> <strong id="liser-mpim-price-b"></strong></p>
						<p class="liser-mpim-note" id="liser-mpim-price-note-b" hidden></p>

						<section class="liser-mpim-block" id="liser-mpim-cards-wrap" hidden>
							<h3 class="liser-mpim-h3"></h3>
							<div class="liser-mpim-picker" id="liser-mpim-picker"></div>
						</section>

						<section class="liser-mpim-block" id="liser-mpim-banks-wrap" hidden>
							<h3 class="liser-mpim-h3"></h3>
							<button type="button" class="liser-mpim-select" id="liser-mpim-bank-toggle" aria-haspopup="listbox" aria-expanded="false" aria-controls="liser-mpim-banks">
								<span class="liser-mpim-select__value" id="liser-mpim-bank-value"></span>
								<svg class="liser-mpim-select__chev" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="currentColor" d="M7.4 9.6a1 1 0 0 1 1.4 0l3.2 3.2 3.2-3.2a1 1 0 1 1 1.4 1.4l-3.9 3.9a1 1 0 0 1-1.4 0L7.4 11a1 1 0 0 1 0-1.4Z"/></svg>
							</button>
							<div class="liser-mpim-banks" id="liser-mpim-banks" role="listbox" hidden></div>
						</section>

						<div class="liser-mpim-loading" id="liser-mpim-loading" hidden>
							<span class="liser-mpim-spinner" aria-hidden="true"></span>
							<span id="liser-mpim-loading-text"></span>
						</div>
						<p class="liser-mpim-error" id="liser-mpim-error" role="alert" hidden></p>

						<section class="liser-mpim-block liser-mpim-block--results" id="liser-mpim-results-wrap" hidden>
							<div class="liser-mpim-results" id="liser-mpim-results" aria-live="polite"></div>
						</section>

						<div class="liser-mpim-foot" id="liser-mpim-foot" hidden>
							<p class="liser-mpim-foot__text" id="liser-mpim-foot-text"></p>
							<div class="liser-mpim-logos" id="liser-mpim-logos"></div>
						</div>
					</div>

					<section class="liser-mpim-section" id="liser-mpim-promos-wrap" hidden>
						<h3 class="liser-mpim-h3"></h3>
						<ul class="liser-mpim-promos" id="liser-mpim-promos"></ul>
					</section>
				</div>
			</div>
		</div>
		<?php
	}

	/* --------------------------------------------------------------------
	 * Consultas a la API de Mercado Pago (solo servidor)
	 * ------------------------------------------------------------------ */

	/**
	 * Responde con cabeceras de caché públicas (admin-ajax envía no-cache por defecto).
	 */
	private static function send_cached( $data, $ttl ) {
		if ( ! headers_sent() ) {
			header_remove( 'Pragma' );
			header_remove( 'Expires' );
			header( 'Cache-Control: public, max-age=' . (int) $ttl );
		}
		wp_send_json_success( $data );
	}

	/**
	 * Límite simple por IP para no gastar la API con consultas nuevas.
	 */
	private static function throttled() {
		// Detrás de un proxy o CDN, REMOTE_ADDR puede ser el del proxy: se puede ajustar con este filtro.
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip = (string) apply_filters( 'mpim_client_ip', $ip );

		// Tope por IP y tope global, para que variar IPs y montos no agote la cuota de la API.
		$limits = array(
			'mpim_rl_' . md5( $ip ) => 30,
			'mpim_rl_all'           => 150,
		);
		foreach ( $limits as $key => $max ) {
			if ( (int) get_transient( $key ) >= $max ) {
				return true;
			}
		}
		foreach ( $limits as $key => $max ) {
			set_transient( $key, (int) get_transient( $key ) + 1, MINUTE_IN_SECONDS );
		}
		return false;
	}

	/**
	 * Solo se aceptan logos servidos por los dominios de Mercado Pago / Mercado Libre.
	 */
	private static function safe_thumb( $url ) {
		$url = esc_url_raw( (string) $url, array( 'https' ) );
		if ( '' === $url ) {
			return '';
		}
		$host    = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$allowed = (array) apply_filters( 'mpim_allowed_thumb_hosts', array( 'mlstatic.com', 'mercadopago.com', 'mercadolibre.com', 'mercadopago.com.ar' ) );
		foreach ( $allowed as $domain ) {
			if ( $host === $domain || ( '' !== $domain && substr( $host, -strlen( '.' . $domain ) ) === '.' . $domain ) ) {
				return $url;
			}
		}
		return '';
	}

	/**
	 * Consulta cuotas de un medio de pago para un monto.
	 *
	 * @return array|WP_Error Lista de {issuer:{id,name}, costs:[{n,per,total,rate,cft}]}.
	 */
	public static function fetch_installments( $payment_method_id, $amount, $token ) {
		$url = add_query_arg(
			array(
				'amount'            => $amount,
				'payment_method_id' => $payment_method_id,
			),
			'https://api.mercadopago.com/v1/payment_methods/installments'
		);

		$res = wp_remote_get(
			$url,
			array(
				'timeout' => 12,
				'headers' => array( 'Authorization' => 'Bearer ' . $token ),
			)
		);

		if ( is_wp_error( $res ) ) {
			return $res;
		}

		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = json_decode( wp_remote_retrieve_body( $res ), true );

		if ( 200 !== $code || ! is_array( $body ) ) {
			return new WP_Error( 'mpim_http', 'Mercado Pago respondió HTTP ' . $code . '.' );
		}

		$entries = array();
		foreach ( $body as $entry ) {
			if ( empty( $entry['payer_costs'] ) || ! is_array( $entry['payer_costs'] ) ) {
				continue;
			}
			$costs = array();
			foreach ( array_slice( $entry['payer_costs'], 0, 36 ) as $c ) {
				if ( ! isset( $c['installments'], $c['installment_amount'], $c['total_amount'] ) ) {
					continue;
				}
				$cft = '';
				if ( ! empty( $c['labels'] ) && is_array( $c['labels'] ) ) {
					foreach ( $c['labels'] as $label ) {
						if ( is_string( $label ) && preg_match( '/CFT_([0-9.,]+%)/', $label, $m ) ) {
							$cft = $m[1];
							break;
						}
					}
				}
				$costs[] = array(
					'n'     => (int) $c['installments'],
					'per'   => (float) $c['installment_amount'],
					'total' => (float) $c['total_amount'],
					'rate'  => isset( $c['installment_rate'] ) ? (float) $c['installment_rate'] : 0.0,
					'cft'   => $cft,
				);
			}
			if ( $costs ) {
				$entries[] = array(
					'issuer' => array(
						'id'   => isset( $entry['issuer']['id'] ) ? (string) $entry['issuer']['id'] : '',
						'name' => isset( $entry['issuer']['name'] ) ? sanitize_text_field( $entry['issuer']['name'] ) : '',
					),
					'costs'  => $costs,
				);
			}
		}

		return array_slice( $entries, 0, 40 );
	}

	public static function ajax_installments() {
		// Endpoint público de solo lectura (la página puede estar cacheada, por eso no usa nonce).
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$pm     = isset( $_GET['pm'] ) ? sanitize_key( wp_unslash( $_GET['pm'] ) ) : '';
		$amount = isset( $_GET['amount'] ) ? round( (float) wp_unslash( $_GET['amount'] ), 2 ) : 0;
		// phpcs:enable

		if ( ! preg_match( '/^[a-z0-9_]{2,40}$/', $pm ) || $amount < 1 || $amount > 100000000 ) {
			wp_send_json_error( array( 'message' => 'Datos inválidos.' ), 400 );
		}

		$cache_key = 'mpim_i_' . md5( $pm . '|' . $amount );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			self::send_cached( $cached, 300 );
		}

		$creds = MPIM_Credentials::get();
		if ( '' === $creds['access_token'] ) {
			wp_send_json_error( array( 'message' => 'Sin credenciales.' ), 503 );
		}

		if ( self::throttled() ) {
			wp_send_json_error( array( 'message' => 'Demasiadas consultas. Probá en un minuto.' ), 429 );
		}

		$entries = self::fetch_installments( $pm, $amount, $creds['access_token'] );
		if ( is_wp_error( $entries ) ) {
			wp_send_json_error( array( 'message' => 'No disponible.' ), 502 );
		}

		set_transient( $cache_key, $entries, empty( $entries ) ? MINUTE_IN_SECONDS : 15 * MINUTE_IN_SECONDS );
		self::send_cached( $entries, empty( $entries ) ? 60 : 300 );
	}

	/**
	 * Lista de medios de pago (tarjetas) aceptados, cacheada 12 h.
	 * También la usa WP-Cron para precalentar la caché.
	 *
	 * @return array
	 */
	public static function get_payment_methods() {
		$cached = get_transient( 'liser_mpim_payment_methods' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$creds = MPIM_Credentials::get();
		if ( '' === $creds['access_token'] ) {
			return array();
		}

		$res = wp_remote_get(
			'https://api.mercadopago.com/v1/payment_methods',
			array(
				'timeout' => 10,
				'headers' => array( 'Authorization' => 'Bearer ' . $creds['access_token'] ),
			)
		);

		$list = array();
		if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
			$body = json_decode( wp_remote_retrieve_body( $res ), true );
			if ( is_array( $body ) ) {
				foreach ( $body as $pm ) {
					if ( empty( $pm['id'] ) || empty( $pm['name'] ) ) {
						continue;
					}
					$type = isset( $pm['payment_type_id'] ) ? $pm['payment_type_id'] : '';
					if ( ! in_array( $type, array( 'credit_card', 'debit_card' ), true ) ) {
						continue;
					}
					if ( isset( $pm['status'] ) && 'active' !== $pm['status'] ) {
						continue;
					}
					$list[ $pm['id'] ] = array(
						'id'    => sanitize_key( $pm['id'] ),
						'name'  => sanitize_text_field( $pm['name'] ),
						'type'  => sanitize_key( $type ),
						'thumb' => ! empty( $pm['secure_thumbnail'] ) ? self::safe_thumb( $pm['secure_thumbnail'] ) : '',
					);
				}
			}
		}

		// Tarjetas de crédito primero.
		$list = array_values( $list );
		usort(
			$list,
			function ( $a, $b ) {
				return strcmp( $a['type'], $b['type'] ) ?: strcmp( $a['name'], $b['name'] );
			}
		);
		$list = array_slice( $list, 0, 40 );

		// Si falló, se cachea vacío unos minutos para no golpear la API en cada visita.
		set_transient( 'liser_mpim_payment_methods', $list, empty( $list ) ? 10 * MINUTE_IN_SECONDS : 12 * HOUR_IN_SECONDS );

		return $list;
	}

	public static function ajax_payment_methods() {
		$list = self::get_payment_methods();
		self::send_cached( $list, empty( $list ) ? 60 : 600 );
	}
}
