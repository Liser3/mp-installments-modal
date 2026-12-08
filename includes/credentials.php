<?php
defined( 'ABSPATH' ) || exit;

/**
 * Resolución de credenciales de Mercado Pago.
 *
 * Solo hace falta el Access Token, y se usa únicamente del lado servidor:
 * nunca se imprime en la página ni se envía al navegador.
 */
class MPIM_Credentials {

	/**
	 * Nombres de las opciones donde el plugin oficial guarda sus credenciales.
	 * Se pueden ajustar con el filtro `mpim_official_option_names` si tu versión difiere.
	 */
	public static function official_option_names() {
		return apply_filters(
			'mpim_official_option_names',
			array(
				'access_token_prod' => '_mp_access_token_prod',
				'access_token_test' => '_mp_access_token_test',
				'test_mode'         => 'checkbox_checkout_test_mode',
			)
		);
	}

	/**
	 * @return array{access_token:string,source:string,test_mode:bool}
	 */
	public static function get() {
		$s = mpim_get_settings();

		if ( 'manual' === $s['credentials_source'] ) {
			return array(
				'access_token' => trim( (string) $s['access_token'] ),
				'source'       => 'manual',
				'test_mode'    => false,
			);
		}

		$names     = self::official_option_names();
		$test_mode = 'yes' === get_option( $names['test_mode'], 'no' );
		$suffix    = $test_mode ? 'test' : 'prod';

		return array(
			'access_token' => trim( (string) get_option( $names[ 'access_token_' . $suffix ], '' ) ),
			'source'       => 'official',
			'test_mode'    => $test_mode,
		);
	}
}
