<?php
/**
 * Sección Informe y mantenimiento: comprobación de la web tras actualizar un plugin o un tema.
 *
 * Desde WordPress 6.3, al actualizar un plugin o tema WordPress aparta la versión anterior en
 * wp-content/upgrade-temp-backup/ y la borra al acabar. Aquí, justo después de instalar la versión nueva (y antes de
 * que WordPress borre esa copia), se pide la portada de la web: si devuelve un error fatal y antes de actualizar
 * funcionaba, la actualización se da por fallida y WordPress pone de nuevo la versión anterior con su propia copia
 * (al terminar la petición). No se guarda ninguna copia propia: no quedan carpetas que borrar después.
 *
 * Vale para cualquier forma de actualizar con WordPress: automáticas (también el actualizador de un plugin de pago o
 * GPL), wp-admin o un gestor remoto. EG Studio no se comprueba a sí mismo (se actualiza con nucleo/updater.php).
 * Se apaga en Ajustes → EG Studio o con define( 'EG_PUB_NO_UPDATE_CHECK', true ).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const EG_PUB_MANT_OPTION_CHECK = 'eg_pub_mant_check';

function eg_pub_mant_check_enabled() {
	if ( defined( 'EG_PUB_NO_UPDATE_CHECK' ) && EG_PUB_NO_UPDATE_CHECK ) {
		return false;
	}
	return '0' !== (string) get_option( EG_PUB_MANT_OPTION_CHECK, '1' );
}

/** Clave «plugin:archivo» o «theme:slug» de lo que se actualiza, o '' si no aplica. */
function eg_pub_mant_check_key( $hook_extra ) {
	if ( empty( $hook_extra['temp_backup'] ) ) {
		return ''; // Instalación nueva o WordPress anterior a la 6.3: no hay copia a la que volver.
	}
	if ( ! empty( $hook_extra['plugin'] ) ) {
		return defined( 'EG_PUB_BASENAME' ) && EG_PUB_BASENAME === $hook_extra['plugin'] ? '' : 'plugin:' . $hook_extra['plugin'];
	}
	if ( ! empty( $hook_extra['theme'] ) ) {
		return 'theme:' . $hook_extra['theme'];
	}
	return '';
}

/**
 * Pide la portada desde el propio servidor. Si WordPress está en modo mantenimiento (actualización en curso), usa
 * el mismo acceso que WordPress usa en sus comprobaciones (wp_scrape_key) para cargar la web igualmente.
 * Devuelve 'ok', 'fatal' o 'desconocido' (sin respuesta: no se toca nada) y el detalle.
 */
function eg_pub_mant_loopback() {
	// Un 503 de mantenimiento puede ser el servidor sirviendo aún el .maintenance anterior (caché de PHP): se reintenta.
	for ( $try = 0; $try < 3; $try++ ) {
		$res = eg_pub_mant_loopback_once();
		if ( 'desconocido' !== $res[0] || false === strpos( $res[1], '503' ) ) {
			return $res;
		}
		sleep( 2 );
	}
	return $res;
}

function eg_pub_mant_loopback_once() {
	$args = array(
		'timeout'   => 30,
		'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
		'headers'   => array( 'Cache-Control' => 'no-cache' ),
	);
	if ( isset( $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'] ) ) {
		$args['headers']['Authorization'] = 'Basic ' . base64_encode( wp_unslash( $_SERVER['PHP_AUTH_USER'] ) . ':' . wp_unslash( $_SERVER['PHP_AUTH_PW'] ) );
	}
	$params     = array( 'eg_pub_check' => time() ); // Sin caché de página (WP Rocket no sirve caché con parámetros).
	$scrape_key = '';
	$maintenance_file = ABSPATH . '.maintenance';
	if ( file_exists( $maintenance_file ) ) {
		$upgrading = null;
		include $maintenance_file;
		if ( is_int( $upgrading ) ) {
			$scrape_key = md5( $upgrading );
			set_transient( 'scrape_key_' . $scrape_key, (string) $upgrading, 60 );
			$params['wp_scrape_key']   = $scrape_key;
			$params['wp_scrape_nonce'] = (string) $upgrading;
		}
	}
	$res = wp_remote_get( add_query_arg( $params, home_url( '/' ) ), $args );
	if ( is_wp_error( $res ) ) {
		return array( 'desconocido', 'Sin respuesta: ' . $res->get_error_message() );
	}
	$body = (string) wp_remote_retrieve_body( $res );
	$code = (int) wp_remote_retrieve_response_code( $res );
	if ( $scrape_key ) {
		$start = "###### wp_scraping_result_start:$scrape_key ######";
		$pos   = strpos( $body, $start );
		if ( false !== $pos ) {
			$out = substr( $body, $pos + strlen( $start ) );
			$out = trim( substr( $out, 0, (int) strpos( $out, "###### wp_scraping_result_end:$scrape_key ######" ) ) );
			$err = json_decode( $out, true );
			if ( true === $err ) {
				return array( 'ok', 'HTTP ' . $code );
			}
			if ( is_array( $err ) && isset( $err['type'] ) ) {
				$msg = (string) ( $err['message'] ?? '' );
				$msg = trim( substr( $msg, 0, false !== strpos( $msg, 'Stack trace' ) ? strpos( $msg, 'Stack trace' ) : 300 ) );
				return array( 'fatal', $msg . ' (' . basename( (string) ( $err['file'] ?? '' ) ) . ':' . ( $err['line'] ?? '' ) . ')' );
			}
		}
	}
	if ( $code >= 500 && 503 !== $code ) {
		return array( 'fatal', 'HTTP ' . $code );
	}
	if ( 503 === $code ) {
		return array( 'desconocido', 'HTTP 503 (mantenimiento)' );
	}
	return array( 'ok', 'HTTP ' . $code );
}

// Antes de instalar: ¿la web funcionaba? Si ya fallaba, no se culpa a la actualización.
add_filter( 'upgrader_pre_install', function ( $response, $hook_extra = array() ) {
	if ( is_wp_error( $response ) || ! eg_pub_mant_check_enabled() || ! eg_pub_mant_check_key( $hook_extra ) ) {
		return $response;
	}
	if ( ! isset( $GLOBALS['eg_pub_mant_baseline'] ) ) {
		$GLOBALS['eg_pub_mant_baseline'] = eg_pub_mant_loopback()[0];
	}
	return $response;
}, 5, 2 );

// Después de instalar la versión nueva, con la copia de la anterior aún disponible.
add_filter( 'upgrader_install_package_result', function ( $result, $hook_extra = array() ) {
	$key = eg_pub_mant_check_key( $hook_extra );
	if ( is_wp_error( $result ) || ! $key || ! eg_pub_mant_check_enabled() || 'ok' !== ( $GLOBALS['eg_pub_mant_baseline'] ?? '' ) ) {
		return $result;
	}
	if ( 0 === strpos( $key, 'plugin:' ) && ! wp_doing_cron() && function_exists( 'is_plugin_active' ) && ! is_plugin_active( substr( $key, 7 ) ) && empty( $GLOBALS['eg_pub_mant_bulk'] ) ) {
		// Actualización suelta desde wp-admin: WordPress desactiva el plugin mientras actualiza y lo reactiva después
		// (si da error al activarlo, lo deja desactivado). La portada no probaría la versión nueva.
		return $result;
	}
	if ( function_exists( 'wp_opcache_invalidate_directory' ) ) {
		$dir = 0 === strpos( $key, 'plugin:' ) ? WP_PLUGIN_DIR . '/' . dirname( substr( $key, 7 ) ) : get_theme_root() . '/' . substr( $key, 6 );
		if ( is_dir( $dir ) ) {
			wp_opcache_invalidate_directory( $dir );
		}
	}
	sleep( 3 ); // Como WordPress en sus comprobaciones: que el servidor vea ya los ficheros nuevos.
	list( $state, $detail ) = eg_pub_mant_loopback();
	if ( 'fatal' !== $state ) {
		return $result;
	}
	// Versión que se intentó instalar, para el registro.
	$new_version = '';
	if ( 0 === strpos( $key, 'plugin:' ) ) {
		$file = WP_PLUGIN_DIR . '/' . substr( $key, 7 );
		if ( is_file( $file ) ) {
			$new_version = (string) ( get_file_data( $file, array( 'Version' => 'Version' ) )['Version'] ?? '' );
		}
	} else {
		$css = get_theme_root() . '/' . substr( $key, 6 ) . '/style.css';
		if ( is_file( $css ) ) {
			$new_version = (string) ( get_file_data( $css, array( 'Version' => 'Version' ) )['Version'] ?? '' );
		}
	}
	$snap = get_option( EG_PUB_MANT_OPTION_SNAP );
	$GLOBALS['eg_pub_mant_reverted'][ $key ] = true;
	eg_pub_mant_log( array(
		'tipo'            => 0 === strpos( $key, 'plugin:' ) ? 'plugin' : 'tema',
		'accion'          => 'actualizado',
		'slug'            => substr( $key, strpos( $key, ':' ) + 1 ),
		'nombre'          => is_array( $snap ) && isset( $snap[ $key ][1] ) ? $snap[ $key ][1] : $key,
		'version_antes'   => is_array( $snap ) && isset( $snap[ $key ][0] ) ? $snap[ $key ][0] : '',
		'version_despues' => $new_version,
		'paquete'         => $GLOBALS['eg_pub_mant_packages'][ $key ] ?? '',
		'resultado'       => 'revertido',
		'detalle'         => 'La web dio un error tras actualizar; se ha vuelto a la versión anterior. ' . $detail,
	) );
	return new WP_Error( 'eg_pub_update_broke_site', 'La web dio un error tras actualizar; se ha vuelto a la versión anterior. ' . $detail );
}, 50, 2 );

// En las actualizaciones en bloque (wp-admin o gestores remotos) los plugins siguen activos mientras se actualizan.
add_filter( 'upgrader_package_options', function ( $options ) {
	if ( ! empty( $options['is_multi'] ) ) {
		$GLOBALS['eg_pub_mant_bulk'] = true;
	}
	return $options;
} );
