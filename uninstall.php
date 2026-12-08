<?php
/**
 * Al borrar el plugin se eliminan sus ajustes (incluido el Access Token guardado) y sus cachés.
 * No toca nada de WooCommerce ni de otros plugins.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'mpim_settings' );
delete_transient( 'liser_mpim_payment_methods' );
delete_transient( 'mpim_gateways' );
delete_transient( 'mpim_rl_all' );
wp_clear_scheduled_hook( 'mpim_warm_methods' );

global $wpdb;
// Cachés de cuotas y contadores por IP (transients y sus fechas de vencimiento).
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_mpim_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_mpim_' ) . '%',
		$wpdb->esc_like( '_site_transient_mpim_' ) . '%',
		$wpdb->esc_like( '_site_transient_timeout_mpim_' ) . '%'
	)
);
