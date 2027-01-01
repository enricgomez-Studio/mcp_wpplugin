<?php
/**
 * Copia de la base de datos antes de actualizar (POST /upgrade con "copia_bd": true).
 *
 * Vuelca en PHP (sin exec ni mysqldump) las tablas de la web, las del prefijo de WordPress, a un .sql.gz.
 * Carpeta: fuera del docroot si se puede (<carpeta padre de WordPress>/eg-studio-copias); si no, dentro de
 * wp-content, en una carpeta con nombre aleatorio, con .htaccess, index.php y web.config para que no se sirva.
 * Borra las copias de más de 3 días (cambiable con el filtro eg_pub_db_backup_days).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Carpeta de las copias: [ruta, fuera_web] o WP_Error. */
function eg_pub_db_backup_dir() {
	$outside = dirname( untrailingslashit( ABSPATH ) ) . '/eg-studio-copias';
	if ( ( is_dir( $outside ) || @wp_mkdir_p( $outside ) ) && wp_is_writable( $outside ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return array( $outside, true );
	}
	$name = get_option( 'eg_pub_db_backup_dirname' );
	if ( ! $name ) {
		$name = 'eg-studio-copias-' . strtolower( wp_generate_password( 20, false, false ) );
		update_option( 'eg_pub_db_backup_dirname', $name, false );
	}
	$inside = WP_CONTENT_DIR . '/' . $name;
	if ( ! is_dir( $inside ) && ! wp_mkdir_p( $inside ) ) {
		return new WP_Error( 'eg_copia_dir', 'No se puede crear la carpeta de copias.' );
	}
	$guards = array(
		'.htaccess'  => "Require all denied\nDeny from all\n",
		'index.php'  => "<?php\n// Silence is golden.\n",
		'web.config' => '<?xml version="1.0"?><configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>',
	);
	foreach ( $guards as $file => $content ) {
		if ( ! file_exists( $inside . '/' . $file ) ) {
			file_put_contents( $inside . '/' . $file, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}
	return wp_is_writable( $inside ) ? array( $inside, false ) : new WP_Error( 'eg_copia_dir', 'La carpeta de copias no se puede escribir.' );
}

/** Borra las copias antiguas de la carpeta. */
function eg_pub_db_backup_prune( $dir ) {
	$days = max( 1, (int) apply_filters( 'eg_pub_db_backup_days', 3 ) );
	foreach ( (array) glob( $dir . '/bd-*.sql.gz' ) as $f ) {
		if ( is_file( $f ) && filemtime( $f ) < time() - $days * DAY_IN_SECONDS ) {
			@unlink( $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
	}
}

/**
 * Hace la copia. Devuelve array( archivo, bytes, tablas, segundos, fuera_web ) o WP_Error. La ruta no se devuelve:
 * dentro de wp-content solo la protege el nombre aleatorio de la carpeta.
 */
function eg_pub_db_backup() {
	global $wpdb;
	if ( ! function_exists( 'gzopen' ) ) {
		return new WP_Error( 'eg_copia_gz', 'PHP no tiene zlib: no se puede comprimir la copia.' );
	}
	$d = eg_pub_db_backup_dir();
	if ( is_wp_error( $d ) ) {
		return $d;
	}
	list( $dir, $outside ) = $d;
	eg_pub_db_backup_prune( $dir );

	$start  = microtime( true );
	$tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->base_prefix ) . '%' ) );
	if ( ! $tables ) {
		return new WP_Error( 'eg_copia_tablas', 'No se han encontrado tablas de WordPress.' );
	}
	$file = $dir . '/bd-' . gmdate( 'Ymd-His' ) . '-' . strtolower( wp_generate_password( 6, false, false ) ) . '.sql.gz';
	$gz   = gzopen( $file, 'wb6' );
	if ( ! $gz ) {
		return new WP_Error( 'eg_copia_abrir', 'No se puede crear el fichero de la copia.' );
	}
	$ok   = true;
	$fail = '';
	$w    = function ( $s ) use ( $gz, &$ok ) {
		if ( $ok && false === gzwrite( $gz, $s ) ) {
			$ok = false;
		}
	};
	$w( "-- EG Studio: copia de la base de datos\n-- " . home_url( '/' ) . ' · ' . gmdate( 'c' ) . "\nSET NAMES " . ( $wpdb->charset ? $wpdb->charset : 'utf8mb4' ) . ";\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n" );

	foreach ( $tables as $table ) {
		$create = $wpdb->get_row( 'SHOW CREATE TABLE `' . esc_sql( $table ) . '`', ARRAY_N ); // phpcs:ignore WordPress.DB
		if ( ! $create || empty( $create[1] ) ) {
			$fail = 'No se ha podido leer la estructura de ' . $table . '.';
			break;
		}
		$w( 'DROP TABLE IF EXISTS `' . $table . "`;\n" . $create[1] . ";\n" );
		if ( ! empty( $create[0] ) && isset( $create[1] ) && false !== stripos( $create[1], 'CREATE ALGORITHM' ) ) {
			continue; // Vista: sin datos.
		}
		// Orden estable por clave primaria (o por todas las columnas si no tiene), para no saltar ni repetir filas.
		$pk = $wpdb->get_col( 'SHOW KEYS FROM `' . esc_sql( $table ) . "` WHERE Key_name = 'PRIMARY'", 4 ); // phpcs:ignore WordPress.DB
		$order = $pk ? ' ORDER BY `' . implode( '`, `', array_map( 'esc_sql', $pk ) ) . '`' : '';
		$offset = 0;
		do {
			$rows = $wpdb->get_results( 'SELECT * FROM `' . esc_sql( $table ) . '`' . $order . ' LIMIT ' . $offset . ', 500', ARRAY_N ); // phpcs:ignore WordPress.DB
			if ( null === $rows || $wpdb->last_error ) {
				$fail = 'Error leyendo ' . $table . ': ' . $wpdb->last_error;
				break 2;
			}
			if ( $rows ) {
				$values = array();
				foreach ( $rows as $row ) {
					$values[] = '(' . implode( ',', array_map( function ( $v ) use ( $wpdb ) {
						// _real_escape cambia «%» por un marcador que solo deshace $wpdb->query(): aquí se quita a mano.
						return null === $v ? 'NULL' : "'" . $wpdb->remove_placeholder_escape( $wpdb->_real_escape( $v ) ) . "'";
					}, $row ) ) . ')';
				}
				$w( 'INSERT INTO `' . $table . '` VALUES ' . implode( ",\n", $values ) . ";\n" );
			}
			$offset += 500;
		} while ( count( $rows ) === 500 && $ok );
		$w( "\n" );
		if ( ! $ok ) {
			break;
		}
	}
	$w( "SET FOREIGN_KEY_CHECKS=1;\n" );
	$closed = gzclose( $gz );
	@chmod( $file, 0600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	clearstatcache();
	$bytes = is_file( $file ) ? (int) filesize( $file ) : 0;
	if ( $fail || ! $ok || ! $closed || $bytes < 100 ) {
		@unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return new WP_Error( 'eg_copia', $fail ? $fail : 'No se ha podido escribir la copia (¿disco lleno?).' );
	}
	return array(
		'archivo'   => basename( $file ),
		'bytes'     => $bytes,
		'tablas'    => count( $tables ),
		'segundos'  => round( microtime( true ) - $start, 1 ),
		'fuera_web' => $outside,
	);
}
