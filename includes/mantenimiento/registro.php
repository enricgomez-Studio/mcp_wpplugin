<?php
/**
 * Sección Informe y mantenimiento: registro de actualizaciones.
 *
 * Guarda cada cambio de versión del núcleo de WordPress, los plugins y los temas, lo haga quien lo haga: las
 * actualizaciones automáticas (WordPress o el actualizador de un plugin de pago o GPL), wp-admin, un gestor remoto
 * como ManageWP, WP-CLI o una subida por FTP/SSH (estas últimas se detectan con la foto diaria de versiones).
 * Solo lee y apunta: no instala ni cambia nada. Los datos salen en GET /wp-json/eg/v1/report (informe.php).
 *
 * Tabla propia {prefijo}eg_pub_registro; se conservan 400 días. La primera vez solo guarda la foto de versiones
 * (no apunta como «instalado» todo lo que ya había).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const EG_PUB_MANT_DB_VERSION  = '1';
const EG_PUB_MANT_OPTION_DB   = 'eg_pub_mant_db';
const EG_PUB_MANT_OPTION_SNAP = 'eg_pub_mant_versions';
const EG_PUB_MANT_DAILY_HOOK  = 'eg_pub_mant_daily';
const EG_PUB_MANT_KEEP_DAYS   = 400;

function eg_pub_mant_table() {
	global $wpdb;
	return $wpdb->prefix . 'eg_pub_registro';
}

/** Crea o actualiza la tabla y programa la tarea diaria. Barato: solo hace algo si cambia la versión de la tabla. */
function eg_pub_mant_install() {
	if ( EG_PUB_MANT_DB_VERSION !== get_option( EG_PUB_MANT_OPTION_DB ) ) {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = eg_pub_mant_table();
		dbDelta( "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			fecha datetime NOT NULL,
			tipo varchar(20) NOT NULL,
			accion varchar(20) NOT NULL,
			slug varchar(191) NOT NULL,
			nombre varchar(255) NOT NULL DEFAULT '',
			version_antes varchar(50) NOT NULL DEFAULT '',
			version_despues varchar(50) NOT NULL DEFAULT '',
			origen varchar(40) NOT NULL DEFAULT '',
			paquete varchar(191) NOT NULL DEFAULT '',
			resultado varchar(20) NOT NULL DEFAULT 'ok',
			detalle text NULL,
			PRIMARY KEY  (id),
			KEY fecha (fecha)
		) " . $wpdb->get_charset_collate() . ';' );
		update_option( EG_PUB_MANT_OPTION_DB, EG_PUB_MANT_DB_VERSION, true );
		if ( false === get_option( EG_PUB_MANT_OPTION_SNAP ) ) {
			update_option( EG_PUB_MANT_OPTION_SNAP, eg_pub_mant_snapshot(), false );
		}
	}
	if ( ! wp_next_scheduled( EG_PUB_MANT_DAILY_HOOK ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', EG_PUB_MANT_DAILY_HOOK );
	}
}
add_action( 'init', 'eg_pub_mant_install' );

/** Versión del núcleo leída del fichero (tras actualizar WordPress, $wp_version de esta petición es la antigua). */
function eg_pub_mant_core_version() {
	$src = @file_get_contents( ABSPATH . WPINC . '/version.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( $src && preg_match( '/\$wp_version\s*=\s*\'([^\']+)\'/', $src, $m ) ) {
		return $m[1];
	}
	return (string) get_bloginfo( 'version' );
}

/** Foto de versiones: clave «tipo:slug» => array( version, nombre ). */
function eg_pub_mant_snapshot() {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	wp_cache_delete( 'plugins', 'plugins' );
	$snap = array( 'core:wordpress' => array( eg_pub_mant_core_version(), 'WordPress' ) );
	foreach ( get_plugins() as $file => $data ) {
		$snap[ 'plugin:' . $file ] = array( (string) $data['Version'], (string) $data['Name'] );
	}
	foreach ( wp_get_themes( array( 'errors' => null ) ) as $slug => $theme ) {
		$snap[ 'theme:' . $slug ] = array( (string) $theme->get( 'Version' ), (string) $theme->get( 'Name' ) );
	}
	return $snap;
}

/**
 * De dónde viene el cambio. Las actualizaciones en segundo plano (cron) son las automáticas de WordPress o del
 * actualizador de un plugin; una petición sin usuario que no es cron ni nuestra suele ser un gestor remoto (ManageWP).
 */
function eg_pub_mant_origin() {
	$caller = eg_pub_mant_caller();
	if ( $caller ) {
		return $caller;
	}
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		return 'wp-cli';
	}
	if ( ! empty( $GLOBALS['eg_pub_upgrade_running'] ) ) {
		return 'eg-studio'; // Actualización pedida con POST /upgrade (botón de la Oficina), aunque corra en el cron.
	}
	if ( wp_doing_cron() ) {
		return 'automatica';
	}
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST && ! empty( $_SERVER['HTTP_X_EG_KEY'] ) ) {
		return 'eg-studio';
	}
	if ( is_user_logged_in() && ( is_admin() || wp_doing_ajax() ) ) {
		return 'wp-admin';
	}
	return 'remoto';
}

/**
 * Quién ha lanzado la actualización, según el código que la llama: el actualizador del proveedor GPL
 * (Autoupdate de GNU Elements; GPL Auto Updater de gplplugins.club o el antiguo GPL Downloads Auto Updater, mientras
 * quede alguna web con ellos) o ManageWP (plugin Worker). Devuelve 'gpl', 'managewp' o ''. Sirve igual si la
 * actualización es automática (cron) o desde su pantalla. Con `$host` true devuelve el dominio del proveedor GPL
 * que la lanza ('' si no es ninguno).
 */
function eg_pub_mant_caller( $host = false ) {
	$map = array(
		'/plugins/autoupdate/'        => array( 'gpl', 'gnuelements.com' ),
		'/plugins/gplau-client/'      => array( 'gpl', 'gplplugins.club' ),
		'/plugins/gpl-update-client/' => array( 'gpl', 'gplplugins.club' ),
		'/plugins/worker/'            => array( 'managewp', '' ),
	);
	foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		$file = isset( $frame['file'] ) ? wp_normalize_path( $frame['file'] ) : '';
		foreach ( $map as $needle => $who ) {
			if ( '' !== $file && false !== strpos( $file, $needle ) ) {
				return $host ? $who[1] : $who[0];
			}
		}
	}
	return '';
}

/**
 * Dominios de los proveedores GPL. Un paquete descargado de uno de ellos es una actualización GPL aunque la lance
 * WordPress (automáticas en cron) o ManageWP: Autoupdate de GNU Elements mete sus paquetes en las actualizaciones
 * normales de WordPress.
 */
function eg_pub_mant_gpl_hosts() {
	$hosts = array( 'gnuelements.com', 'gplplugins.club' );
	if ( defined( 'AUTOUPDATE_SERVER_URL' ) ) {
		$h = (string) wp_parse_url( (string) AUTOUPDATE_SERVER_URL, PHP_URL_HOST );
		if ( '' !== $h ) {
			$hosts[] = $h;
		}
	}
	return array_unique( array_map( fn( $h ) => preg_replace( '/^www\./', '', strtolower( $h ) ), $hosts ) );
}

/** Apunta una fila en el registro. */
function eg_pub_mant_log( array $row ) {
	global $wpdb;
	eg_pub_mant_install();
	$row = wp_parse_args( $row, array(
		'fecha'           => current_time( 'mysql', true ),
		'tipo'            => '',
		'accion'          => 'actualizado',
		'slug'            => '',
		'nombre'          => '',
		'version_antes'   => '',
		'version_despues' => '',
		'origen'          => eg_pub_mant_origin(),
		'paquete'         => '',
		'resultado'       => 'ok',
		'detalle'         => '',
	) );
	if ( '' === $row['detalle'] && in_array( $row['origen'], array( 'wp-admin', 'gpl', 'managewp' ), true ) && is_user_logged_in() ) {
		$row['detalle'] = 'Usuario: ' . wp_get_current_user()->user_login;
	}
	foreach ( array( 'tipo' => 20, 'accion' => 20, 'slug' => 191, 'nombre' => 255, 'version_antes' => 50, 'version_despues' => 50, 'origen' => 40, 'paquete' => 191 ) as $k => $len ) {
		$row[ $k ] = substr( sanitize_text_field( (string) $row[ $k ] ), 0, $len );
	}
	$wpdb->insert( eg_pub_mant_table(), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * Compara la foto guardada con la actual, apunta las diferencias y guarda la nueva foto.
 * Devuelve cuántos cambios ha apuntado.
 */
function eg_pub_mant_sync( $origin = '' ) {
	$old = get_option( EG_PUB_MANT_OPTION_SNAP );
	$new = eg_pub_mant_snapshot();
	if ( ! is_array( $old ) ) {
		update_option( EG_PUB_MANT_OPTION_SNAP, $new, false );
		return 0;
	}
	$origin   = $origin ? $origin : eg_pub_mant_origin();
	$packages = isset( $GLOBALS['eg_pub_mant_packages'] ) ? (array) $GLOBALS['eg_pub_mant_packages'] : array();
	// Lo que la comprobación tras actualizar va a devolver a la versión anterior (al terminar la petición): ya está
	// apuntado como «revertido» y en la foto se queda la versión antigua.
	foreach ( array_keys( isset( $GLOBALS['eg_pub_mant_reverted'] ) ? (array) $GLOBALS['eg_pub_mant_reverted'] : array() ) as $key ) {
		if ( isset( $old[ $key ] ) ) {
			$new[ $key ] = $old[ $key ];
		}
	}
	$count = 0;
	foreach ( array_unique( array_merge( array_keys( $old ), array_keys( $new ) ) ) as $key ) {
		$before = $old[ $key ][0] ?? null;
		$after  = $new[ $key ][0] ?? null;
		if ( $before === $after ) {
			continue;
		}
		list( $type, $slug ) = explode( ':', $key, 2 );
		if ( null === $before ) {
			$action = 'instalado';
		} elseif ( null === $after ) {
			$action = 'eliminado';
		} elseif ( version_compare( (string) $after, (string) $before, '<' ) ) {
			$action = 'vuelta_atras';
		} else {
			$action = 'actualizado';
		}
		eg_pub_mant_log( array(
			'tipo'            => array( 'core' => 'nucleo', 'plugin' => 'plugin', 'theme' => 'tema' )[ $type ] ?? $type,
			'accion'          => $action,
			'slug'            => $slug,
			'nombre'          => $new[ $key ][1] ?? ( $old[ $key ][1] ?? $slug ),
			'version_antes'   => (string) $before,
			'version_despues' => (string) $after,
			'origen'          => in_array( (string) ( $packages[ $key ] ?? '' ), eg_pub_mant_gpl_hosts(), true ) ? 'gpl' : $origin,
			'paquete'         => $packages[ $key ] ?? '',
		) );
		$count++;
	}
	update_option( EG_PUB_MANT_OPTION_SNAP, $new, false );
	return $count;
}

/* De dónde se descarga cada paquete (solo el dominio: la URL puede llevar claves de licencia). */
add_filter( 'upgrader_pre_download', function ( $reply, $package, $upgrader = null, $hook_extra = array() ) {
	$host = is_string( $package ) ? preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $package, PHP_URL_HOST ) ) ) : '';
	if ( false === strpos( $host, '.' ) ) {
		// No es una URL (p. ej. un paquete local o un identificador del actualizador): se apunta quién lo trae.
		$host = eg_pub_mant_caller( true );
	}
	if ( $host ) {
		if ( ! empty( $hook_extra['plugin'] ) ) {
			$GLOBALS['eg_pub_mant_packages'][ 'plugin:' . $hook_extra['plugin'] ] = $host;
		} elseif ( ! empty( $hook_extra['theme'] ) ) {
			$GLOBALS['eg_pub_mant_packages'][ 'theme:' . $hook_extra['theme'] ] = $host;
		}
	}
	return $reply;
}, 10, 4 );

/* Después de cualquier instalación o actualización con el actualizador de WordPress. */
add_action( 'upgrader_process_complete', function ( $upgrader, $options ) {
	if ( isset( $options['type'] ) && 'translation' === $options['type'] ) {
		$langs = array();
		foreach ( (array) ( $options['translations'] ?? array() ) as $t ) {
			$langs[] = ( $t['slug'] ?? '' ) . ' (' . ( $t['language'] ?? '' ) . ')';
		}
		if ( $langs ) {
			eg_pub_mant_log( array(
				'tipo'    => 'traduccion',
				'slug'    => 'traducciones',
				'nombre'  => 'Traducciones',
				'detalle' => implode( ', ', array_slice( $langs, 0, 30 ) ),
			) );
		}
		return;
	}
	eg_pub_mant_sync();
}, 20, 2 );

// Tras la tanda de actualizaciones automáticas (incluye las vueltas atrás que hace WordPress si un plugin rompe la web).
add_action( 'automatic_updates_complete', function () {
	eg_pub_mant_sync( 'automatica' );
} );
add_action( 'deleted_plugin', function () {
	eg_pub_mant_sync();
} );
add_action( 'deleted_theme', function () {
	eg_pub_mant_sync();
} );

// Foto diaria: detecta lo que se cambia sin pasar por WordPress (FTP, SSH, despliegues) y borra filas antiguas.
add_action( EG_PUB_MANT_DAILY_HOOK, function () {
	eg_pub_mant_sync( 'externo' );
	global $wpdb;
	$table = eg_pub_mant_table();
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE fecha < %s", gmdate( 'Y-m-d H:i:s', time() - EG_PUB_MANT_KEEP_DAYS * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
} );

/** Filas del registro entre dos fechas UTC (Y-m-d H:i:s), de la más reciente a la más antigua. */
function eg_pub_mant_entries( $from, $to, $limit = 1000 ) {
	global $wpdb;
	eg_pub_mant_install();
	$table = eg_pub_mant_table();
	return (array) $wpdb->get_results( $wpdb->prepare( // phpcs:ignore WordPress.DB
		"SELECT fecha, tipo, accion, slug, nombre, version_antes, version_despues, origen, paquete, resultado, detalle FROM {$table} WHERE fecha >= %s AND fecha <= %s ORDER BY fecha DESC, id DESC LIMIT %d",
		$from,
		$to,
		max( 1, (int) $limit )
	), ARRAY_A );
}
