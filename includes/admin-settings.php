<?php
defined( 'ABSPATH' ) || exit;

/**
 * Panel de administración (WooCommerce > MP Calculadora de Cuotas) con la Settings API.
 */
class MPIM_Admin {

	const PAGE = 'liser-mpim-settings';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		// options.php exige 'manage_options' por defecto; se alinea con el permiso del menú (WooCommerce).
		add_filter( 'option_page_capability_mpim_group', array( __CLASS__, 'capability' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_liser_mpim_test_connection', array( __CLASS__, 'ajax_test_connection' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MPIM_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
	}

	public static function action_links( $links ) {
		$url = admin_url( 'admin.php?page=' . self::PAGE );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">Ajustes</a>' );
		return $links;
	}

	public static function row_meta( $links, $file ) {
		if ( plugin_basename( MPIM_FILE ) === $file ) {
			$links[] = '<a href="https://liser.net/" target="_blank" rel="noopener">Sitio del autor</a>';
		}
		return $links;
	}

	public static function capability() {
		return 'manage_woocommerce';
	}

	public static function menu() {
		add_submenu_page(
			'woocommerce',
			'MP Calculadora de Cuotas',
			'MP Calculadora de Cuotas',
			'manage_woocommerce',
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	/* --------------------------------------------------------------------
	 * Registro de ajustes y campos
	 * ------------------------------------------------------------------ */

	public static function register() {
		register_setting(
			'mpim_group',
			MPIM_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => mpim_defaults(),
			)
		);

		// 1. Integración con Mercado Pago.
		add_settings_section( 'mpim_conn', 'Integración con Mercado Pago', array( __CLASS__, 'section_conn' ), self::PAGE );
		add_settings_field( 'mp_enabled', 'Integración', array( __CLASS__, 'field_mp_enabled' ), self::PAGE, 'mpim_conn' );
		add_settings_field( 'credentials_source', 'Origen de credenciales', array( __CLASS__, 'field_source' ), self::PAGE, 'mpim_conn', array( 'class' => 'liser-mpim-cred-row' ) );
		add_settings_field( 'access_token', 'Access Token', array( __CLASS__, 'field_access_token' ), self::PAGE, 'mpim_conn', array( 'class' => 'liser-mpim-cred-row' ) );

		// 2. Canales de venta (opcional).
		add_settings_section( 'mpim_channels', 'Canales de venta (opcional)', array( __CLASS__, 'section_channels' ), self::PAGE );
		add_settings_field( 'channels_enabled', 'Preguntar el canal', array( __CLASS__, 'field_channels_enabled' ), self::PAGE, 'mpim_channels' );
		add_settings_field( 'channels_title', 'Pregunta', array( __CLASS__, 'field_text' ), self::PAGE, 'mpim_channels', array( 'key' => 'channels_title', 'wide' => true, 'class' => 'liser-mpim-ch-only' ) );
		add_settings_field( 'channels_intro', 'Texto debajo de la pregunta', array( __CLASS__, 'field_text' ), self::PAGE, 'mpim_channels', array( 'key' => 'channels_intro', 'wide' => true, 'class' => 'liser-mpim-ch-only' ) );
		add_settings_field( 'channels', 'Canales', array( __CLASS__, 'field_channels' ), self::PAGE, 'mpim_channels', array( 'class' => 'liser-mpim-ch-only' ) );

		// 3. Métodos de pago.
		add_settings_section( 'mpim_methods', 'Métodos de pago del modal', array( __CLASS__, 'section_methods' ), self::PAGE );
		add_settings_field( 'methods', '', array( __CLASS__, 'field_methods' ), self::PAGE, 'mpim_methods', array( 'class' => 'liser-mpim-full-row' ) );

		// 4. Textos y apariencia.
		add_settings_section( 'mpim_look', 'Textos y apariencia', '__return_false', self::PAGE );
		add_settings_field( 'position', 'Posición del botón', array( __CLASS__, 'field_position' ), self::PAGE, 'mpim_look' );
		add_settings_field( 'button_text', 'Texto del botón', array( __CLASS__, 'field_text' ), self::PAGE, 'mpim_look', array( 'key' => 'button_text' ) );
		add_settings_field( 'btn_style', 'Estilo del botón', array( __CLASS__, 'field_button_style' ), self::PAGE, 'mpim_look' );
		add_settings_field( 'modal_title', 'Título del modal', array( __CLASS__, 'field_text' ), self::PAGE, 'mpim_look', array( 'key' => 'modal_title', 'desc' => 'Se muestra en la barra superior cuando hay un solo método de pago y como etiqueta de accesibilidad.' ) );
		add_settings_field( 'methods_title', 'Pregunta de métodos de pago', array( __CLASS__, 'field_text' ), self::PAGE, 'mpim_look', array( 'key' => 'methods_title', 'wide' => true, 'desc' => 'Se muestra arriba de los métodos de pago cuando hay más de uno activo.' ) );
		add_settings_field( 'modal_intro', 'Texto introductorio', array( __CLASS__, 'field_text' ), self::PAGE, 'mpim_look', array( 'key' => 'modal_intro', 'wide' => true, 'desc' => 'Opcional. Subtítulo que se muestra debajo de la pregunta de métodos de pago.' ) );
		add_settings_field( 'static_promos', 'Promociones', array( __CLASS__, 'field_promos' ), self::PAGE, 'mpim_look' );
		add_settings_field( 'color_primary', 'Color principal (botón y acentos)', array( __CLASS__, 'field_color' ), self::PAGE, 'mpim_look', array( 'key' => 'color_primary' ) );
		add_settings_field( 'color_button_text', 'Color del texto del botón', array( __CLASS__, 'field_color' ), self::PAGE, 'mpim_look', array( 'key' => 'color_button_text' ) );
		add_settings_field( 'color_modal_bg', 'Fondo del modal', array( __CLASS__, 'field_color' ), self::PAGE, 'mpim_look', array( 'key' => 'color_modal_bg' ) );
		add_settings_field( 'color_modal_text', 'Texto del modal', array( __CLASS__, 'field_color' ), self::PAGE, 'mpim_look', array( 'key' => 'color_modal_text' ) );
	}

	/* --------------------------------------------------------------------
	 * Sanitización
	 * ------------------------------------------------------------------ */

	private static function clamp_int( $input, $key, $min, $max, $default ) {
		if ( ! isset( $input[ $key ] ) || '' === $input[ $key ] || ! is_numeric( $input[ $key ] ) ) {
			return $default;
		}
		return (int) max( $min, min( $max, round( (float) $input[ $key ] ) ) );
	}

	/**
	 * Sanitiza todo el arreglo de ajustes. Es idempotente (WordPress puede llamarla dos veces).
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = mpim_defaults();
		$current  = mpim_get_settings();
		$out      = array();

		$out['mp_enabled']         = ! empty( $input['mp_enabled'] );
		$out['credentials_source'] = ( isset( $input['credentials_source'] ) && 'manual' === $input['credentials_source'] ) ? 'manual' : 'official';

		// El token no se muestra en el formulario: si llega vacío, se conserva el actual.
		$token               = isset( $input['access_token'] ) ? sanitize_text_field( $input['access_token'] ) : '';
		$out['access_token'] = '' !== $token ? $token : $current['access_token'];
		if ( ! empty( $input['clear_token'] ) ) {
			$out['access_token'] = '';
		}

		$out['channels_enabled'] = ! empty( $input['channels_enabled'] );
		foreach ( array( 'channels_title' => 'channels_title', 'channels_intro' => 'channels_intro' ) as $key => $dk ) {
			$val         = isset( $input[ $key ] ) ? sanitize_text_field( $input[ $key ] ) : '';
			$out[ $key ] = ( '' !== $val || 'channels_intro' === $key ) ? mb_substr( $val, 0, 120 ) : $defaults[ $dk ];
		}
		$out['channels'] = self::sanitize_channels( isset( $input['channels'] ) ? $input['channels'] : array() );

		$channel_ids    = wp_list_pluck( $out['channels'], 'id' );
		$out['methods'] = self::sanitize_methods( isset( $input['methods'] ) ? $input['methods'] : array(), $channel_ids );

		$positions       = array( 'after_price', 'before_cart', 'after_cart', 'shortcode' );
		$out['position'] = ( isset( $input['position'] ) && in_array( $input['position'], $positions, true ) ) ? $input['position'] : $defaults['position'];

		// Estilo del botón (px).
		foreach ( array( 'btn_pad_top', 'btn_pad_right', 'btn_pad_bottom', 'btn_pad_left' ) as $key ) {
			$out[ $key ] = self::clamp_int( $input, $key, 0, 80, $defaults[ $key ] );
		}
		foreach ( array( 'btn_mar_top', 'btn_mar_right', 'btn_mar_bottom', 'btn_mar_left' ) as $key ) {
			$out[ $key ] = self::clamp_int( $input, $key, 0, 120, $defaults[ $key ] );
		}
		$fs                   = self::clamp_int( $input, 'btn_font_size', 0, 40, 0 );
		$out['btn_font_size'] = ( $fs > 0 && $fs < 10 ) ? 10 : $fs;
		$out['btn_bold']      = ! empty( $input['btn_bold'] );
		$out['btn_underline'] = ! empty( $input['btn_underline'] );

		foreach ( array( 'button_text', 'modal_title', 'methods_title' ) as $key ) {
			$val         = isset( $input[ $key ] ) ? sanitize_text_field( $input[ $key ] ) : '';
			$out[ $key ] = '' !== $val ? $val : $defaults[ $key ];
		}
		$out['modal_intro'] = isset( $input['modal_intro'] ) ? sanitize_text_field( $input['modal_intro'] ) : '';

		foreach ( array( 'color_primary', 'color_button_text', 'color_modal_bg', 'color_modal_text' ) as $key ) {
			$color       = isset( $input[ $key ] ) ? sanitize_hex_color( $input[ $key ] ) : '';
			$out[ $key ] = $color ? $color : $defaults[ $key ];
		}

		$out['static_promos'] = isset( $input['static_promos'] ) ? sanitize_textarea_field( $input['static_promos'] ) : '';

		delete_transient( 'liser_mpim_payment_methods' );
		if ( ! wp_next_scheduled( 'mpim_warm_methods' ) ) {
			wp_schedule_single_event( time() + 5, 'mpim_warm_methods' );
		}

		return $out;
	}

	/**
	 * Valida los canales de venta (máx. 6). Si no queda ninguno válido, se usan los de ejemplo.
	 */
	public static function sanitize_channels( $raw ) {
		$raw  = is_array( $raw ) ? $raw : array();
		$out  = array();
		$seen = array();

		foreach ( array_slice( $raw, 0, 6, true ) as $c ) {
			if ( ! is_array( $c ) ) {
				continue;
			}
			$id = isset( $c['id'] ) ? sanitize_key( $c['id'] ) : '';
			if ( ! preg_match( '/^c_[a-z0-9]{4,12}$/', $id ) ) {
				$tries = 0;
				do {
					$id = 'c_' . strtolower( wp_generate_password( 8, false, false ) );
					++$tries;
				} while ( isset( $seen[ $id ] ) && $tries < 10 );
			}
			if ( isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;

			$name  = isset( $c['name'] ) ? trim( sanitize_text_field( $c['name'] ) ) : '';
			$out[] = array(
				'id'          => $id,
				'name'        => mb_substr( '' !== $name ? $name : 'Canal', 0, 40 ),
				'description' => mb_substr( isset( $c['description'] ) ? trim( sanitize_text_field( $c['description'] ) ) : '', 0, 100 ),
				'icon'        => ( isset( $c['icon'] ) && isset( mpim_icons()[ $c['icon'] ] ) ) ? $c['icon'] : '',
				'badge'       => mb_substr( isset( $c['badge'] ) ? trim( sanitize_text_field( $c['badge'] ) ) : '', 0, 24 ),
			);
		}

		return $out ? $out : mpim_default_channels();
	}

	/**
	 * Valida la lista de métodos. Mercado Pago ('mp') siempre existe y queda primero.
	 *
	 * @param array      $raw         Métodos del formulario.
	 * @param array|null $channel_ids Ids de canales válidos (null = sin filtrar por existencia).
	 */
	public static function sanitize_methods( $raw, $channel_ids = null ) {
		$raw    = is_array( $raw ) ? $raw : array();
		$mp     = null;
		$others = array();
		$seen   = array();

		foreach ( array_slice( $raw, 0, 30, true ) as $m ) {
			if ( ! is_array( $m ) ) {
				continue;
			}

			$id    = isset( $m['id'] ) ? sanitize_key( $m['id'] ) : '';
			$is_mp = ( 'mp' === $id );
			$is_gw = ! $is_mp && (bool) preg_match( '/^gw_[a-z0-9_\-]{1,60}$/', $id ); // método de la tienda
			if ( ! $is_mp && ! $is_gw && ! preg_match( '/^m_[a-z0-9]{4,12}$/', $id ) ) {
				// Método nuevo (o id inválido): se genera un id propio que no choque con los demás.
				$tries = 0;
				do {
					$id = 'm_' . strtolower( wp_generate_password( 8, false, false ) );
					++$tries;
				} while ( isset( $seen[ $id ] ) && $tries < 10 );
			}
			if ( isset( $seen[ $id ] ) ) {
				continue; // id repetido en el formulario.
			}
			$seen[ $id ] = true;

			$name = isset( $m['name'] ) ? trim( sanitize_text_field( $m['name'] ) ) : '';
			if ( '' === $name && ! $is_gw ) {
				// En los métodos de la tienda el nombre vacío significa "usar el título de WooCommerce".
				$name = $is_mp ? 'Mercado Pago' : 'Método de pago';
			}

			$adj_type = ( isset( $m['adj_type'] ) && in_array( $m['adj_type'], array( 'discount', 'surcharge' ), true ) ) ? $m['adj_type'] : 'none';
			$adj_pct  = isset( $m['adj_percent'] ) ? round( max( 0, min( 100, (float) str_replace( ',', '.', (string) $m['adj_percent'] ) ) ), 2 ) : 0.0;
			if ( $adj_pct <= 0 ) {
				$adj_type = 'none';
				$adj_pct  = 0.0;
			}

			$rows = array();
			if ( isset( $m['rows'] ) && is_array( $m['rows'] ) ) {
				foreach ( $m['rows'] as $r ) {
					if ( ! is_array( $r ) ) {
						continue;
					}
					$n = isset( $r['n'] ) ? (int) $r['n'] : 0;
					if ( $n < 1 || $n > 60 ) {
						continue;
					}
					$rate        = isset( $r['rate'] ) ? round( max( 0, min( 500, (float) str_replace( ',', '.', (string) $r['rate'] ) ) ), 2 ) : 0.0;
					$rows[ $n ]  = array( 'n' => $n, 'rate' => $rate );
				}
				ksort( $rows );
			}

			// Canales: "todos" (vacío) o solo los marcados. Sin ninguno marcado equivale a "todos".
			$chs  = array();
			$some = isset( $m['ch_scope'] ) ? ( 'some' === $m['ch_scope'] ) : ! empty( $m['channels'] );
			if ( $some && isset( $m['channels'] ) && is_array( $m['channels'] ) ) {
				foreach ( $m['channels'] as $cid ) {
					$cid = is_string( $cid ) ? sanitize_key( $cid ) : '';
					if ( preg_match( '/^c_[a-z0-9]{4,12}$/', $cid ) && ( null === $channel_ids || in_array( $cid, $channel_ids, true ) ) ) {
						$chs[ $cid ] = $cid;
					}
				}
			}

			$clean = array(
				'id'          => $id,
				'enabled'     => ! empty( $m['enabled'] ),
				'name'        => mb_substr( $name, 0, 60 ),
				'description' => mb_substr( isset( $m['description'] ) ? trim( sanitize_text_field( $m['description'] ) ) : '', 0, 160 ),
				'adj_type'    => $adj_type,
				'adj_percent' => $adj_pct,
				'icon'        => ( isset( $m['icon'] ) && isset( mpim_icons()[ $m['icon'] ] ) ) ? $m['icon'] : '',
				'badge'       => mb_substr( isset( $m['badge'] ) ? trim( sanitize_text_field( $m['badge'] ) ) : '', 0, 24 ),
				'mode'        => ( isset( $m['mode'] ) && 'installments' === $m['mode'] ) ? 'installments' : 'single',
				'rows'        => array_slice( array_values( $rows ), 0, 36 ),
				'channels'    => array_values( $chs ),
			);

			if ( $is_mp ) {
				$mp = $clean;
			} else {
				$others[] = $clean;
			}
		}

		if ( null === $mp ) {
			$mp = mpim_default_methods()[0];
		}

		return array_merge( array( $mp ), $others );
	}

	/* --------------------------------------------------------------------
	 * Render de campos
	 * ------------------------------------------------------------------ */

	public static function section_conn() {
		$creds  = MPIM_Credentials::get();
		$has_at = '' !== $creds['access_token'];
		$src    = 'official' === $creds['source'] ? 'plugin oficial' . ( $creds['test_mode'] ? ' (modo TEST)' : ' (producción)' ) : 'ajustes manuales';

		echo '<div class="liser-mpim-on-only">';
		echo '<p>Credenciales activas desde: <strong>' . esc_html( $src ) . '</strong>. ';
		echo 'Access Token: ' . ( $has_at ? '<span style="color:#1a7f37">&#10003; detectado</span>' : '<span style="color:#b32d2e">&#10007; no encontrado</span>' ) . '</p>';
		echo '<p><button type="button" class="button" id="liser-mpim-test-conn">Probar conexión</button> <span id="liser-mpim-test-result" style="margin-left:8px"></span></p>';
		echo '</div>';
		echo '<p class="liser-mpim-off-only description">Integración desactivada: el modal usa solo las cuotas que configures a mano en la pestaña Métodos de pago.</p>';
	}

	public static function section_methods() {
		echo '<p>Acá se listan <strong>Mercado Pago</strong> y todos los <strong>métodos de pago activos en tu tienda</strong> (WooCommerce &gt; Ajustes &gt; Pagos: transferencia, efectivo, etc.), que aparecen solos. Elegí cuáles se muestran en el modal y cómo. Si hay más de uno activo, el cliente primero elige cómo quiere pagar; si hay uno solo, ve directamente su contenido.</p>';
		echo '<p class="description"><strong>Importante:</strong> este plugin solo <em>lee</em> los métodos de pago de la tienda. No los crea, no los modifica ni los activa o desactiva, y no cambia el checkout ni los pedidos. Todo lo que configures acá (incluidos los interruptores, nombres, descuentos y recargos) afecta únicamente a cómo se ve el modal.</p>';
	}

	public static function section_channels() {
		echo '<p>¿Vendés por distintos canales, por ejemplo <strong>online</strong> y en una <strong>sucursal</strong> con posnet (con otros intereses)? Activá esta opción y el modal primero le pregunta al cliente dónde va a comprar. Después muestra solo los métodos de pago de ese canal.</p>';
		echo '<p class="description liser-mpim-ch-only"><strong>Cómo se usa:</strong> 1) definí tus canales acá; 2) en cada método de pago (pestaña Métodos de pago) elegí en qué canales se muestra. Para tener cuotas distintas por canal, creá un método propio por cada uno (ej: &quot;Tarjeta en sucursal&quot; con sus cuotas, solo en Sucursal) y dejá Mercado Pago solo en Online.</p>';
		echo '<p class="description liser-mpim-ch-off">Si no lo activás, el modal funciona igual que siempre, sin preguntar el canal.</p>';
	}

	public static function field_channels_enabled() {
		$s = mpim_get_settings();
		printf(
			'<label><input type="checkbox" id="liser-mpim-channels-enabled" name="%s" value="1" %s> <strong>Preguntar primero dónde se realiza la compra</strong></label>',
			esc_attr( self::name( 'channels_enabled' ) ),
			checked( ! empty( $s['channels_enabled'] ), true, false )
		);
	}

	public static function field_channels() {
		$s = mpim_get_settings();
		echo '<div id="liser-mpim-channels-list">';
		foreach ( $s['channels'] as $c ) {
			self::render_channel( $c['id'], $c );
		}
		echo '</div>';
		echo '<p><button type="button" class="button button-secondary" id="liser-mpim-add-channel">+ Agregar canal</button> <span class="description">Máximo 6. Los canales nuevos aparecen en cada método después de guardar.</span></p>';
		echo '<template id="liser-mpim-tpl-channel">';
		self::render_channel( '__C__', array( 'id' => '', 'name' => 'Nuevo canal', 'description' => '', 'icon' => 'store', 'badge' => '' ) );
		echo '</template>';
	}

	private static function render_channel( $key, $c ) {
		$base = MPIM_OPTION . '[channels][' . $key . ']';
		?>
		<div class="liser-mpim-channel">
			<input type="hidden" name="<?php echo esc_attr( $base . '[id]' ); ?>" value="<?php echo esc_attr( $c['id'] ); ?>">
			<div class="liser-mpim-grid liser-mpim-grid--four">
				<p><label>Nombre<br><input type="text" maxlength="40" name="<?php echo esc_attr( $base . '[name]' ); ?>" value="<?php echo esc_attr( $c['name'] ); ?>" placeholder="Ej: Online"></label></p>
				<p><label>Descripción<br><input type="text" maxlength="100" name="<?php echo esc_attr( $base . '[description]' ); ?>" value="<?php echo esc_attr( $c['description'] ); ?>" placeholder="Ej: Comprá desde casa"></label></p>
				<p><label>Ícono<br>
					<select name="<?php echo esc_attr( $base . '[icon]' ); ?>">
						<option value="" <?php selected( $c['icon'], '' ); ?>>Automático</option>
						<?php foreach ( mpim_icons() as $icon_key => $icon_label ) : ?>
							<option value="<?php echo esc_attr( $icon_key ); ?>" <?php selected( $c['icon'], $icon_key ); ?>><?php echo esc_html( $icon_label ); ?></option>
						<?php endforeach; ?>
					</select></label></p>
				<p><label>Etiqueta destacada<br><input type="text" maxlength="24" name="<?php echo esc_attr( $base . '[badge]' ); ?>" value="<?php echo esc_attr( $c['badge'] ); ?>" placeholder="Ej: La mejor opción"></label></p>
			</div>
			<button type="button" class="button-link button-link-delete liser-mpim-remove-channel">Eliminar canal</button>
		</div>
		<?php
	}

	private static function name( $key ) {
		return MPIM_OPTION . '[' . $key . ']';
	}

	public static function field_mp_enabled() {
		$s = mpim_get_settings();
		printf(
			'<label><input type="checkbox" id="liser-mpim-mp-enabled" name="%s" value="1" %s> <strong>Activar integración con Mercado Pago</strong></label>',
			esc_attr( self::name( 'mp_enabled' ) ),
			checked( ! empty( $s['mp_enabled'] ), true, false )
		);
		echo '<p class="description"><strong>Activada:</strong> el modal consulta a Mercado Pago las tarjetas, bancos y cuotas reales (no se configuran a mano). <strong>Desactivada:</strong> el plugin sigue funcionando con los métodos y cuotas que configures manualmente.</p>';
	}

	public static function field_source() {
		$s = mpim_get_settings();
		foreach ( array( 'official' => 'Usar credenciales del plugin oficial de Mercado Pago', 'manual' => 'Ingresar el Access Token manualmente' ) as $val => $label ) {
			printf(
				'<label style="display:block;margin-bottom:6px"><input type="radio" name="%s" value="%s" %s> %s</label>',
				esc_attr( self::name( 'credentials_source' ) ),
				esc_attr( $val ),
				checked( $s['credentials_source'], $val, false ),
				esc_html( $label )
			);
		}
		echo '<p class="description">Con el plugin oficial se respeta su modo TEST/Producción automáticamente.</p>';
	}

	public static function field_access_token() {
		$s   = mpim_get_settings();
		$has = '' !== $s['access_token'];
		printf( '<input type="password" class="regular-text code" name="%s" value="" autocomplete="new-password" placeholder="%s">', esc_attr( self::name( 'access_token' ) ), $has ? esc_attr( '•••••••• guardado (dejalo vacío para conservarlo)' ) : 'APP_USR-...' );
		if ( $has ) {
			printf( '<p><label><input type="checkbox" name="%s" value="1"> Borrar el Access Token guardado</label></p>', esc_attr( self::name( 'clear_token' ) ) );
		}
		echo '<p class="description">Es la única credencial necesaria. Se usa solo del lado del servidor y nunca se imprime en la página.</p>';
	}

	/* ---------- Métodos de pago (repetidor) ---------- */

	private static function num( $v ) {
		$s = rtrim( rtrim( number_format( (float) $v, 2, '.', '' ), '0' ), '.' );
		return '' === $s ? '0' : $s;
	}

	public static function field_methods() {
		$s       = mpim_get_settings();
		$methods = MPIM_Gateways::merge( $s['methods'], MPIM_Gateways::get_enabled( true ) );

		echo '<div id="liser-mpim-methods-list">';
		foreach ( $methods as $m ) {
			self::render_method( $m['id'], $m );
		}
		echo '</div>';

		echo '<p><button type="button" class="button button-secondary" id="liser-mpim-add-method">+ Agregar método de pago</button></p>';

		// Plantillas que usa el JS del admin (los marcadores __M__ y __R__ se reemplazan por claves únicas).
		echo '<template id="liser-mpim-tpl-method">';
		self::render_method( '__M__', array_merge( mpim_method_defaults(), array( 'name' => 'Nuevo método de pago' ) ) );
		echo '</template>';
		echo '<template id="liser-mpim-tpl-row">';
		self::render_row( '__M__', '__R__', array( 'n' => 3, 'rate' => 0 ) );
		echo '</template>';
	}

	private static function render_row( $key, $rkey, $r ) {
		$base = MPIM_OPTION . '[methods][' . $key . '][rows][' . $rkey . ']';
		?>
		<tr class="liser-mpim-row">
			<td><input type="number" class="small-text" min="1" max="60" step="1" name="<?php echo esc_attr( $base . '[n]' ); ?>" value="<?php echo esc_attr( (int) $r['n'] ); ?>" aria-label="Cantidad de cuotas"> cuotas</td>
			<td><input type="number" class="small-text" min="0" max="500" step="0.01" name="<?php echo esc_attr( $base . '[rate]' ); ?>" value="<?php echo esc_attr( self::num( $r['rate'] ) ); ?>" aria-label="Interés total en porcentaje"> % de interés total</td>
			<td><button type="button" class="button-link button-link-delete liser-mpim-remove-row">Quitar</button></td>
		</tr>
		<?php
	}

	private static function render_method( $key, $m ) {
		$is_mp     = ( 'mp' === $m['id'] );
		$is_gw     = ( 0 === strpos( (string) $m['id'], 'gw_' ) );
		$gw_active = $is_gw && ! empty( $m['gw_active'] );
		$gw_title  = $is_gw && isset( $m['gw_title'] ) ? $m['gw_title'] : '';
		$base      = MPIM_OPTION . '[methods][' . $key . ']';
		$mode  = ( 'installments' === $m['mode'] ) ? 'installments' : 'single';
		$adj   = in_array( $m['adj_type'], array( 'discount', 'surcharge' ), true ) ? $m['adj_type'] : 'none';
		$rows  = is_array( $m['rows'] ) ? array_values( $m['rows'] ) : array();
		$chs_all  = mpim_get_settings()['channels'];
		$chs_sel  = is_array( $m['channels'] ) ? $m['channels'] : array();
		$scope    = $chs_sel ? 'some' : 'all';
		$title = '' !== $m['name'] ? $m['name'] : ( '' !== $gw_title ? $gw_title : 'Método de pago' );
		?>
		<div class="liser-mpim-method<?php echo $is_mp ? ' liser-mpim-method--mp' : ''; ?><?php echo $is_gw ? ' liser-mpim-method--store' : ''; ?><?php echo ( $is_gw && ! $gw_active ) ? ' liser-mpim-method--inactive' : ''; ?>" data-key="<?php echo esc_attr( $key ); ?>" data-mode="<?php echo esc_attr( $mode ); ?>" data-adj="<?php echo esc_attr( $adj ); ?>">
			<input type="hidden" name="<?php echo esc_attr( $base . '[id]' ); ?>" value="<?php echo esc_attr( $m['id'] ); ?>">

			<div class="liser-mpim-method__head">
				<label class="liser-mpim-switch">
					<input type="checkbox" name="<?php echo esc_attr( $base . '[enabled]' ); ?>" value="1" <?php checked( ! empty( $m['enabled'] ) ); ?>>
					<span>Mostrar en el modal</span>
				</label>
				<strong class="liser-mpim-method__title"><?php echo esc_html( $title ); ?></strong>
				<?php if ( $is_mp ) : ?>
					<span class="liser-mpim-pill">Mercado Pago</span>
				<?php elseif ( $is_gw ) : ?>
					<span class="liser-mpim-pill liser-mpim-pill--store">Método de la tienda</span>
					<?php if ( ! $gw_active ) : ?>
						<span class="liser-mpim-pill liser-mpim-pill--off">No activo en la tienda</span>
					<?php endif; ?>
				<?php endif; ?>
				<button type="button" class="button-link liser-mpim-collapse" aria-expanded="true">Ocultar</button>
				<?php if ( ! $is_mp && ( ! $is_gw || ! $gw_active ) ) : ?>
					<button type="button" class="button-link button-link-delete liser-mpim-remove-method"><?php echo $is_gw ? 'Quitar configuración' : 'Eliminar'; ?></button>
				<?php endif; ?>
			</div>

			<div class="liser-mpim-method__body">
				<?php if ( $is_gw ) : ?>
					<p class="liser-mpim-store-note">
						<?php if ( $gw_active ) : ?>
							Método activo en WooCommerce (<code><?php echo esc_html( $m['gw_id'] ); ?></code>). Solo se lee: lo que cambies acá afecta únicamente al modal. Para desactivarlo en la tienda, hacelo en WooCommerce &gt; Ajustes &gt; Pagos.
						<?php else : ?>
							Este método ya no está activo en WooCommerce, por eso <strong>no se muestra en el modal</strong>. Si lo volvés a activar en la tienda, se usará esta configuración.
						<?php endif; ?>
					</p>
				<?php endif; ?>
				<div class="liser-mpim-grid">
					<p>
						<label>Nombre en el modal<br>
							<input type="text" class="liser-mpim-name" maxlength="60" name="<?php echo esc_attr( $base . '[name]' ); ?>" value="<?php echo esc_attr( $m['name'] ); ?>"<?php echo '' !== $gw_title ? ' placeholder="' . esc_attr( $gw_title ) . '"' : ''; ?>>
						</label>
					</p>
					<p>
						<label>Descripción en el modal<br>
							<input type="text" maxlength="160" name="<?php echo esc_attr( $base . '[description]' ); ?>" value="<?php echo esc_attr( $m['description'] ); ?>" placeholder="Ej: Transferencia o depósito, acreditación inmediata">
						</label>
					</p>
				</div>

				<div class="liser-mpim-grid liser-mpim-grid--half">
					<p>
						<label>Ícono<br>
							<select name="<?php echo esc_attr( $base . '[icon]' ); ?>">
								<option value="" <?php selected( $m['icon'], '' ); ?>>Automático</option>
								<?php foreach ( mpim_icons() as $icon_key => $icon_label ) : ?>
									<option value="<?php echo esc_attr( $icon_key ); ?>" <?php selected( $m['icon'], $icon_key ); ?>><?php echo esc_html( $icon_label ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
					</p>
					<p>
						<label>Etiqueta destacada (opcional)<br>
							<input type="text" maxlength="24" name="<?php echo esc_attr( $base . '[badge]' ); ?>" value="<?php echo esc_attr( $m['badge'] ); ?>" placeholder="Ej: La mejor opción">
						</label>
					</p>
				</div>

				<div class="liser-mpim-ch-only liser-mpim-ch-scope" data-scope="<?php echo esc_attr( $scope ); ?>">
					<p class="liser-mpim-ch-scope__line">
						<strong>Se muestra en:</strong>
						<label><input type="radio" class="liser-mpim-scope" name="<?php echo esc_attr( $base . '[ch_scope]' ); ?>" value="all" <?php checked( $scope, 'all' ); ?>> Todos los canales</label>
						<label><input type="radio" class="liser-mpim-scope" name="<?php echo esc_attr( $base . '[ch_scope]' ); ?>" value="some" <?php checked( $scope, 'some' ); ?>> Solo en algunos</label>
					</p>
					<p class="liser-mpim-ch-scope__list">
						<?php foreach ( $chs_all as $c ) : ?>
							<label><input type="checkbox" name="<?php echo esc_attr( $base . '[channels][]' ); ?>" value="<?php echo esc_attr( $c['id'] ); ?>" <?php checked( in_array( $c['id'], $chs_sel, true ) ); ?>> <?php echo esc_html( $c['name'] ); ?></label>
						<?php endforeach; ?>
					</p>
				</div>

				<p class="liser-mpim-adj-line">
					<label>Descuento o recargo:
						<select class="liser-mpim-adj-type" name="<?php echo esc_attr( $base . '[adj_type]' ); ?>">
							<option value="none" <?php selected( $adj, 'none' ); ?>>Sin ajuste</option>
							<option value="discount" <?php selected( $adj, 'discount' ); ?>>Descuento</option>
							<option value="surcharge" <?php selected( $adj, 'surcharge' ); ?>>Recargo</option>
						</select>
					</label>
					<span class="liser-mpim-adj-pct">
						<input type="number" class="small-text" min="0" max="100" step="0.01" name="<?php echo esc_attr( $base . '[adj_percent]' ); ?>" value="<?php echo esc_attr( self::num( $m['adj_percent'] ) ); ?>" aria-label="Porcentaje"> %
					</span>
					<span class="description">Solo se muestra en el modal; no modifica el carrito.</span>
				</p>

				<?php if ( $is_mp ) : ?>
					<div class="liser-mpim-callout liser-mpim-on-only">
						<strong>Cuotas automáticas.</strong> Con la integración activa, el modal muestra las tarjetas, los bancos y las cuotas reales disponibles en tu cuenta de Mercado Pago, así que no se configuran acá. Desactivá la integración (pestaña Mercado Pago) para cargarlas a mano.
					</div>
				<?php endif; ?>

				<div class="liser-mpim-pay<?php echo $is_mp ? ' liser-mpim-off-only' : ''; ?>">
					<p class="liser-mpim-pay-type">
						<strong>Tipo de pago:</strong>
						<label><input type="radio" class="liser-mpim-mode" name="<?php echo esc_attr( $base . '[mode]' ); ?>" value="single" <?php checked( $mode, 'single' ); ?>> Un solo pago</label>
						<label><input type="radio" class="liser-mpim-mode" name="<?php echo esc_attr( $base . '[mode]' ); ?>" value="installments" <?php checked( $mode, 'installments' ); ?>> En cuotas</label>
					</p>

					<p class="description liser-mpim-if-single">En el modal se muestra el precio y, si configuraste un descuento o recargo, el monto del ajuste y el total.</p>

					<div class="liser-mpim-if-inst">
						<table class="liser-mpim-rows">
							<tbody>
								<?php
								foreach ( $rows as $i => $r ) {
									self::render_row( $key, 'r' . $i, $r );
								}
								?>
							</tbody>
						</table>
						<p><button type="button" class="button liser-mpim-add-row">+ Agregar cuotas</button></p>
						<p class="description">El interés es el porcentaje <em>total</em> sobre el precio (0 = sin interés). Ej: 12 cuotas con 35% de interés total sobre $100.000 = 12 cuotas de $11.250.</p>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/* ---------- Resto de campos ---------- */

	public static function field_position() {
		$s    = mpim_get_settings();
		$opts = array(
			'after_price' => 'Debajo del precio',
			'before_cart' => 'Antes del botón "Añadir al carrito"',
			'after_cart'  => 'Debajo del botón "Añadir al carrito"',
			'shortcode'   => 'Solo con shortcode [liser_mpim_button]',
		);
		printf( '<select name="%s">', esc_attr( self::name( 'position' ) ) );
		foreach ( $opts as $val => $label ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $val ), selected( $s['position'], $val, false ), esc_html( $label ) );
		}
		echo '</select>';
	}

	public static function field_text( $args ) {
		$s    = mpim_get_settings();
		$key  = $args['key'];
		$wide = ! empty( $args['wide'] );
		printf( '<input type="text" class="%s" name="%s" value="%s">', $wide ? 'large-text' : 'regular-text', esc_attr( self::name( $key ) ), esc_attr( $s[ $key ] ) );
		if ( ! empty( $args['desc'] ) ) {
			echo '<p class="description">' . esc_html( $args['desc'] ) . '</p>';
		}
	}

	public static function field_promos() {
		$s = mpim_get_settings();
		printf( '<textarea class="large-text" rows="4" name="%s">%s</textarea>', esc_attr( self::name( 'static_promos' ) ), esc_textarea( $s['static_promos'] ) );
		echo '<p class="description">Una promoción por línea (ej: "20% de reintegro con Banco X los martes"). Se muestran al final del modal.</p>';
	}

	public static function field_button_style() {
		$s    = mpim_get_settings();
		$four = array(
			'pad' => array( 'Espaciado interno (padding)', 'Espacio entre el texto y el borde del botón.' ),
			'mar' => array( 'Margen exterior (margin)', 'Espacio alrededor del botón, respecto de lo que tiene cerca.' ),
		);
		$sides = array( 'top' => 'Arriba', 'right' => 'Derecha', 'bottom' => 'Abajo', 'left' => 'Izquierda' );

		echo '<div class="liser-mpim-btnstyle">';
		foreach ( $four as $grp => $info ) {
			echo '<fieldset class="liser-mpim-box"><legend>' . esc_html( $info[0] ) . ' <span class="description">(px)</span></legend><div class="liser-mpim-box__row">';
			foreach ( $sides as $side => $label ) {
				$key = 'btn_' . $grp . '_' . $side;
				printf(
					'<label>%1$s<br><input type="number" class="small-text" min="0" max="%2$d" step="1" name="%3$s" value="%4$d"></label>',
					esc_html( $label ),
					'pad' === $grp ? 80 : 120,
					esc_attr( self::name( $key ) ),
					(int) $s[ $key ]
				);
			}
			echo '</div><p class="description">' . esc_html( $info[1] ) . '</p></fieldset>';
		}
		echo '<fieldset class="liser-mpim-box"><legend>Texto</legend><div class="liser-mpim-box__row">';
		printf(
			'<label>Tamaño (px)<br><input type="number" class="small-text" min="0" max="40" step="1" name="%s" value="%d"></label>',
			esc_attr( self::name( 'btn_font_size' ) ),
			(int) $s['btn_font_size']
		);
		printf( '<label><input type="checkbox" name="%s" value="1" %s> Negrita</label>', esc_attr( self::name( 'btn_bold' ) ), checked( ! empty( $s['btn_bold'] ), true, false ) );
		printf( '<label><input type="checkbox" name="%s" value="1" %s> Subrayado</label>', esc_attr( self::name( 'btn_underline' ) ), checked( ! empty( $s['btn_underline'] ), true, false ) );
		echo '</div><p class="description">Tamaño 0 = usar el tamaño de texto del tema. El texto, la posición y los colores se configuran en los demás campos.</p></fieldset>';
		echo '</div>';
	}

	public static function field_color( $args ) {
		$s   = mpim_get_settings();
		$key = $args['key'];
		printf( '<input type="text" class="liser-mpim-color" name="%s" value="%s" data-default-color="%s">', esc_attr( self::name( $key ) ), esc_attr( $s[ $key ] ), esc_attr( mpim_defaults()[ $key ] ) );
	}

	/**
	 * Caja informativa: para qué sirve, autor y aviso de uso de IA.
	 */
	private static function render_about() {
		?>
		<div class="card" style="max-width:none;margin:16px 0 8px;padding:16px 20px;">
			<h2 style="margin-top:0;">Acerca de este plugin</h2>
			<p><strong>¿Para qué sirve?</strong> Agrega un botón en la página de cada producto que abre una ventana donde el cliente ve cómo puede pagar: las cuotas reales de Mercado Pago (con o sin interés) y los métodos de pago activos de tu tienda (transferencia, efectivo, etc.), cada uno con su descuento o recargo si querés. El plugin solo lee esos métodos y cambia únicamente el modal: no modifica el checkout ni los pagos de la tienda. Así conoce el costo antes de comprar, sin escribir ningún dato de su tarjeta.</p>
			<p><strong>Cómo funciona:</strong> con la integración de Mercado Pago activa consulta las cuotas en tiempo real desde tu servidor. Si la desactivás, o si Mercado Pago no responde, usa las cuotas configuradas manualmente.</p>
			<p><strong>Autor:</strong> Liser Developer &middot; <a href="https://liser.net/" target="_blank" rel="noopener">liser.net</a><br>
			<strong>Versión:</strong> <?php echo esc_html( MPIM_VERSION ); ?> &middot; <strong>Licencia:</strong> GPL-2.0-or-later</p>
			<p style="margin-bottom:0;"><strong>Uso de inteligencia artificial:</strong> este plugin fue desarrollado con asistencia de IA (Claude, de Anthropic) y revisado por el autor. Es un proyecto independiente: no está afiliado, avalado ni patrocinado por Mercado Pago. Probalo en un entorno de pruebas antes de usarlo en producción.</p>
		</div>
		<?php
	}

	/** Pestañas del panel: id => [etiqueta, id de la sección de ajustes]. */
	private static function tabs() {
		return array(
			'mp'       => array( 'Mercado Pago', 'mpim_conn' ),
			'channels' => array( 'Canales de venta', 'mpim_channels' ),
			'methods'  => array( 'Métodos de pago', 'mpim_methods' ),
			'look'     => array( 'Apariencia', 'mpim_look' ),
		);
	}

	/** Imprime una sección de ajustes (título, descripción y campos) como lo hace do_settings_sections(). */
	private static function print_section( $section_id ) {
		global $wp_settings_sections;
		$section = isset( $wp_settings_sections[ self::PAGE ][ $section_id ] ) ? $wp_settings_sections[ self::PAGE ][ $section_id ] : null;
		if ( ! $section ) {
			return;
		}
		if ( $section['title'] ) {
			echo '<h2>' . esc_html( $section['title'] ) . '</h2>';
		}
		if ( $section['callback'] ) {
			call_user_func( $section['callback'], $section );
		}
		echo '<table class="form-table" role="presentation">';
		do_settings_fields( self::PAGE, $section_id );
		echo '</table>';
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$s    = mpim_get_settings();
		$tabs = self::tabs();

		echo '<div class="wrap"><h1>MP Calculadora de Cuotas</h1>';
		echo '<p>Botón y modal en la ficha de producto para mostrar cómo se puede pagar. También podés usar el shortcode <code>[liser_mpim_button]</code>.</p>';

		echo '<form method="post" action="options.php" class="liser-mpim-admin-form" data-mp="' . ( $s['mp_enabled'] ? 'on' : 'off' ) . '" data-ch="' . ( $s['channels_enabled'] ? 'on' : 'off' ) . '">';
		settings_fields( 'mpim_group' );

		echo '<nav class="nav-tab-wrapper liser-mpim-tabs" aria-label="Secciones de ajustes">';
		$first = true;
		foreach ( $tabs as $id => $tab ) {
			printf(
				'<a href="#liser-mpim-tab-%1$s" class="nav-tab%2$s" data-tab="%1$s">%3$s</a>',
				esc_attr( $id ),
				$first ? ' nav-tab-active' : '',
				esc_html( $tab[0] )
			);
			$first = false;
		}
		echo '</nav>';

		foreach ( $tabs as $id => $tab ) {
			echo '<div class="liser-mpim-panel" id="liser-mpim-tab-' . esc_attr( $id ) . '" data-panel="' . esc_attr( $id ) . '">';
			self::print_section( $tab[1] );
			echo '</div>';
		}

		submit_button();
		echo '</form>';

		self::render_about();
		echo '</div>';
	}

	/* --------------------------------------------------------------------
	 * Assets y AJAX del admin
	 * ------------------------------------------------------------------ */

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) ) {
			return;
		}
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_style( 'liser-mpim-admin', MPIM_URL . 'assets/css/mp-admin.css', array(), MPIM_VERSION );
		wp_enqueue_script( 'liser-mpim-admin', MPIM_URL . 'assets/js/mp-admin.js', array( 'jquery', 'wp-color-picker' ), MPIM_VERSION, true );
		wp_localize_script(
			'liser-mpim-admin',
			'liserMpimAdmin',
			array(
				'nonce'   => wp_create_nonce( 'mpim_test' ),
				'confirm' => '¿Eliminar este método de pago?',
				'confirmChannel' => '¿Eliminar este canal? Los métodos que solo se mostraban en él pasarán a mostrarse en todos.',
			)
		);
	}

	public static function ajax_test_connection() {
		check_ajax_referer( 'mpim_test' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => 'Sin permisos.' ), 403 );
		}

		$creds = MPIM_Credentials::get();
		if ( '' === $creds['access_token'] ) {
			wp_send_json_error( array( 'message' => 'No hay Access Token configurado.' ) );
		}

		$res = wp_remote_get(
			'https://api.mercadopago.com/v1/payment_methods',
			array(
				'timeout' => 12,
				'headers' => array( 'Authorization' => 'Bearer ' . $creds['access_token'] ),
			)
		);

		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => 'No se pudo conectar: ' . $res->get_error_message() ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = json_decode( wp_remote_retrieve_body( $res ), true );

		if ( 200 === $code && is_array( $body ) ) {
			// Segunda prueba: consulta de cuotas por medio de pago (lo que usa el modal).
			$test_pm = '';
			foreach ( $body as $pm ) {
				if ( isset( $pm['payment_type_id'], $pm['id'] ) && 'credit_card' === $pm['payment_type_id'] ) {
					$test_pm = sanitize_key( $pm['id'] );
					break;
				}
			}
			$inst = '' !== $test_pm ? MPIM_Frontend::fetch_installments( $test_pm, 10000, $creds['access_token'] ) : array();

			if ( is_wp_error( $inst ) || empty( $inst ) ) {
				wp_send_json_error( array( 'message' => 'Token válido (' . count( $body ) . ' medios de pago), pero la consulta de cuotas por tarjeta no devolvió datos. Desactivá la integración y configurá las cuotas a mano, o avisame el resultado.' ) );
			}
			wp_send_json_success( array( 'message' => 'Conexión correcta: ' . count( $body ) . ' medios de pago y consulta de cuotas funcionando (' . $test_pm . ').' ) );
		}

		wp_send_json_error( array( 'message' => 'Mercado Pago respondió HTTP ' . $code . '. Revisá el Access Token.' ) );
	}
}
