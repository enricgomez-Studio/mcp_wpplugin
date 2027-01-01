<?php
/**
 * Actualizar el plugin al momento desde Make, sin esperar a la actualización automática de WordPress
 * (que mira GitHub cada 6 horas y se aplica en el cron, unas dos veces al día):
 *   POST /wp-json/eg/v1/update
 * Está siempre activo, sea cual sea la tipología de la web. Lee la última release de GitHub sin caché y, si es
 * más nueva que la instalada, la instala con el actualizador de WordPress y deja el plugin activo.
 * dry_run: true solo dice la versión instalada y la última, sin instalar nada. La respuesta incluye «folder» (carpeta activa, copias
 * del plugin en wp-content/plugins y estado del paso a eg-studio/); migrate: true/false activa o pausa ese paso en esta web. Respeta «Mantener esta web en la versión».
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'eg/v1', '/update', array(
		'methods'             => 'POST',
		'callback'            => 'eg_pub_update_handle',
		'permission_callback' => 'eg_pub_permission',
	) );
} );

function eg_pub_update_handle( WP_REST_Request $r ) {
	$release = eg_pub_gh_release( true );
	if ( ! $release ) {
		return eg_pub_error( 'eg_github', 'No se ha podido leer la última release de GitHub.', 502 );
	}
	$out = array(
		'ok'        => true,
		'site'      => home_url( '/' ),
		'installed' => EG_PUB_VERSION,
		'latest'    => $release['version'],
		'held'      => eg_pub_update_held(),
		'updated'   => false,
	);
	// Carpeta del plugin (paso a eg-studio/, includes/nucleo/migracion.php): estado y, con migrate true/false, activarlo en esta web.
	if ( null !== $r['migrate'] && function_exists( 'eg_pub_migration_enabled' ) ) {
		update_option( 'eg_pub_migrate_enabled', rest_sanitize_boolean( $r['migrate'] ) ? 1 : 0, false );
		delete_transient( 'eg_pub_migrate_wait' );
	}
	$out['folder'] = array(
		'active'    => EG_PUB_BASENAME,
		'copies'    => array_values( array_map( 'basename', array_filter( (array) glob( WP_PLUGIN_DIR . '/*', GLOB_ONLYDIR ), function ( $d ) {
			return is_file( $d . '/eg-studio.php' ) || is_file( $d . '/eg-publicacion.php' );
		} ) ) ),
		'migrate'   => function_exists( 'eg_pub_migration_enabled' ) ? (bool) eg_pub_migration_enabled() : false,
		'last_move' => get_option( 'eg_pub_folder_migration' ) ? get_option( 'eg_pub_folder_migration' ) : null,
		'loader_cleanup' => get_option( 'eg_pub_loader_cleanup' ) ? get_option( 'eg_pub_loader_cleanup' ) : null,
	);
	if ( function_exists( 'eg_pub_rocket_shield_status' ) ) {
		$out['rocket_shield'] = eg_pub_rocket_shield_status();
	}
	if ( ! version_compare( $release['version'], EG_PUB_VERSION, '>' ) ) {
		$out['message'] = 'Ya está en la última versión.';
		return new WP_REST_Response( $out );
	}
	if ( $out['held'] ) {
		$out['message'] = 'Esta web está marcada para mantenerse en la versión ' . EG_PUB_VERSION . ': no se actualiza.';
		return new WP_REST_Response( $out );
	}
	if ( ! empty( $r['dry_run'] ) ) {
		$out['message'] = 'Se instalaría la versión ' . $release['version'] . '.';
		return new WP_REST_Response( $out );
	}
	if ( ! current_user_can( 'update_plugins' ) ) {
		return eg_pub_error( 'eg_cap', 'El usuario del plugin no puede actualizar plugins (¿DISALLOW_FILE_MODS en wp-config?).', 403 );
	}

	$result = eg_pub_self_install();
	if ( is_wp_error( $result ) ) {
		return eg_pub_error( 'eg_update', $result->get_error_message(), 500 );
	}

	// En esta petición sigue cargado el código anterior: la versión instalada se lee del fichero nuevo.
	$data            = get_plugin_data( WP_PLUGIN_DIR . '/' . EG_PUB_BASENAME, false, false );
	$out['updated']  = true;
	$out['version']  = $data['Version'];
	$out['active']   = is_plugin_active( EG_PUB_BASENAME );
	$out['message']  = 'Actualizado de la ' . EG_PUB_VERSION . ' a la ' . $data['Version'] . '.';
	return new WP_REST_Response( $out );
}

/**
 * Instala la última release (ya leída en la caché por eg_pub_gh_release) con el actualizador de WordPress y deja
 * los plugins activos como estaban. Devuelve true o WP_Error.
 */
function eg_pub_self_install() {
	require_once ABSPATH . 'wp-admin/includes/admin.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

	// Guardar el transient de actualizaciones: el filtro de updater.php le añade la release recién leída.
	$transient = get_site_transient( 'update_plugins' );
	set_site_transient( 'update_plugins', is_object( $transient ) ? $transient : new stdClass() );

	// Fuera del cron, WordPress desactiva el plugin antes de actualizarlo (sin sus hooks) y no lo reactiva:
	// se guardan los plugins activos para dejarlos igual después.
	$active  = get_option( 'active_plugins', array() );
	$network = is_multisite() ? get_site_option( 'active_sitewide_plugins', array() ) : null;

	$skin     = new WP_Ajax_Upgrader_Skin();
	$upgrader = new Plugin_Upgrader( $skin );
	$result   = $upgrader->upgrade( EG_PUB_BASENAME );

	if ( ! is_plugin_active( EG_PUB_BASENAME ) ) {
		update_option( 'active_plugins', $active );
		if ( null !== $network ) {
			update_site_option( 'active_sitewide_plugins', $network );
		}
	}

	if ( ! $result || is_wp_error( $result ) ) {
		$errors = is_wp_error( $result ) ? $result->get_error_messages() : $skin->get_error_messages();
		return new WP_Error( 'eg_update', 'No se ha podido actualizar: ' . ( $errors ? implode( ' ', $errors ) : 'error desconocido.' ) );
	}
	return true;

}

/*
 * Autoactualización propia, cada 6 horas por el cron de la web. No depende del ciclo de actualizaciones automáticas
 * de WordPress (wp_version_check), que otros plugins (actualizadores GPL, ManageWP) pueden retrasar o desactivar.
 * Usa la release en caché (GitHub se consulta como mucho cada 6 h, o cada hora si falla) y respeta
 * «Mantener esta web en la versión» y DISALLOW_FILE_MODS.
 */
add_filter( 'cron_schedules', function ( $s ) {
	$s['eg_pub_6h'] = array( 'interval' => 6 * HOUR_IN_SECONDS, 'display' => 'Cada 6 horas (EG Studio)' );
	return $s;
}, PHP_INT_MAX ); // Al final: algún plugin devuelve la lista de intervalos nueva y borra los de otros.

/** Próximo paso por el minuto fijo de esta web. */
function eg_pub_self_update_next( $slot ) {
	$period = 6 * HOUR_IN_SECONDS;
	$next   = (int) ( floor( time() / $period ) * $period ) + (int) $slot;
	while ( $next <= time() + 5 * MINUTE_IN_SECONDS ) {
		$next += $period;
	}
	return $next;
}

add_action( 'init', function () {
	// Cada web en su propio minuto dentro de las 6 h, para que no se actualicen todas a la vez. Se calcula una sola vez
	// con la opción home sin filtrar (WPML cambia home_url() según el idioma) y entonces se recoloca el cron que
	// programó la 2.159.0/2.160.0.
	$slot = get_option( 'eg_pub_self_update_slot' );
	if ( false === $slot ) {
		$slot = abs( crc32( (string) get_option( 'home' ) ) ) % ( 6 * HOUR_IN_SECONDS );
		update_option( 'eg_pub_self_update_slot', $slot, false );
		wp_clear_scheduled_hook( 'eg_pub_self_update' );
	}
	$slot = (int) $slot;
	if ( ! wp_next_scheduled( 'eg_pub_self_update' ) ) {
		$next = eg_pub_self_update_next( $slot );
		$ok   = wp_schedule_event( $next, 'eg_pub_6h', 'eg_pub_self_update' );
		// Si el intervalo propio no está disponible, evento suelto que se vuelve a programar tras cada paso.
		if ( ! $ok || is_wp_error( $ok ) ) {
			wp_schedule_single_event( $next, 'eg_pub_self_update' );
		}
	}
} );

add_action( 'eg_pub_self_update', function () {
	// Con evento suelto (sin intervalo propio), dejar programado el siguiente paso.
	add_action( 'shutdown', function () {
		if ( ! wp_next_scheduled( 'eg_pub_self_update' ) ) {
			wp_schedule_single_event( eg_pub_self_update_next( (int) get_option( 'eg_pub_self_update_slot', 0 ) ), 'eg_pub_self_update' );
		}
	} );
	if ( eg_pub_update_held() || ! wp_is_file_mod_allowed( 'automatic_updater' ) || get_transient( 'eg_pub_self_update_lock' ) ) {
		return;
	}
	$release = eg_pub_gh_release();
	if ( ! $release || ! version_compare( $release['version'], EG_PUB_VERSION, '>' ) ) {
		return;
	}
	set_transient( 'eg_pub_self_update_lock', 1, 15 * MINUTE_IN_SECONDS );
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 300 );
	}
	$result = eg_pub_self_install();
	update_option( 'eg_pub_self_update_last', array(
		'time'    => time(),
		'from'    => EG_PUB_VERSION,
		'to'      => $release['version'],
		'result'  => is_wp_error( $result ) ? $result->get_error_message() : 'ok',
	), false );
	delete_transient( 'eg_pub_self_update_lock' );
} );
