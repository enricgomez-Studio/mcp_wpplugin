<?php
/**
 * Sección Informe y mantenimiento: datos del informe mensual de la web.
 *   GET /wp-json/eg/v1/report?desde=2026-11-01&hasta=2026-11-30  (o POST con {"desde":…,"hasta":…})
 * Activo en todas las webs (no depende de las tipologías) y solo lectura. Con la clave X-EG-Key de siempre.
 * Sin fechas, el mes anterior. Fechas en la zona horaria de la web.
 *   seguridad=0  se salta la comprobación de ficheros del núcleo (la parte más lenta).
 * Devuelve: versiones, actualizaciones del periodo (registro.php), pendientes, plugins y temas, seguridad,
 * limpieza de temporales y, si hay WooCommerce, ventas del periodo (solo totales, sin datos de clientes).
 * Los datos externos (visitas, Search Console, velocidad, posiciones) no salen de aquí: los añade el panel central.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'eg/v1', '/report', array(
		'methods'             => array( 'GET', 'POST' ), // POST para los escenarios de Make, que llaman siempre así.
		'callback'            => 'eg_pub_report_handle',
		'permission_callback' => 'eg_pub_permission',
	) );
} );

/** Periodo pedido: array( desde Y-m-d, hasta Y-m-d, desde UTC, hasta UTC ). */
function eg_pub_report_period( WP_REST_Request $r ) {
	$tz   = wp_timezone();
	$from = (string) $r['desde'];
	$to   = (string) $r['hasta'];
	$ok   = function ( $d ) {
		return (bool) preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d );
	};
	if ( ! $ok( $from ) || ! $ok( $to ) ) {
		$first = new DateTime( 'first day of last month', $tz );
		$from  = $first->format( 'Y-m-01' );
		$to    = $first->format( 'Y-m-t' );
	}
	if ( $to < $from ) {
		list( $from, $to ) = array( $to, $from );
	}
	$utc       = new DateTimeZone( 'UTC' );
	$from_utc  = ( new DateTime( $from . ' 00:00:00', $tz ) )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
	$to_utc    = ( new DateTime( $to . ' 23:59:59', $tz ) )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
	return array( $from, $to, $from_utc, $to_utc );
}

function eg_pub_report_handle( WP_REST_Request $r ) {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	list( $from, $to, $from_utc, $to_utc ) = eg_pub_report_period( $r );

	// Que el registro esté al día antes de leerlo.
	if ( function_exists( 'eg_pub_mant_sync' ) ) {
		eg_pub_mant_sync( 'externo' );
	}
	$tz      = wp_timezone();
	$entries = array();
	foreach ( eg_pub_mant_entries( $from_utc, $to_utc ) as $row ) {
		$row['fecha'] = ( new DateTime( $row['fecha'], new DateTimeZone( 'UTC' ) ) )->setTimezone( $tz )->format( 'c' );
		$entries[]    = $row;
	}
	$summary = array();
	foreach ( $entries as $row ) {
		$k = $row['tipo'] . ':' . $row['accion'] . ( 'ok' === $row['resultado'] ? '' : ':' . $row['resultado'] );
		$summary[ $k ] = ( $summary[ $k ] ?? 0 ) + 1;
	}

	$theme = wp_get_theme();
	$out   = array(
		'ok'             => true,
		'site'           => home_url( '/' ),
		'nombre'         => get_bloginfo( 'name' ),
		'idioma'         => get_locale(),
		'generado'       => current_time( 'c' ),
		'periodo'        => array( 'desde' => $from, 'hasta' => $to ),
		'versiones'      => array(
			'wordpress' => eg_pub_mant_core_version(),
			'php'       => PHP_VERSION,
			'eg_studio' => EG_PUB_VERSION,
			'tema'      => array(
				'nombre'  => $theme->get( 'Name' ),
				'version' => $theme->get( 'Version' ),
				'padre'   => $theme->parent() ? $theme->parent()->get( 'Name' ) . ' ' . $theme->parent()->get( 'Version' ) : '',
			),
		),
		'actualizaciones' => array(
			'resumen' => $summary,
			'lista'   => $entries,
		),
		'pendientes'     => eg_pub_report_pending(),
		'plugins'        => eg_pub_report_plugins(),
		'seguridad'      => eg_pub_report_security( $from_utc, $to_utc, '0' !== (string) $r['seguridad'] ),
		'limpieza'       => array(
			'ultima'              => get_option( EG_PUB_MANT_OPTION_CLEAN, null ),
			'restos_para_revisar' => eg_pub_mant_leftovers(),
		),
		'comprobacion_tras_actualizar' => eg_pub_mant_check_enabled(),
		'copias'         => eg_pub_report_backups( $from_utc, $to_utc ),
	);
	if ( class_exists( 'WooCommerce' ) && function_exists( 'wc_get_orders' ) ) {
		$out['woocommerce'] = eg_pub_report_sales( $from, $to );
	}
	return rest_ensure_response( $out );
}

/**
 * Copias de seguridad del periodo. UpdraftPlus: copias del historial (updraft_backup_history, claves = hora Unix)
 * dentro del periodo, la última copia que haya y el destino remoto. ManageWP guarda sus copias en sus servidores y
 * el plugin Worker no deja historial en la web, así que no sale. Sin UpdraftPlus el bloque va vacío.
 */
function eg_pub_report_backups( $from_utc, $to_utc ) {
	$history = get_option( 'updraft_backup_history', null );
	if ( ! is_array( $history ) && ! class_exists( 'UpdraftPlus' ) ) {
		return array();
	}
	$history = is_array( $history ) ? $history : array();
	$from    = strtotime( $from_utc . ' UTC' );
	$to      = strtotime( $to_utc . ' UTC' );
	$in      = 0;
	$last    = 0;
	$remote  = array();
	foreach ( $history as $time => $set ) {
		$time = (int) $time;
		if ( $time <= 0 ) {
			continue;
		}
		$last = max( $last, $time );
		if ( $time >= $from && $time <= $to ) {
			$in++;
			foreach ( (array) ( is_array( $set ) ? ( $set['service'] ?? array() ) : array() ) as $svc ) {
				if ( is_string( $svc ) && '' !== $svc && 'none' !== $svc ) {
					$remote[ $svc ] = true;
				}
			}
		}
	}
	$conf = get_option( 'updraft_service', array() );
	$conf = array_values( array_filter( array_map( 'strval', (array) $conf ), fn( $s ) => '' !== $s && 'none' !== $s ) );
	return array(
		'updraftplus' => array(
			'activo'          => class_exists( 'UpdraftPlus' ),
			'copias_periodo'  => $in,
			'ultima'          => $last ? wp_date( 'c', $last ) : null,
			'destino_remoto'  => $conf,
			'remoto_periodo'  => array_keys( $remote ),
		),
	);
}

/** Actualizaciones disponibles según lo último que comprobó WordPress (sin llamadas externas). */
function eg_pub_report_pending() {
	$out     = array( 'nucleo' => null, 'plugins' => array(), 'temas' => array() );
	$core    = get_site_transient( 'update_core' );
	if ( $core && ! empty( $core->updates ) ) {
		foreach ( $core->updates as $u ) {
			if ( isset( $u->response ) && 'upgrade' === $u->response ) {
				$out['nucleo'] = $u->current ?? $u->version ?? null;
				break;
			}
		}
	}
	$plugins = get_site_transient( 'update_plugins' );
	$all     = get_plugins();
	foreach ( (array) ( $plugins->response ?? array() ) as $file => $u ) {
		$out['plugins'][] = array(
			'nombre'  => $all[ $file ]['Name'] ?? $file,
			'actual'  => $all[ $file ]['Version'] ?? '',
			'nueva'   => is_object( $u ) ? (string) ( $u->new_version ?? '' ) : '',
		);
	}
	$themes = get_site_transient( 'update_themes' );
	foreach ( (array) ( $themes->response ?? array() ) as $slug => $u ) {
		$t = wp_get_theme( $slug );
		$out['temas'][] = array(
			'nombre' => $t->exists() ? $t->get( 'Name' ) : $slug,
			'actual' => $t->exists() ? $t->get( 'Version' ) : '',
			'nueva'  => (string) ( is_array( $u ) ? ( $u['new_version'] ?? '' ) : '' ),
		);
	}
	$out['comprobado'] = isset( $plugins->last_checked ) ? wp_date( 'c', (int) $plugins->last_checked ) : null;
	return $out;
}

/**
 * Plugins instalados. «origen»: wordpress.org si el repositorio oficial lo conoce; «externo» si no (de pago, GPL o
 * a medida); el dominio del paquete si su actualizador lo ha ofrecido por otra vía.
 */
function eg_pub_report_plugins() {
	$updates = get_site_transient( 'update_plugins' );
	$known   = array_merge( (array) ( $updates->no_update ?? array() ), (array) ( $updates->response ?? array() ) );
	$auto    = (array) get_site_option( 'auto_update_plugins', array() );
	$out     = array();
	foreach ( get_plugins() as $file => $data ) {
		$origin = 'externo';
		if ( isset( $known[ $file ] ) ) {
			$u       = $known[ $file ];
			$id      = is_object( $u ) ? (string) ( $u->id ?? '' ) : '';
			$package = is_object( $u ) ? (string) ( $u->package ?? '' ) : '';
			$origin  = 0 === strpos( $id, 'w.org/' ) ? 'wordpress.org' : ( $package ? (string) wp_parse_url( $package, PHP_URL_HOST ) : 'externo' );
		}
		$out[] = array(
			'nombre'       => $data['Name'],
			'archivo'      => $file,
			'version'      => $data['Version'],
			'activo'       => is_plugin_active( $file ),
			'auto_update'  => in_array( $file, $auto, true ),
			'origen'       => $origin,
			'actualizable' => isset( $updates->response[ $file ] ),
		);
	}
	return $out;
}

/** Estado de seguridad. */
function eg_pub_report_security( $from_utc, $to_utc, $check_core ) {
	$admins = array();
	$new    = 0;
	foreach ( get_users( array( 'role' => 'administrator', 'fields' => array( 'user_login', 'user_email', 'user_registered' ) ) ) as $u ) {
		$is_new   = $u->user_registered >= $from_utc && $u->user_registered <= $to_utc;
		$new     += $is_new ? 1 : 0;
		$admins[] = array(
			'usuario'   => $u->user_login,
			'alta'      => $u->user_registered,
			'sin_email' => '' === trim( (string) $u->user_email ),
			'nuevo'     => $is_new,
		);
	}
	$out = array(
		'administradores'         => $admins,
		'administradores_nuevos'  => $new,
		'https'                   => 0 === strpos( home_url(), 'https://' ),
		'ssl'                     => eg_pub_report_ssl(),
		'edicion_ficheros_wp_admin' => ! eg_pub_file_editor_blocked(),
		'errores_visibles'        => defined( 'WP_DEBUG' ) && WP_DEBUG && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY ),
		'php_en_uploads'          => eg_pub_report_php_in_uploads(),
		'nucleo'                  => $check_core ? eg_pub_report_core_integrity() : null,
	);
	return $out;
}

/** Caducidad del certificado SSL de la web (cacheado un día). */
function eg_pub_report_ssl() {
	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	if ( ! $host || 0 !== strpos( home_url(), 'https://' ) || ! function_exists( 'stream_socket_client' ) ) {
		return null;
	}
	$cached = get_transient( 'eg_pub_report_ssl' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$ctx  = stream_context_create( array( 'ssl' => array( 'capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false, 'SNI_enabled' => true, 'peer_name' => $host ) ) );
	$sock = @stream_socket_client( 'ssl://' . $host . ':443', $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx );
	if ( ! $sock ) {
		return array( 'error' => 'No se ha podido leer el certificado.' );
	}
	$params = stream_context_get_params( $sock );
	fclose( $sock );
	$cert = isset( $params['options']['ssl']['peer_certificate'] ) ? openssl_x509_parse( $params['options']['ssl']['peer_certificate'] ) : false;
	if ( ! $cert || empty( $cert['validTo_time_t'] ) ) {
		return array( 'error' => 'Certificado ilegible.' );
	}
	$out = array(
		'caduca' => wp_date( 'Y-m-d', (int) $cert['validTo_time_t'] ),
		'dias'   => (int) floor( ( (int) $cert['validTo_time_t'] - time() ) / DAY_IN_SECONDS ),
		'emisor' => (string) ( $cert['issuer']['O'] ?? $cert['issuer']['CN'] ?? '' ),
	);
	set_transient( 'eg_pub_report_ssl', $out, DAY_IN_SECONDS );
	return $out;
}

/** Ficheros PHP dentro de uploads (no debería haber ninguno). Hasta 20.000 ficheros revisados. */
function eg_pub_report_php_in_uploads() {
	$dir = wp_get_upload_dir();
	$base = $dir['basedir'] ?? '';
	if ( ! $base || ! is_dir( $base ) ) {
		return null;
	}
	$found = array();
	$seen  = 0;
	try {
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			if ( ++$seen > 20000 ) {
				break;
			}
			// Las copias de seguridad de los actualizadores GPL (gplau-backups, autoupdate-backups) son plugins enteros: no cuentan.
			$path = wp_normalize_path( $file->getPathname() );
			if ( false !== strpos( $path, '/gplau-backups/' ) || false !== strpos( $path, '/autoupdate-backups/' ) ) {
				continue;
			}
			if ( preg_match( '/\.(php\d?|phtml|phar)$/i', $file->getFilename() ) && 'index.php' !== $file->getFilename() ) {
				$found[] = str_replace( wp_normalize_path( $base ) . '/', '', wp_normalize_path( $file->getPathname() ) );
				if ( count( $found ) >= 20 ) {
					break;
				}
			}
		}
	} catch ( Exception $e ) {
		return null;
	}
	return array( 'total' => count( $found ), 'ficheros' => $found, 'revisados' => min( $seen, 20000 ) );
}

/** Ficheros del núcleo modificados respecto a los oficiales (sumas de wordpress.org, cacheado un día). */
function eg_pub_report_core_integrity() {
	$cached = get_transient( 'eg_pub_report_core' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	require_once ABSPATH . 'wp-admin/includes/update.php';
	$version   = eg_pub_mant_core_version();
	$checksums = get_core_checksums( $version, get_locale() );
	if ( ! $checksums ) {
		$checksums = get_core_checksums( $version, 'en_US' );
	}
	if ( ! is_array( $checksums ) ) {
		return array( 'error' => 'No se han podido obtener las sumas oficiales.' );
	}
	$changed = array();
	$missing = 0;
	foreach ( $checksums as $file => $md5 ) {
		if ( 0 === strpos( $file, 'wp-content/' ) ) {
			continue; // Temas y plugins por defecto: se pueden borrar o actualizar.
		}
		$path = ABSPATH . $file;
		if ( ! file_exists( $path ) ) {
			$missing++;
			continue;
		}
		if ( md5_file( $path ) !== $md5 ) {
			$changed[] = $file;
		}
	}
	$out = array(
		'integro'     => ! $changed,
		'modificados' => array_slice( $changed, 0, 20 ),
		'faltan'      => $missing,
	);
	set_transient( 'eg_pub_report_core', $out, DAY_IN_SECONDS );
	return $out;
}

/** Ventas de WooCommerce del periodo (pedidos pagados: procesando y completados), sin datos de clientes. */
function eg_pub_report_sales( $from, $to ) {
	$statuses = array( 'wc-processing', 'wc-completed' );
	$count    = 0;
	$gross    = 0.0;
	$refunded = 0.0;
	$products = array();
	$page     = 1;
	do {
		$orders = wc_get_orders( array(
			'type'         => 'shop_order',
			'status'       => $statuses,
			'date_created' => $from . '...' . $to,
			'limit'        => 200,
			'page'         => $page,
			'return'       => 'objects',
		) );
		foreach ( $orders as $order ) {
			$count++;
			$gross    += (float) $order->get_total();
			$refunded += (float) $order->get_total_refunded();
			foreach ( $order->get_items() as $item ) {
				$pid  = (int) $item->get_product_id();
				$name = $item->get_name();
				if ( ! isset( $products[ $pid ] ) ) {
					$products[ $pid ] = array( 'nombre' => $name, 'unidades' => 0, 'ingresos' => 0.0 );
				}
				$products[ $pid ]['unidades'] += (int) $item->get_quantity();
				$products[ $pid ]['ingresos'] += (float) $item->get_total();
			}
		}
		$page++;
	} while ( count( $orders ) === 200 && $page < 100 );
	usort( $products, function ( $a, $b ) {
		return $b['ingresos'] <=> $a['ingresos'];
	} );
	foreach ( $products as &$p ) {
		$p['ingresos'] = round( $p['ingresos'], 2 );
	}
	unset( $p );
	$net = $gross - $refunded;
	return array(
		'moneda'        => get_woocommerce_currency(),
		'pedidos'       => $count,
		'ingresos'      => round( $gross, 2 ),
		'reembolsos'    => round( $refunded, 2 ),
		'ingresos_netos' => round( $net, 2 ),
		'ticket_medio'  => $count ? round( $gross / $count, 2 ) : 0,
		'productos_top' => array_slice( $products, 0, 10 ),
	);
}
