<?php
/**
 * Bloqueo del editor de ficheros de wp-admin (Apariencia → Editor de temas, Plugins → Editor de plugins) sin tocar
 * wp-config.php: hace lo mismo que DISALLOW_FILE_EDIT quitando a todos los usuarios los permisos edit_plugins,
 * edit_themes y edit_files. No impide instalar ni actualizar plugins.
 *   POST /wp-json/eg/v1/hardening {"bloquear_editor": true|false}   (sin parámetros, devuelve el estado)
 * Se activa web a web. /report lo cuenta: edicion_ficheros_wp_admin = false si está la constante o este bloqueo.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const EG_PUB_OPTION_EDITOR_LOCK = 'eg_pub_block_file_editor';

/** ¿Está bloqueado el editor de ficheros (constante de wp-config o ajuste de EG Studio)? */
function eg_pub_file_editor_blocked() {
	return ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ) || (bool) get_option( EG_PUB_OPTION_EDITOR_LOCK, false );
}

add_filter( 'map_meta_cap', function ( $caps, $cap ) {
	if ( in_array( $cap, array( 'edit_plugins', 'edit_themes', 'edit_files' ), true ) && get_option( EG_PUB_OPTION_EDITOR_LOCK, false ) ) {
		return array( 'do_not_allow' );
	}
	return $caps;
}, 10, 2 );

add_action( 'rest_api_init', function () {
	register_rest_route( 'eg/v1', '/hardening', array(
		'methods'             => 'POST',
		'callback'            => 'eg_pub_hardening_handle',
		'permission_callback' => 'eg_pub_permission',
	) );
} );

function eg_pub_hardening_handle( WP_REST_Request $r ) {
	$p      = (array) $r->get_json_params();
	$before = (bool) get_option( EG_PUB_OPTION_EDITOR_LOCK, false );
	if ( array_key_exists( 'bloquear_editor', $p ) ) {
		$on = filter_var( $p['bloquear_editor'], FILTER_VALIDATE_BOOLEAN );
		if ( empty( $p['dry_run'] ) ) {
			if ( $on ) {
				update_option( EG_PUB_OPTION_EDITOR_LOCK, 1, true );
			} else {
				delete_option( EG_PUB_OPTION_EDITOR_LOCK );
			}
		}
	}
	return rest_ensure_response( array(
		'ok'              => true,
		'dry_run'         => ! empty( $p['dry_run'] ),
		'bloquear_editor' => array(
			'antes'      => $before,
			'ahora'      => (bool) get_option( EG_PUB_OPTION_EDITOR_LOCK, false ),
			'constante'  => defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT,
		),
		'edicion_ficheros_wp_admin' => ! eg_pub_file_editor_blocked(),
	) );
}
