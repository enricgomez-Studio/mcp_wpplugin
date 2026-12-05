<?php
/**
 * Escudo para WP Rocket vulnerable (CVE-2026-125812, RCE sin login vía admin-ajax.php action=rocket_beacon).
 *
 * Si WP Rocket está activo y su versión es anterior a 3.24.2, corta con 403 las peticiones a admin-ajax con
 * action=rocket_beacon y los sondeos ?wpr_probe= / ?permalink_name=. Se apaga solo en cuanto WP Rocket es >= 3.24.2
 * o no está activo. Corre al cargar el plugin (antes de WP Rocket) y solo mira la versión cuando la petición coincide,
 * así que no cuesta nada en las peticiones normales. Se puede desactivar con la constante EG_PUB_NO_ROCKET_SHIELD.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const EG_PUB_ROCKET_SAFE = '3.24.2';

/** Versión de WP Rocket activa, o null si no está activo. */
function eg_pub_rocket_version() {
	if ( defined( 'WP_ROCKET_VERSION' ) ) {
		return (string) WP_ROCKET_VERSION;
	}
	$file   = 'wp-rocket/wp-rocket.php';
	$active = in_array( $file, (array) get_option( 'active_plugins', array() ), true );
	if ( ! $active && is_multisite() ) {
		$active = array_key_exists( $file, (array) get_site_option( 'active_sitewide_plugins', array() ) );
	}
	if ( ! $active || ! is_readable( WP_PLUGIN_DIR . '/' . $file ) ) {
		return null;
	}
	if ( ! function_exists( 'get_file_data' ) ) {
		require_once ABSPATH . 'wp-includes/functions.php';
	}
	$data = get_file_data( WP_PLUGIN_DIR . '/' . $file, array( 'Version' => 'Version' ) );
	return '' !== (string) $data['Version'] ? (string) $data['Version'] : null;
}

/** true si hay WP Rocket activo con versión vulnerable. */
function eg_pub_rocket_vulnerable() {
	$v = eg_pub_rocket_version();
	return null !== $v && version_compare( $v, EG_PUB_ROCKET_SAFE, '<' );
}

/** ¿La petición actual es una de las que hay que cortar? */
function eg_pub_rocket_shield_match() {
	// phpcs:disable WordPress.Security.NonceVerification
	if ( isset( $_GET['wpr_probe'] ) || isset( $_GET['permalink_name'] ) || isset( $_POST['wpr_probe'] ) ) {
		return 'probe';
	}
	$script = isset( $_SERVER['SCRIPT_NAME'] ) ? (string) $_SERVER['SCRIPT_NAME'] : '';
	$uri    = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
	$ajax   = ( defined( 'DOING_AJAX' ) && DOING_AJAX ) || false !== strpos( $script, 'admin-ajax.php' ) || false !== strpos( $uri, 'admin-ajax.php' );
	$action = isset( $_REQUEST['action'] ) ? strtolower( trim( (string) wp_unslash( $_REQUEST['action'] ) ) ) : '';
	// phpcs:enable
	if ( $ajax && 'rocket_beacon' === $action ) {
		return 'rocket_beacon';
	}
	return false;
}

function eg_pub_rocket_shield() {
	if ( defined( 'EG_PUB_NO_ROCKET_SHIELD' ) && EG_PUB_NO_ROCKET_SHIELD ) {
		return;
	}
	$hit = eg_pub_rocket_shield_match();
	if ( ! $hit || ! eg_pub_rocket_vulnerable() ) {
		return;
	}
	$log = get_option( 'eg_pub_rocket_shield', array() );
	$log = is_array( $log ) ? $log : array();
	$log['blocked'] = (int) ( $log['blocked'] ?? 0 ) + 1;
	$log['last']    = array(
		'time' => gmdate( 'c' ),
		'type' => $hit,
		'ip'   => isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '',
	);
	update_option( 'eg_pub_rocket_shield', $log, false );
	if ( ! headers_sent() ) {
		status_header( 403 );
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
	}
	exit( 'Forbidden' );
}

/** Estado para /update. */
function eg_pub_rocket_shield_status() {
	$v   = eg_pub_rocket_version();
	$log = get_option( 'eg_pub_rocket_shield', array() );
	return array(
		'wp_rocket' => $v,
		'active'    => null !== $v && version_compare( $v, EG_PUB_ROCKET_SAFE, '<' ) && ! ( defined( 'EG_PUB_NO_ROCKET_SHIELD' ) && EG_PUB_NO_ROCKET_SHIELD ),
		'blocked'   => is_array( $log ) ? (int) ( $log['blocked'] ?? 0 ) : 0,
		'last'      => is_array( $log ) ? ( $log['last'] ?? null ) : null,
	);
}

// En cuanto se carga el plugin (antes que WP Rocket, que va después por orden alfabético) y otra vez al inicio de
// plugins_loaded por si el orden de carga fuera otro.
eg_pub_rocket_shield();
add_action( 'plugins_loaded', 'eg_pub_rocket_shield', -9999 );
