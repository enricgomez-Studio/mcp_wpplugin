<?php
/**
 * Sección Informe y mantenimiento: limpieza semanal de restos de actualizaciones.
 *
 * Borra solo lo que WordPress deja a medias cuando una actualización se corta, con más de un día de antigüedad:
 *   wp-content/upgrade/              (descargas y descompresiones temporales)
 *   wp-content/upgrade-temp-backup/  (copias temporales de la versión anterior de plugins y temas)
 * Nunca toca un plugin o tema instalado. Las carpetas sospechosas de copias manuales dentro de plugins/ y themes/
 * (p. ej. «wp-rocket-old», «tema.bak») no se borran: se listan en el informe para revisarlas a mano.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const EG_PUB_MANT_WEEKLY_HOOK   = 'eg_pub_mant_weekly';
const EG_PUB_MANT_OPTION_CLEAN  = 'eg_pub_mant_cleanup';
const EG_PUB_MANT_CLEAN_MIN_AGE = DAY_IN_SECONDS;

add_action( 'init', function () {
	if ( ! wp_next_scheduled( EG_PUB_MANT_WEEKLY_HOOK ) ) {
		wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'weekly', EG_PUB_MANT_WEEKLY_HOOK );
	}
} );
add_action( EG_PUB_MANT_WEEKLY_HOOK, 'eg_pub_mant_cleanup' );

/** Carpetas que se pueden vaciar (rutas reales, sin barra final). */
function eg_pub_mant_cleanup_roots() {
	$roots = array();
	foreach ( array( 'upgrade', 'upgrade-temp-backup' ) as $dir ) {
		$real = realpath( WP_CONTENT_DIR . '/' . $dir );
		if ( $real && is_dir( $real ) ) {
			$roots[] = untrailingslashit( wp_normalize_path( $real ) );
		}
	}
	return $roots;
}

/** Tamaño en bytes de un fichero o carpeta (sin seguir enlaces). */
function eg_pub_mant_size( $path ) {
	if ( is_link( $path ) || is_file( $path ) ) {
		return (int) @lstat( $path )['size'];
	}
	$size = 0;
	foreach ( (array) @scandir( $path ) as $item ) {
		if ( '.' !== $item && '..' !== $item && '' !== (string) $item ) {
			$size += eg_pub_mant_size( $path . '/' . $item );
		}
	}
	return $size;
}

/** Borra un fichero o carpeta que esté dentro de $root. Los enlaces se quitan sin seguirlos. */
function eg_pub_mant_delete( $path, $root ) {
	$norm = wp_normalize_path( $path );
	if ( 0 !== strpos( $norm, $root . '/' ) ) {
		return false;
	}
	if ( is_link( $path ) || is_file( $path ) ) {
		return @unlink( $path );
	}
	foreach ( (array) @scandir( $path ) as $item ) {
		if ( '.' !== $item && '..' !== $item && '' !== (string) $item ) {
			eg_pub_mant_delete( $path . '/' . $item, $root );
		}
	}
	return @rmdir( $path );
}

/**
 * Hace la limpieza y guarda el resultado. Las copias de upgrade-temp-backup están en <raíz>/plugins/<slug> y
 * <raíz>/themes/<slug>; se borran esas, no las carpetas plugins/ y themes/ de dentro.
 */
function eg_pub_mant_cleanup() {
	$deleted = array();
	$bytes   = 0;
	$limit   = time() - EG_PUB_MANT_CLEAN_MIN_AGE;
	foreach ( eg_pub_mant_cleanup_roots() as $root ) {
		$parents = array( $root );
		if ( '/upgrade-temp-backup' === substr( $root, -20 ) ) {
			$parents = array( $root . '/plugins', $root . '/themes' );
		}
		foreach ( $parents as $parent ) {
			if ( ! is_dir( $parent ) ) {
				continue;
			}
			foreach ( (array) @scandir( $parent ) as $item ) {
				if ( '.' === $item || '..' === $item || '' === (string) $item || 'index.php' === $item ) {
					continue;
				}
				$path = $parent . '/' . $item;
				if ( ( $parent === $root . '/plugins' || $parent === $root . '/themes' || $parent === $root ) && ( is_dir( $path ) || is_file( $path ) || is_link( $path ) ) ) {
					$mtime = (int) @filemtime( $path );
					if ( $mtime && $mtime > $limit ) {
						continue; // Puede ser una actualización en curso.
					}
					$size = eg_pub_mant_size( $path );
					if ( eg_pub_mant_delete( $path, $root ) || ! file_exists( $path ) ) {
						$deleted[] = str_replace( wp_normalize_path( WP_CONTENT_DIR ) . '/', '', wp_normalize_path( $path ) );
						$bytes    += $size;
					}
				}
			}
		}
	}
	$result = array(
		'fecha'    => gmdate( 'c' ),
		'borrados' => count( $deleted ),
		'bytes'    => $bytes,
		'rutas'    => array_slice( $deleted, 0, 50 ),
	);
	update_option( EG_PUB_MANT_OPTION_CLEAN, $result, false );
	return $result;
}

/**
 * Carpetas de plugins/ y themes/ que parecen copias manuales de una versión anterior. Solo se listan.
 * Devuelve array de array( ruta, bytes ).
 */
function eg_pub_mant_leftovers() {
	$out     = array();
	$pattern = '/([._-](old|bak|backup|copia|copy|orig|previous|antiguo)([._-]?\d*)?$)|(^(old|bak|backup|copia)[._-])/i';
	$dirs    = array( WP_PLUGIN_DIR, get_theme_root() );
	foreach ( $dirs as $dir ) {
		foreach ( (array) @scandir( $dir ) as $item ) {
			if ( '.' === $item || '..' === $item || '' === (string) $item ) {
				continue;
			}
			$name = preg_replace( '/\.zip$/i', '', (string) $item );
			if ( preg_match( $pattern, $name ) || preg_match( '/\.zip$/i', (string) $item ) ) {
				$out[] = array(
					'ruta'  => str_replace( wp_normalize_path( WP_CONTENT_DIR ) . '/', '', wp_normalize_path( $dir . '/' . $item ) ),
					'bytes' => eg_pub_mant_size( $dir . '/' . $item ),
				);
			}
		}
	}
	// Copias que guarda el actualizador GPL antes de cada actualización: no se borran, pero se informa de su tamaño.
	$uploads = wp_get_upload_dir();
	$gpl     = ( $uploads['basedir'] ?? '' ) . '/gplau-backups';
	if ( is_dir( $gpl ) ) {
		$out[] = array(
			'ruta'  => str_replace( wp_normalize_path( WP_CONTENT_DIR ) . '/', '', wp_normalize_path( $gpl ) ),
			'bytes' => eg_pub_mant_size( $gpl ),
			'nota'  => 'copias del actualizador GPL',
		);
	}
	// Copias de Autoupdate (GNU Elements) en wp-content/autoupdate-backups: las borra él a los 7 días.
	$au = defined( 'AUTOUPDATE_BACKUP_DIR' ) ? (string) AUTOUPDATE_BACKUP_DIR : WP_CONTENT_DIR . '/autoupdate-backups';
	if ( is_dir( $au ) ) {
		$out[] = array(
			'ruta'  => str_replace( wp_normalize_path( WP_CONTENT_DIR ) . '/', '', wp_normalize_path( $au ) ),
			'bytes' => eg_pub_mant_size( $au ),
			'nota'  => 'copias del actualizador GPL',
		);
	}
	return $out;
}
