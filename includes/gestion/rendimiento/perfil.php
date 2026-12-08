<?php
/**
 * Tipología «Gestión de la web»: perfil de rendimiento del servidor (qué plugin se come el tiempo de cada página).
 *   POST /wp-json/eg/v1/perf
 *   urls        ["/", "/producto/criar-juntos/", "/carrito/"]  páginas públicas, como un visitante sin sesión (máx. 10)
 *   admin_urls  ["/wp-admin/", "/wp-admin/edit.php?post_type=product"]  pantallas del admin, con la sesión del usuario
 *               de EG Studio (una sesión temporal que se cierra al acabar)
 *   wait        false lanza las peticiones sin esperarlas (para páginas que tardan más de un minuto); los
 *               resultados se recogen después con results
 *   results     true devuelve (y borra) los perfiles guardados que nadie ha recogido todavía
 *   uninstall   true quita el mu-plugin de perfil y sus opciones
 *   webp_recompress {"ids": [adjuntos] | "post_type": "viatges", "quality": 80, "min_saving": 10, "apply": true, "restore": false, "limit": 50}
 *               recomprime a la misma resolución el .webp de tamaño completo que Imagify deja junto a cada imagen
 *               (foto.png.webp), desde la imagen de la mediateca. Solo lo cambia si ahorra al menos min_saving %. Guarda
 *               el .webp anterior en uploads/eg-webp-backup/ (restore: true lo devuelve). Sin apply solo calcula.
 *   fixes       {"jet_validator": true, "cdn_fonts": true, "thumbs_webp": true, "img_sizes": {"642": "(max-width: 767px) 62vw, 768px"}, "listing_bg": {"size": "large", "listings": [5896]}, "hero_preload": {"viatge": "featured", "post": "https://…/cabecera.jpg"}}  activa (o con false quita) ajustes de rendimiento del servidor (ver
 *               includes/gestion/rendimiento/perfil-ajustes.php); {} solo enseña cuáles están activos. Se puede combinar con urls para
 *               medir el efecto en la misma llamada (los ajustes se guardan antes de medir)
 * La primera llamada instala el mu-plugin `eg-pub-perfil.php` (copia de includes/gestion/rendimiento/perfil-mu.php), que no hace nada
 * salvo en las peticiones que lanza este endpoint con un token de un solo uso que caduca a los 5 minutos. Cada página
 * se pide al propio servidor saltándose la caché de WP Rocket y devuelve: tiempo total, momento de cada fase de
 * WordPress, lo que tarda en cargar cada plugin, el tiempo propio de las funciones enganchadas agrupado por plugin,
 * las 25 funciones que más tardan, consultas SQL (número, tiempo y las más lentas), llamadas HTTP externas y memoria.
 * No cambia nada de la web aparte del mu-plugin.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const EG_PUB_PERF_MU = 'eg-pub-perfil.php';

add_filter( 'eg_pub_modules', function ( $modules ) {
	$modules['perfil'] = array( 'type' => 'gestion', 'routes' => array( 'perf' ) );
	return $modules;
} );

add_action( 'rest_api_init', function () {
	if ( ! eg_pub_module_enabled( 'perfil' ) ) {
		return;
	}
	register_rest_route( 'eg/v1', '/perf', array(
		'methods'             => 'POST',
		'callback'            => 'eg_pub_perf_handle',
		'permission_callback' => eg_pub_module_permission( 'manage_options' ),
	) );
} );

/** Copia el mu-plugin si falta o es de otra versión. Devuelve true si está listo. */
function eg_pub_perf_install() {
	$src = __DIR__ . '/perfil-mu.php';
	$dir = defined( 'WPMU_PLUGIN_DIR' ) ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins';
	$dst = trailingslashit( $dir ) . EG_PUB_PERF_MU;
	if ( is_file( $dst ) && md5_file( $dst ) === md5_file( $src ) ) {
		return true;
	}
	if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
		return false;
	}
	return (bool) @copy( $src, $dst );
}

function eg_pub_perf_uninstall() {
	$dir = defined( 'WPMU_PLUGIN_DIR' ) ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins';
	$dst = trailingslashit( $dir ) . EG_PUB_PERF_MU;
	$ok  = ! is_file( $dst ) || @unlink( $dst );
	delete_option( 'eg_pub_perf_token' );
	global $wpdb;
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'eg\\_pub\\_perf\\_r\\_%'" );
	return $ok;
}

/** Ruta o URL de la propia web a URL completa; null si es de otro dominio. */
function eg_pub_perf_url( $u ) {
	$u = trim( (string) $u );
	if ( '' === $u ) {
		return null;
	}
	if ( '/' === $u[0] ) {
		return home_url( $u );
	}
	$host = wp_parse_url( $u, PHP_URL_HOST );
	return ( $host && strtolower( $host ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) ? esc_url_raw( $u ) : null;
}

/** Junta carga del plugin y tiempo de sus funciones para dar un ranking corto. */
function eg_pub_perf_top( $r ) {
	$sum = array();
	foreach ( array( 'plugin_load_ms', 'hooks_ms' ) as $k ) {
		foreach ( (array) ( $r[ $k ] ?? array() ) as $owner => $ms ) {
			$sum[ $owner ] = ( $sum[ $owner ] ?? 0 ) + $ms;
		}
	}
	arsort( $sum );
	return array_map( function ( $v ) {
		return round( $v );
	}, array_slice( $sum, 0, 12, true ) );
}

function eg_pub_perf_handle( WP_REST_Request $request ) {
	$p = (array) $request->get_json_params();
	$fixes_state = null;
	if ( ! empty( $p['webp_recompress'] ) && is_array( $p['webp_recompress'] ) ) {
		return new WP_REST_Response( eg_pub_webp_recompress( $p['webp_recompress'] ), 200 );
	}
	if ( array_key_exists( 'fixes', $p ) ) {
		$fixes = eg_pub_perf_fixes();
		foreach ( (array) $p['fixes'] as $fix => $on ) {
			if ( 'img_sizes' === $fix ) {
				$fixes[ $fix ] = is_array( $on ) ? eg_pub_img_sizes_clean( $on ) : array();
			} elseif ( 'listing_bg' === $fix ) {
				$fixes[ $fix ] = ( is_array( $on ) && ! empty( $on['listings'] ) ) ? array(
					'size'     => sanitize_key( (string) ( $on['size'] ?? 'large' ) ),
					'listings' => array_values( array_filter( array_map( 'intval', (array) $on['listings'] ) ) ),
				) : false;
			} elseif ( 'hero_preload' === $fix ) {
				$fixes[ $fix ] = is_array( $on ) ? eg_pub_hero_preload_clean( $on ) : false;
			} elseif ( in_array( $fix, EG_PUB_PERF_FIXES, true ) ) {
				$fixes[ $fix ] = (bool) $on;
			}
		}
		$was_fonts = ! empty( eg_pub_perf_fixes()['cdn_fonts'] );
		update_option( 'eg_pub_perf_fixes', array_filter( $fixes ), true );
		$fixes_state = eg_pub_perf_fixes_state();
		if ( ! empty( $fixes['cdn_fonts'] ) && ( ! $was_fonts || ! empty( $p['patch_min'] ) ) ) {
			$fixes_state['cdn_fonts']['patched'] = eg_pub_cdn_fonts_patch_min();
			$fixes_state['cdn_fonts']['preloads_deleted'] = eg_pub_cdn_fonts_clean_preloads();
		}
		if ( array_key_exists( 'thumbs_webp', (array) $p['fixes'] ) ) {
			eg_pub_thumbs_webp_schedule( ! empty( $fixes['thumbs_webp'] ) );
			if ( ! empty( $fixes['thumbs_webp'] ) ) {
				$fixes_state['thumbs_webp'] = eg_pub_thumbs_webp_generate();
			}
		}
		if ( array_key_exists( 'img_sizes', (array) $p['fixes'] ) && function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain(); // Las páginas en caché llevan el `sizes` anterior.
		}
		if ( array_key_exists( 'listing_bg', (array) $p['fixes'] ) ) {
			if ( ! empty( $fixes['listing_bg'] ) && '' === eg_pub_listing_bg_size( $fixes['listing_bg'] ) ) {
				$fixes_state['listing_bg']['error'] = 'Ese tamaño de imagen no existe en esta web: ' . implode( ', ', get_intermediate_image_sizes() );
			}
			if ( ! empty( $p['fixes']['listing_bg'] ) && empty( $fixes['listing_bg'] ) ) {
				$fixes_state['listing_bg']['error'] = 'Indica {"size": "large", "listings": [ID de las plantillas de listado]}.';
			}
			// La caché de elementos de Elementor y las páginas en caché llevan las URL anteriores.
			if ( class_exists( '\\Elementor\\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
				\Elementor\Plugin::$instance->files_manager->clear_cache();
			}
			if ( function_exists( 'rocket_clean_domain' ) ) {
				rocket_clean_domain();
			}
		}
		if ( empty( $p['urls'] ) && empty( $p['admin_urls'] ) ) {
			return new WP_REST_Response( array( 'ok' => true, 'fixes' => $fixes_state ), 200 );
		}
	}
	if ( ! empty( $p['uninstall'] ) ) {
		return new WP_REST_Response( array( 'ok' => eg_pub_perf_uninstall(), 'uninstalled' => true ), 200 );
	}
	if ( ! empty( $p['results'] ) ) {
		global $wpdb;
		$names = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'eg\\_pub\\_perf\\_r\\_%'" );
		$pages = array();
		foreach ( $names as $name ) {
			wp_cache_delete( $name, 'options' );
			$data = get_option( $name );
			if ( is_array( $data ) ) {
				$pages[] = array( 'url' => $data['url'] ?? '', 'top_ms' => eg_pub_perf_top( $data ), 'profile' => $data );
			}
			delete_option( $name );
		}
		return new WP_REST_Response( array( 'ok' => true, 'pages' => $pages ), 200 );
	}
	$wait = ! array_key_exists( 'wait', $p ) || ! empty( $p['wait'] );
	$jobs = array();
	foreach ( array( 'urls' => false, 'admin_urls' => true ) as $key => $admin ) {
		foreach ( array_slice( (array) ( $p[ $key ] ?? array() ), 0, 10 ) as $u ) {
			$full = eg_pub_perf_url( $u );
			if ( $full ) {
				$jobs[] = array( $full, $admin );
			}
		}
	}
	if ( ! $jobs ) {
		return eg_pub_error( 'eg_perf_urls', 'Indica urls o admin_urls de esta web.' );
	}
	if ( ! eg_pub_perf_install() ) {
		return eg_pub_error( 'eg_perf_mu', 'No se ha podido copiar el mu-plugin de perfil en wp-content/mu-plugins (permisos).', 500 );
	}
	$token = wp_generate_password( 32, false, false );
	update_option( 'eg_pub_perf_token', array( 't' => $token, 'exp' => time() + ( $wait ? 300 : 600 ) ), false );

	$cookies = array();
	$session = '';
	$uid     = get_current_user_id();
	if ( $uid && in_array( true, array_column( $jobs, 1 ), true ) ) {
		$exp     = time() + 600;
		$manager = WP_Session_Tokens::get_instance( $uid );
		$session = $manager->create( $exp );
		$cookies = array(
			SECURE_AUTH_COOKIE => wp_generate_auth_cookie( $uid, $exp, 'secure_auth', $session ),
			AUTH_COOKIE        => wp_generate_auth_cookie( $uid, $exp, 'auth', $session ),
			LOGGED_IN_COOKIE   => wp_generate_auth_cookie( $uid, $exp, 'logged_in', $session ),
		);
	}

	$pages = array();
	foreach ( $jobs as $job ) {
		list( $url, $admin ) = $job;
		$id    = strtolower( wp_generate_password( 12, false, false ) );
		$req   = add_query_arg( array( 'eg_profile' => $token, 'eg_profile_id' => $id, 'nc' => wp_rand() ), $url );
		$start = microtime( true );
		$res   = wp_remote_get( $req, array(
			'timeout'     => $wait ? 60 : 1,
			'blocking'    => $wait,
			'redirection' => 0,
			'cookies'     => $admin ? $cookies : array(),
			'headers'     => array( 'User-Agent' => 'Mozilla/5.0 EG-Publicacion-perfil/' . EG_PUB_VERSION ),
		) );
		$wall = round( microtime( true ) - $start, 2 );
		if ( ! $wait ) {
			$pages[] = array( 'url' => $url, 'admin' => $admin, 'id' => $id, 'launched' => true );
			continue;
		}
		$data = null;
		for ( $i = 0; $i < 20 && ! $data; $i++ ) {
			wp_cache_delete( 'eg_pub_perf_r_' . $id, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			$data = get_option( 'eg_pub_perf_r_' . $id );
			if ( ! $data ) {
				usleep( 250000 );
			}
		}
		delete_option( 'eg_pub_perf_r_' . $id );
		$page = array(
			'url'     => $url,
			'admin'   => $admin,
			'status'  => is_wp_error( $res ) ? $res->get_error_message() : wp_remote_retrieve_response_code( $res ),
			'seconds' => $wall,
		);
		if ( $data ) {
			$page['top_ms']  = eg_pub_perf_top( $data );
			$page['profile'] = $data;
		} else {
			$page['profile'] = null;
		}
		$pages[] = $page;
	}

	if ( $wait ) {
		delete_option( 'eg_pub_perf_token' );
	}
	// Sin esperar, la sesión temporal del admin caduca sola a los 10 minutos.
	if ( $session && $wait ) {
		WP_Session_Tokens::get_instance( $uid )->destroy( $session );
	}
	$out = array( 'ok' => true, 'pages' => $pages );
	if ( null !== $fixes_state ) {
		$out['fixes'] = $fixes_state;
	}
	return new WP_REST_Response( $out, 200 );
}
