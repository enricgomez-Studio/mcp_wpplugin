<?php
/**
 * Actualizar a petición los plugins y temas pendientes de la web (botón de la Oficina):
 *   POST /wp-json/eg/v1/upgrade
 *
 *   {} o {"dry_run": true}          Lista lo pendiente, sin tocar nada. Con "refresh": true antes vuelve a preguntar
 *                                   a WordPress (y a los actualizadores de pago o GPL) si hay versiones nuevas.
 *   {"plugins": ["dir/archivo.php", …], "themes": ["slug", …]}   o   {"all": true}
 *                                   Crea un trabajo y responde al momento con su id. La actualización se hace en
 *                                   segundo plano en la propia web (petición interna; si no llega, con el cron).
 *                                   Con "copia_bd": true, antes de actualizar copia la base de datos (copia-bd.php); si la
 *                                   copia falla no se toca nada y los elementos salen «sin_copia». El resultado de la
 *                                   copia va en «copia_bd» (archivo, ruta, bytes, tablas, segundos, fuera_web, o error).
 *   {"job": "<id>"}                 Estado del trabajo y resultado por elemento.
 *
 * Solo se actualiza lo que WordPress tiene pendiente con paquete descargable: wordpress.org, los de pago con la
 * licencia activa en esa web y los GPL que inyecta su actualizador. Lo que no tiene paquete sale «sin_paquete».
 * Cada actualización pasa por la comprobación tras actualizar (comprobacion.php): si rompe la web, vuelve a la
 * versión anterior y sale «revertido». Todo queda en el registro del informe. Un solo trabajo a la vez por web.
 * Algunas versiones no se instalan nunca desde aquí (eg_pub_upgrade_blocked): salen con «bloqueado» (motivo) en el
 * dry_run y «bloqueado» como resultado, también con all: true.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const EG_PUB_UPGRADE_JOB_PREFIX = 'eg_pub_upgrade_job_';
const EG_PUB_UPGRADE_LOCK       = 'eg_pub_upgrade_lock';

add_action( 'rest_api_init', function () {
	register_rest_route( 'eg/v1', '/upgrade', array(
		'methods'             => 'POST',
		'callback'            => 'eg_pub_upgrade_handle',
		'permission_callback' => 'eg_pub_permission',
	) );
} );

add_action( 'eg_pub_upgrade_run', 'eg_pub_upgrade_run_job' );

function eg_pub_upgrade_includes() {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	require_once ABSPATH . 'wp-admin/includes/theme.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/misc.php';
	require_once ABSPATH . 'wp-admin/includes/update.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
}

/** ¿El salto de versión es mayor? (1.x → 2.x; en 0.x, 0.1 → 0.2). */
function eg_pub_upgrade_is_major( $from, $to ) {
	$a = array_map( 'intval', explode( '.', preg_replace( '/[^0-9.]/', '', (string) $from ) . '.0' ) );
	$b = array_map( 'intval', explode( '.', preg_replace( '/[^0-9.]/', '', (string) $to ) . '.0' ) );
	if ( $b[0] !== $a[0] ) {
		return $b[0] > $a[0];
	}
	return 0 === $a[0] && $b[1] > $a[1];
}

/** Lo pendiente según WordPress, con paquete, origen, salto mayor y si toca WooCommerce. */
/**
 * Versiones que no se instalan desde /upgrade. Devuelve el motivo, o null.
 * UpdraftPlus 1.x → 2.x: la 2.x es la Premium (la que da el portal GPL) y se cuelga con las copias al NAS por FTP.
 */
function eg_pub_upgrade_blocked( $file, $from, $to ) {
	$reason = null;
	if ( 'updraftplus/updraftplus.php' === $file && version_compare( (string) $from, '2', '<' ) && version_compare( (string) $to, '2', '>=' ) ) {
		$reason = 'Es UpdraftPlus Premium (2.x): no se instala sobre la gratuita.';
	}
	return apply_filters( 'eg_pub_upgrade_blocked', $reason, $file, $from, $to );
}

function eg_pub_upgrade_pending( $refresh = false ) {
	eg_pub_upgrade_includes();
	if ( $refresh ) {
		wp_clean_plugins_cache( true );
		wp_clean_themes_cache( true );
		wp_update_plugins();
		wp_update_themes();
	}
	$woo     = class_exists( 'WooCommerce' );
	$plugins = get_plugins();
	$out     = array( 'plugins' => array(), 'themes' => array() );
	$up      = get_site_transient( 'update_plugins' );
	foreach ( (array) ( $up->response ?? array() ) as $file => $info ) {
		if ( ! isset( $plugins[ $file ] ) ) {
			continue;
		}
		$info    = (object) $info;
		$package = isset( $info->package ) && is_string( $info->package ) ? $info->package : '';
		$host    = $package ? (string) wp_parse_url( $package, PHP_URL_HOST ) : '';
		$data    = get_file_data( WP_PLUGIN_DIR . '/' . $file, array( 'wc' => 'WC requires at least' ) );
		$out['plugins'][] = array(
			'archivo'        => $file,
			'nombre'         => $plugins[ $file ]['Name'],
			'actual'         => $plugins[ $file ]['Version'],
			'nueva'          => (string) ( $info->new_version ?? '' ),
			'paquete'        => '' !== $package,
			'fuente'         => preg_replace( '/^www\./', '', strtolower( $host ) ),
			'mayor'          => eg_pub_upgrade_is_major( $plugins[ $file ]['Version'], $info->new_version ?? '' ),
			'woocommerce'    => $woo && ( 0 === strpos( $file, 'woocommerce/' ) || '' !== trim( (string) $data['wc'] ) ),
			'activo'         => is_plugin_active( $file ),
			'bloqueado'      => eg_pub_upgrade_blocked( $file, $plugins[ $file ]['Version'], (string) ( $info->new_version ?? '' ) ),
		);
	}
	$ut = get_site_transient( 'update_themes' );
	foreach ( (array) ( $ut->response ?? array() ) as $slug => $info ) {
		$theme = wp_get_theme( $slug );
		if ( ! $theme->exists() ) {
			continue;
		}
		$info    = (array) $info;
		$package = isset( $info['package'] ) && is_string( $info['package'] ) ? $info['package'] : '';
		$host    = $package ? (string) wp_parse_url( $package, PHP_URL_HOST ) : '';
		$out['themes'][] = array(
			'slug'        => $slug,
			'nombre'      => $theme->get( 'Name' ),
			'actual'      => $theme->get( 'Version' ),
			'nueva'       => (string) ( $info['new_version'] ?? '' ),
			'paquete'     => '' !== $package,
			'fuente'      => preg_replace( '/^www\./', '', strtolower( $host ) ),
			'mayor'       => eg_pub_upgrade_is_major( $theme->get( 'Version' ), $info['new_version'] ?? '' ),
			'woocommerce' => false,
			'activo'      => get_stylesheet() === $slug || get_template() === $slug,
			'bloqueado'   => eg_pub_upgrade_blocked( 'tema:' . $slug, $theme->get( 'Version' ), (string) ( $info['new_version'] ?? '' ) ),
		);
	}
	return $out;
}

function eg_pub_upgrade_get_job( $id ) {
	$id = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $id ) );
	return '' === $id ? null : get_option( EG_PUB_UPGRADE_JOB_PREFIX . $id, null );
}

function eg_pub_upgrade_save_job( array $job ) {
	update_option( EG_PUB_UPGRADE_JOB_PREFIX . $job['id'], $job, false );
}

function eg_pub_upgrade_handle( WP_REST_Request $r ) {
	$p = (array) $r->get_json_params();

	// Estado de un trabajo.
	if ( ! empty( $p['job'] ) ) {
		$job = eg_pub_upgrade_get_job( $p['job'] );
		if ( ! $job ) {
			return eg_pub_error( 'eg_upgrade_job', 'No existe ese trabajo.', 404 );
		}
		// Se ha quedado parado (la petición interna no llegó y el cron no ha corrido): se lanza ahora.
		if ( 'en_cola' === $job['estado'] && time() - (int) $job['creado'] > 120 && empty( $p['no_run'] ) ) {
			eg_pub_upgrade_run_job( $job['id'] );
			$job = eg_pub_upgrade_get_job( $job['id'] );
		}
		unset( $job['token'] );
		return rest_ensure_response( array( 'ok' => true ) + $job );
	}

	// Ejecución interna (petición que se lanza la propia web).
	if ( ! empty( $p['run'] ) ) {
		$job = eg_pub_upgrade_get_job( $p['run'] );
		if ( ! $job || empty( $p['token'] ) || ! hash_equals( (string) $job['token'], (string) $p['token'] ) ) {
			return eg_pub_error( 'eg_upgrade_job', 'Trabajo o token incorrectos.', 403 );
		}
		ignore_user_abort( true );
		eg_pub_upgrade_run_job( $job['id'] );
		return rest_ensure_response( array( 'ok' => true ) );
	}

	$pending = eg_pub_upgrade_pending( ! empty( $p['refresh'] ) );
	$want_p  = ! empty( $p['all'] ) ? array_column( $pending['plugins'], 'archivo' ) : array_map( 'strval', (array) ( $p['plugins'] ?? array() ) );
	$want_t  = ! empty( $p['all'] ) ? array_column( $pending['themes'], 'slug' ) : array_map( 'strval', (array) ( $p['themes'] ?? array() ) );

	if ( ! empty( $p['dry_run'] ) || ( ! $want_p && ! $want_t ) ) {
		$lock = get_option( EG_PUB_UPGRADE_LOCK );
		return rest_ensure_response( array(
			'ok'         => true,
			'dry_run'    => true,
			'pendientes' => $pending,
			'en_curso'   => $lock ? $lock['job'] : null,
		) );
	}

	// Un solo trabajo a la vez (un bloqueo de más de 30 min se da por muerto).
	$lock = get_option( EG_PUB_UPGRADE_LOCK );
	if ( $lock && time() - (int) $lock['time'] < 30 * MINUTE_IN_SECONDS ) {
		return eg_pub_error( 'eg_upgrade_busy', 'Ya hay una actualización en curso en esta web: ' . $lock['job'], 409 );
	}

	$items = array();
	$byp   = array_column( $pending['plugins'], null, 'archivo' );
	foreach ( $want_p as $file ) {
		$items[] = isset( $byp[ $file ] )
			? array( 'tipo' => 'plugin', 'id' => $file, 'nombre' => $byp[ $file ]['nombre'], 'antes' => $byp[ $file ]['actual'], 'nueva' => $byp[ $file ]['nueva'], 'despues' => null, 'resultado' => $byp[ $file ]['bloqueado'] ? 'bloqueado' : ( $byp[ $file ]['paquete'] ? 'en_cola' : 'sin_paquete' ), 'mensaje' => (string) $byp[ $file ]['bloqueado'] )
			: array( 'tipo' => 'plugin', 'id' => $file, 'nombre' => '', 'antes' => null, 'nueva' => null, 'despues' => null, 'resultado' => 'sin_pendiente', 'mensaje' => '' );
	}
	$byt = array_column( $pending['themes'], null, 'slug' );
	foreach ( $want_t as $slug ) {
		$items[] = isset( $byt[ $slug ] )
			? array( 'tipo' => 'tema', 'id' => $slug, 'nombre' => $byt[ $slug ]['nombre'], 'antes' => $byt[ $slug ]['actual'], 'nueva' => $byt[ $slug ]['nueva'], 'despues' => null, 'resultado' => $byt[ $slug ]['bloqueado'] ? 'bloqueado' : ( $byt[ $slug ]['paquete'] ? 'en_cola' : 'sin_paquete' ), 'mensaje' => (string) $byt[ $slug ]['bloqueado'] )
			: array( 'tipo' => 'tema', 'id' => $slug, 'nombre' => '', 'antes' => null, 'nueva' => null, 'despues' => null, 'resultado' => 'sin_pendiente', 'mensaje' => '' );
	}

	$job = array(
		'job'       => strtolower( wp_generate_password( 12, false, false ) ),
		'estado'    => 'en_cola',
		'creado'    => time(),
		'empezado'  => null,
		'terminado' => null,
		'elementos' => $items,
		'copia_bd'  => ! empty( $p['copia_bd'] ) ? array( 'pedida' => true ) : null,
		'vaciar_cache' => ! empty( $p['vaciar_cache'] ),
		'token'     => wp_generate_password( 32, false, false ),
	);
	$job['id'] = $job['job'];
	if ( ! array_filter( $items, fn( $i ) => 'en_cola' === $i['resultado'] ) ) {
		$job['estado']    = 'terminado';
		$job['terminado'] = time();
		eg_pub_upgrade_save_job( $job );
		unset( $job['token'] );
		return rest_ensure_response( array( 'ok' => true ) + $job );
	}
	eg_pub_upgrade_save_job( $job );

	// Petición interna sin esperar respuesta; el cron queda de reserva.
	wp_schedule_single_event( time() + 60, 'eg_pub_upgrade_run', array( $job['id'] ) );
	wp_remote_post( rest_url( 'eg/v1/upgrade' ), array(
		'timeout'   => 0.01,
		'blocking'  => false,
		'sslverify' => false,
		'headers'   => array( 'Content-Type' => 'application/json', 'X-EG-Key' => eg_pub_get_key() ),
		'body'      => wp_json_encode( array( 'run' => $job['id'], 'token' => $job['token'] ) ),
	) );

	unset( $job['token'] );
	return rest_ensure_response( array( 'ok' => true ) + $job );
}

/** Ejecuta un trabajo (una sola vez: el primero que lo toma lo marca «en_curso»). */
function eg_pub_upgrade_run_job( $id ) {
	global $wpdb;
	$job = eg_pub_upgrade_get_job( $id );
	if ( ! $job || 'en_cola' !== $job['estado'] ) {
		return;
	}
	// Tomar el bloqueo de forma atómica.
	if ( ! add_option( EG_PUB_UPGRADE_LOCK, array( 'job' => $job['id'], 'time' => time() ), '', 'no' ) ) {
		$lock = get_option( EG_PUB_UPGRADE_LOCK );
		if ( $lock && time() - (int) $lock['time'] < 30 * MINUTE_IN_SECONDS ) {
			return;
		}
		update_option( EG_PUB_UPGRADE_LOCK, array( 'job' => $job['id'], 'time' => time() ), false );
	}
	wp_cache_delete( EG_PUB_UPGRADE_JOB_PREFIX . $job['id'], 'options' );
	$job = eg_pub_upgrade_get_job( $id );
	if ( ! $job || 'en_cola' !== $job['estado'] ) {
		delete_option( EG_PUB_UPGRADE_LOCK );
		return;
	}
	$job['estado']   = 'en_curso';
	$job['empezado'] = time();
	eg_pub_upgrade_save_job( $job );

	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 900 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}
	ignore_user_abort( true );
	eg_pub_upgrade_includes();
	$GLOBALS['eg_pub_upgrade_running'] = $job['id'];

	// Copia de la base antes de tocar nada; si falla, no se actualiza.
	if ( ! empty( $job['copia_bd'] ) ) {
		$copy = eg_pub_db_backup();
		if ( is_wp_error( $copy ) ) {
			$job['copia_bd'] = array( 'pedida' => true, 'error' => $copy->get_error_message() );
			foreach ( $job['elementos'] as &$i ) {
				if ( 'en_cola' === $i['resultado'] ) {
					$i['resultado'] = 'sin_copia';
					$i['mensaje']   = 'No se ha actualizado porque la copia de la base ha fallado: ' . $copy->get_error_message();
				}
			}
			unset( $i );
			$job['estado']    = 'terminado';
			$job['terminado'] = time();
			eg_pub_upgrade_save_job( $job );
			delete_option( EG_PUB_UPGRADE_LOCK );
			unset( $GLOBALS['eg_pub_upgrade_running'] );
			return;
		}
		$job['copia_bd'] = array( 'pedida' => true ) + $copy;
		eg_pub_upgrade_save_job( $job );
	}

	$plugins = array();
	$themes  = array();
	foreach ( $job['elementos'] as $i ) {
		if ( 'en_cola' === $i['resultado'] ) {
			if ( 'plugin' === $i['tipo'] ) {
				$plugins[] = $i['id'];
			} else {
				$themes[] = $i['id'];
			}
		}
	}

	$results = array();
	try {
		if ( $plugins ) {
			$skin     = new WP_Ajax_Upgrader_Skin();
			$upgrader = new Plugin_Upgrader( $skin );
			foreach ( (array) $upgrader->bulk_upgrade( $plugins ) as $file => $res ) {
				$results[ 'plugin:' . $file ] = array( $res, implode( ' ', (array) $skin->get_error_messages() ) );
			}
		}
		if ( $themes ) {
			$skin     = new WP_Ajax_Upgrader_Skin();
			$upgrader = new Theme_Upgrader( $skin );
			foreach ( (array) $upgrader->bulk_upgrade( $themes ) as $slug => $res ) {
				$results[ 'theme:' . $slug ] = array( $res, implode( ' ', (array) $skin->get_error_messages() ) );
			}
		}
	} catch ( \Throwable $e ) {
		$results['_error'] = array( false, $e->getMessage() );
	}

	wp_clean_plugins_cache( true );
	$all      = get_plugins();
	$reverted = isset( $GLOBALS['eg_pub_mant_reverted'] ) ? (array) $GLOBALS['eg_pub_mant_reverted'] : array();
	foreach ( $job['elementos'] as &$i ) {
		if ( 'en_cola' !== $i['resultado'] ) {
			continue;
		}
		$key = ( 'plugin' === $i['tipo'] ? 'plugin:' : 'theme:' ) . $i['id'];
		list( $res, $msg ) = $results[ $key ] ?? array( null, $results['_error'][1] ?? 'Sin respuesta del actualizador.' );
		$now = 'plugin' === $i['tipo'] ? (string) ( $all[ $i['id'] ]['Version'] ?? '' ) : (string) wp_get_theme( $i['id'] )->get( 'Version' );
		$i['despues'] = $now;
		if ( isset( $reverted[ $key ] ) ) {
			$i['resultado'] = 'revertido';
			$i['mensaje']   = 'La web fallaba con la versión nueva: se ha vuelto a la anterior.';
			$i['despues']   = $i['antes'];
		} elseif ( is_wp_error( $res ) ) {
			$i['resultado'] = 'error';
			$i['mensaje']   = $res->get_error_message();
		} elseif ( $res && version_compare( $now, (string) $i['antes'], '>' ) ) {
			$i['resultado'] = 'ok';
		} else {
			$i['resultado'] = 'error';
			$i['mensaje']   = $msg ? $msg : 'No se ha actualizado.';
		}
	}
	unset( $i );

	$job['estado']    = 'terminado';
	$job['terminado'] = time();
	eg_pub_upgrade_save_job( $job );
	delete_option( EG_PUB_UPGRADE_LOCK );
	unset( $GLOBALS['eg_pub_upgrade_running'] );
	// Vaciar toda la caché solo si se pide ("vaciar_cache": true): en muchas webs a la vez dispara la carga del
	// servidor. WP Rocket ya limpia por su cuenta lo que toca cuando se actualizan plugins como Elementor.
	if ( ! empty( $job['vaciar_cache'] ) && function_exists( 'rocket_clean_domain' ) ) {
		rocket_clean_domain();
	}

	// Trabajos de más de 30 días: fuera.
	$old = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( EG_PUB_UPGRADE_JOB_PREFIX ) . '%' ) ); // phpcs:ignore
	foreach ( (array) $old as $name ) {
		$j = get_option( $name );
		if ( is_array( $j ) && time() - (int) ( $j['creado'] ?? 0 ) > 30 * DAY_IN_SECONDS ) {
			delete_option( $name );
		}
	}
}
