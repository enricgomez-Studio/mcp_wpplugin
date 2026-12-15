<?php
/**
 * Tipos de contenido y taxonomías de JetEngine (tipología «Gestión de la web»):
 *   POST /wp-json/eg/v1/cpt
 * Con dry_run (o sin nada que crear) lista los CPT y las taxonomías de JetEngine con sus campos.
 * `post_type` crea un CPT con sus campos con el mismo formato que la herramienta MCP «add-cpt» de JetEngine
 * (general_settings, labels, advanced_settings, meta_fields simplificados: name, title, type, options…).
 * `taxonomies` crea taxonomías de JetEngine (name, slug, object_type, hierarchical, labels) y sus `terms`.
 * Lo que ya existe (mismo slug) no se toca: se devuelve como `existing`.
 * `entries` crea o actualiza (por post_type + slug) entradas de un CPT de JetEngine: title, slug, content, excerpt,
 * status, menu_order, featured_image (ID), terms ({"taxonomía": ["Término", …]}) y meta ({"campo": valor}). Las
 * fechas se pasan como AAAA-MM-DD y se guardan como timestamp si el campo es de timestamp; las galerías como lista
 * de IDs; los switcher como true/false.
 * `listings` crea o actualiza (por key) plantillas de listado de JetEngine hechas con Elementor para un CPT: key, title,
 * post_type, elements (JSON de Elementor del elemento del listado) y settings (ajustes de página opcionales). El ID que
 * devuelve es el que se pone en `lisitng_id` del widget Listing Grid.
 * `fields` (`{"<post_type>": [campos]}`) añade, cambia o quita campos de un CPT de JetEngine que ya existe, con el mismo
 * formato simplificado (name, title, type, description, options «valor::Etiqueta», width); un campo con el mismo name se
 * actualiza y `"remove": true` lo quita. `labels` (`{"<post_type>": {"name": …, "singular_name": …}}`) cambia sus
 * etiquetas. Los valores ya guardados en las entradas no se tocan.
 * `queries` lee o cambia consultas del Query Builder de JetEngine: `true` las lista (id, nombre, tipo y sus ajustes principales);
 * `{"<id>": {"posts_per_page": 12}}` cambia esos ajustes dentro de la consulta (en la parte de su tipo: posts, terms…)
 * y vacía la caché de WP Rocket. Con dry_run solo dice qué cambiaría. `queries_full: true` devuelve además todos los
 * ajustes de cada consulta (meta_query, tax_query, caché…), para ver por qué una entrada no sale en un listado.
 * Las claves de primer nivel de la consulta (`cache_query`, `cache_expires`, `name`…) se escriben en la raíz; también
 * se puede forzar con `{"<id>": {"_root": {…}}}`. `{"new": {"copy_from": <id>, "name": …, "query_id": …, …}}` (o una lista)
 * crea una consulta nueva copiando otra y aplicando los mismos cambios; devuelve su id en `created`. Admite dry_run.
 * `jetmenu_cache` (true|false) cambia la opción «Usar caché de plantillas» de JetMenu y vacía su caché de plantillas;
 * `"clear"` solo la vacía. Admite dry_run. No necesita JetEngine.
 * `rewrite` (`{"<post_type>": "<base>"}`) cambia la base de las URL de un CPT ya registrado, de JetEngine o de CPT UI
 * (este no necesita JetEngine), y regenera los enlaces permanentes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const EG_PUB_OPTION_FLUSH = 'eg_pub_flush_rewrite';
const EG_PUB_META_LISTING_KEY = '_eg_pub_listing_key';

add_filter( 'eg_pub_modules', function ( $modules ) {
	$modules['jetengine'] = array( 'type' => 'gestion', 'routes' => array( 'cpt' ) );
	return $modules;
} );

add_action( 'rest_api_init', function () {
	if ( ! eg_pub_module_enabled( 'jetengine' ) ) {
		return;
	}
	register_rest_route( 'eg/v1', '/cpt', array(
		'methods'             => 'POST',
		'callback'            => 'eg_pub_cpt_handle',
		'permission_callback' => eg_pub_module_permission( 'manage_options' ),
	) );
} );

// Los CPT y taxonomías nuevos se registran en la petición siguiente: entonces se regeneran las URL.
add_action( 'init', function () {
	if ( get_option( EG_PUB_OPTION_FLUSH ) ) {
		delete_option( EG_PUB_OPTION_FLUSH );
		flush_rewrite_rules( false );
	}
}, 999 );

/** CPT y taxonomías de JetEngine: slug => resumen. */
function eg_pub_cpt_list() {
	$out = array( 'post_types' => array(), 'taxonomies' => array() );
	foreach ( (array) jet_engine()->cpt->data->get_items() as $item ) {
		$fields = jet_engine_safe_unserialize_array( $item['meta_fields'], 'eg_pub_cpt_list' );
		$labels = jet_engine_safe_unserialize_array( $item['labels'], 'eg_pub_cpt_list' );
		$out['post_types'][ $item['slug'] ] = array(
			'id'     => (int) $item['id'],
			'name'   => $labels['name'] ?? '',
			'fields' => array_values( array_map( function ( $f ) {
				return array( 'name' => $f['name'] ?? '', 'title' => $f['title'] ?? '', 'type' => $f['type'] ?? '' );
			}, array_filter( (array) $fields, function ( $f ) {
				return 'field' === ( $f['object_type'] ?? 'field' );
			} ) ) ),
		);
	}
	if ( ! empty( jet_engine()->taxonomies ) ) {
		foreach ( (array) jet_engine()->taxonomies->data->get_items() as $item ) {
			$labels = jet_engine_safe_unserialize_array( $item['labels'], 'eg_pub_cpt_list' );
			$out['taxonomies'][ $item['slug'] ] = array(
				'id'          => (int) $item['id'],
				'name'        => $labels['name'] ?? '',
				'object_type' => jet_engine_safe_unserialize_array( $item['object_type'], 'eg_pub_cpt_list' ),
			);
		}
	}
	$out['listings'] = array();
	foreach ( get_posts( array( 'post_type' => 'jet-engine', 'post_status' => 'any', 'numberposts' => 100, 'suppress_filters' => true ) ) as $listing ) {
		$data = (array) get_post_meta( $listing->ID, '_listing_data', true );
		$out['listings'][] = array( 'id' => $listing->ID, 'title' => $listing->post_title, 'post_type' => $data['post_type'] ?? '', 'key' => (string) get_post_meta( $listing->ID, EG_PUB_META_LISTING_KEY, true ) );
	}
	// Con los ajustes antiguos desactivados, el Listing Grid ignora sus filtros propios (posts_query) y hay que usar el Query Builder.
	$out['listing_legacy_disabled'] = isset( jet_engine()->listings->legacy ) ? (bool) jet_engine()->listings->legacy->is_disabled() : null;
	return $out;
}

/** Crea el CPT con la normalización de la herramienta MCP de JetEngine (campos simplificados → campos de JetEngine). */
function eg_pub_cpt_create( $input ) {
	$tool = '\Jet_Engine\Post_Types\MCP\Tool_Add_CPT';
	// JetEngine solo carga sus herramientas MCP cuando arranca su servidor MCP: si no está cargada, se carga aquí.
	$file = trailingslashit( dirname( ( new ReflectionClass( 'Jet_Engine' ) )->getFileName() ) ) . 'includes/components/post-types/mcp/tool-add-cpt.php';
	if ( ! class_exists( $tool, false ) && file_exists( $file ) ) {
		require_once $file;
	}
	if ( ! class_exists( $tool, false ) ) {
		return new WP_Error( 'eg_jet_version', 'Esta versión de JetEngine no trae la herramienta add-cpt (' . $file . ( file_exists( $file ) ? ', existe' : ', no existe' ) . '); actualiza JetEngine.' );
	}
	// Sin constructor: solo registra la herramienta en el registro MCP de JetEngine, aquí no hace falta.
	$instance = ( new ReflectionClass( $tool ) )->newInstanceWithoutConstructor();
	return $instance->callback( $input );
}

function eg_pub_tax_create( $tax ) {
	$slug = sanitize_key( $tax['slug'] ?? sanitize_title( $tax['name'] ?? '' ) );
	$name = sanitize_text_field( $tax['name'] ?? '' );
	$objs = array_values( array_filter( array_map( 'sanitize_key', (array) ( $tax['object_type'] ?? array() ) ) ) );
	if ( ! $slug || ! $name || ! $objs ) {
		return new WP_Error( 'eg_tax_input', 'Cada taxonomía necesita name, slug y object_type.' );
	}
	$labels = array_map( 'sanitize_text_field', (array) ( $tax['labels'] ?? array() ) );
	$bools  = array( 'public' => true, 'publicly_queryable' => true, 'show_ui' => true, 'show_in_menu' => true,
		'show_in_nav_menus' => true, 'show_in_rest' => true, 'rewrite' => true, 'with_front' => true,
		'hierarchical' => false, 'rewrite_hierarchical' => false );
	$request = array_merge( $labels, array( 'name' => $name, 'slug' => $slug, 'object_type' => $objs, 'rewrite_slug' => $slug ) );
	foreach ( $bools as $key => $default ) {
		$request[ $key ] = isset( $tax[ $key ] ) ? (bool) $tax[ $key ] : $default;
	}
	jet_engine()->taxonomies->data->set_request( $request );
	try {
		$id = jet_engine()->taxonomies->data->create_item( false );
	} catch ( Exception $e ) {
		return new WP_Error( 'eg_tax_create', $e->getMessage() );
	}
	if ( ! $id ) {
		return new WP_Error( 'eg_tax_create', 'JetEngine no ha creado la taxonomía ' . $slug . '.' );
	}
	// La taxonomía se registra en la próxima carga; para crear sus términos ahora, se registra en esta petición.
	if ( ! taxonomy_exists( $slug ) ) {
		register_taxonomy( $slug, $objs, array( 'hierarchical' => $request['hierarchical'], 'public' => $request['public'] ) );
	}
	return (int) $id;
}

function eg_pub_tax_terms( $slug, $terms ) {
	$out = array();
	foreach ( (array) $terms as $term ) {
		$term_name = sanitize_text_field( is_array( $term ) ? ( $term['name'] ?? '' ) : $term );
		if ( '' === $term_name ) {
			continue;
		}
		$found = term_exists( $term_name, $slug );
		if ( $found ) {
			$out[ $term_name ] = (int) $found['term_id'];
			continue;
		}
		$args = is_array( $term ) && ! empty( $term['slug'] ) ? array( 'slug' => sanitize_title( $term['slug'] ) ) : array();
		$res  = wp_insert_term( $term_name, $slug, $args );
		$out[ $term_name ] = is_wp_error( $res ) ? $res->get_error_message() : (int) $res['term_id'];
	}
	return $out;
}

function eg_pub_cpt_handle( WP_REST_Request $r ) {
	$p = (array) $r->get_json_params();
	// `rewrite` no depende de JetEngine: también sirve para los CPT de CPT UI.
	if ( ! empty( $p['rewrite'] ) && is_array( $p['rewrite'] ) ) {
		$res = eg_pub_cpt_rewrite( $p['rewrite'], ! empty( $p['dry_run'] ) );
		return new WP_REST_Response( $res, $res['ok'] ? 200 : 207 );
	}
	// `jetmenu_cache` es de JetMenu, no depende de JetEngine.
	if ( isset( $p['jetmenu_cache'] ) ) {
		$res = eg_pub_jetmenu_cache( $p['jetmenu_cache'], ! empty( $p['dry_run'] ) );
		return new WP_REST_Response( $res, $res['ok'] ? 200 : 207 );
	}
	if ( ! function_exists( 'jet_engine' ) || empty( jet_engine()->cpt ) ) {
		return eg_pub_error( 'eg_no_jetengine', 'JetEngine no está activo en esta web.' );
	}
	if ( isset( $p['queries'] ) && false !== $p['queries'] ) {
		return new WP_REST_Response( eg_pub_jet_queries( $p['queries'], ! empty( $p['dry_run'] ), ! empty( $p['queries_full'] ) ), 200 );
	}
	$before = eg_pub_cpt_list();
	if ( ! empty( $p['dry_run'] ) || ( empty( $p['post_type'] ) && empty( $p['taxonomies'] ) && empty( $p['entries'] ) && empty( $p['listings'] ) && empty( $p['fields'] ) && empty( $p['labels'] ) ) ) {
		return new WP_REST_Response( array( 'ok' => true, 'dry_run' => true ) + $before );
	}

	$result  = array( 'ok' => true, 'post_type' => null, 'taxonomies' => array() );
	$changed = false;

	if ( ! empty( $p['post_type'] ) && is_array( $p['post_type'] ) ) {
		$pt   = $p['post_type'];
		$slug = sanitize_title( $pt['general_settings']['slug'] ?? ( $pt['general_settings']['name'] ?? '' ) );
		if ( $slug && ( isset( $before['post_types'][ $slug ] ) || post_type_exists( $slug ) ) ) {
			$result['post_type'] = array( 'slug' => $slug, 'existing' => true ) + ( $before['post_types'][ $slug ] ?? array() );
		} else {
			$res = eg_pub_cpt_create( $pt );
			if ( is_wp_error( $res ) ) {
				return eg_pub_error( $res->get_error_code(), $res->get_error_message() );
			}
			if ( empty( $res['success'] ) ) {
				return new WP_REST_Response( array( 'ok' => false, 'code' => 'eg_cpt_create', 'message' => 'JetEngine no ha creado el CPT.', 'detail' => $res ), 400 );
			}
			$result['post_type'] = array( 'slug' => $slug, 'id' => (int) $res['item_id'], 'notices' => $res['notices'] ?? array() );
			$changed             = true;
		}
	}

	$edit = array_unique( array_merge( array_keys( (array) ( $p['fields'] ?? array() ) ), array_keys( (array) ( $p['labels'] ?? array() ) ) ) );
	if ( $edit ) {
		$result['fields'] = array();
		foreach ( $edit as $pt ) {
			$row = eg_pub_cpt_edit( sanitize_key( $pt ), (array) ( $p['fields'][ $pt ] ?? array() ), (array) ( $p['labels'][ $pt ] ?? array() ) );
			if ( is_wp_error( $row ) ) {
				$row          = array( 'post_type' => $pt, 'error' => $row->get_error_message() );
				$result['ok'] = false;
			}
			$result['fields'][] = $row;
		}
	}

	foreach ( (array) ( $p['taxonomies'] ?? array() ) as $tax ) {
		if ( ! is_array( $tax ) ) {
			continue;
		}
		$slug = sanitize_key( $tax['slug'] ?? sanitize_title( $tax['name'] ?? '' ) );
		$row  = array( 'slug' => $slug );
		if ( isset( $before['taxonomies'][ $slug ] ) || taxonomy_exists( $slug ) ) {
			$row['existing'] = true;
		} else {
			$id = eg_pub_tax_create( $tax );
			if ( is_wp_error( $id ) ) {
				$row['error'] = $id->get_error_message();
				$result['taxonomies'][] = $row;
				$result['ok'] = false;
				continue;
			}
			$row['id'] = $id;
			$changed   = true;
		}
		if ( ! empty( $tax['terms'] ) ) {
			$row['terms'] = eg_pub_tax_terms( $slug, $tax['terms'] );
		}
		$result['taxonomies'][] = $row;
	}

	if ( ! empty( $p['entries'] ) ) {
		$result['entries'] = array();
		foreach ( (array) $p['entries'] as $entry ) {
			$row = is_array( $entry ) ? eg_pub_cpt_entry( $entry ) : new WP_Error( 'eg_entry_input', 'Entrada no válida.' );
			if ( is_wp_error( $row ) ) {
				$row          = array( 'slug' => $entry['slug'] ?? '', 'error' => $row->get_error_message() );
				$result['ok'] = false;
			}
			$result['entries'][] = $row;
		}
	}

	if ( ! empty( $p['listings'] ) ) {
		$result['listings'] = array();
		foreach ( (array) $p['listings'] as $listing ) {
			$row = is_array( $listing ) ? eg_pub_cpt_listing( $listing ) : new WP_Error( 'eg_listing_input', 'Listado no válido.' );
			if ( is_wp_error( $row ) ) {
				$row          = array( 'key' => $listing['key'] ?? '', 'error' => $row->get_error_message() );
				$result['ok'] = false;
			}
			$result['listings'][] = $row;
		}
	}

	if ( $changed ) {
		update_option( EG_PUB_OPTION_FLUSH, 1, false );
	}
	return new WP_REST_Response( $result, $result['ok'] ? 200 : 207 );
}

/**
 * Cambia la base de las URL (rewrite slug) de CPT ya registrados: `{"<post_type>": "<base>"}`.
 * Funciona con los CPT de CPT UI (opción cptui_post_types) y de JetEngine (ajuste avanzado rewrite_slug).
 * Regenera los enlaces permanentes en la petición siguiente y borra los indexables de Yoast de las entradas de ese
 * tipo para que el canonical y el sitemap salgan con la URL nueva. Con dry_run solo dice qué cambiaría.
 * Avisa si ya hay una página con esa ruta: no choca mientras el CPT no tenga archivo (has_archive).
 */
function eg_pub_cpt_rewrite( $map, $dry_run = false ) {
	global $wpdb;
	$out   = array( 'ok' => true, 'dry_run' => $dry_run, 'rewrite' => array() );
	$cptui = get_option( 'cptui_post_types', array() );
	$save  = false;
	foreach ( $map as $pt => $slug ) {
		$pt   = sanitize_key( $pt );
		$slug = trim( implode( '/', array_map( 'sanitize_title', explode( '/', (string) $slug ) ) ), '/' );
		$obj  = get_post_type_object( $pt );
		$row  = array( 'post_type' => $pt, 'slug' => $slug, 'before' => ( $obj && is_array( $obj->rewrite ) ) ? $obj->rewrite['slug'] : null );
		if ( ! $obj || '' === $slug ) {
			$row['error'] = $obj ? 'Falta la base nueva.' : 'Ese tipo de contenido no existe.';
			$out['ok']    = false;
			$out['rewrite'][] = $row;
			continue;
		}
		$page = get_page_by_path( $slug );
		if ( $page ) {
			$row['page'] = $page->ID;
			if ( $obj->has_archive ) {
				$row['warning'] = 'Hay una página con esa ruta y el CPT tiene archivo: la página dejaría de verse.';
			}
		}
		if ( is_array( $cptui ) && isset( $cptui[ $pt ] ) ) {
			$row['source'] = 'cptui';
			$cptui[ $pt ]['rewrite']      = 'true';
			$cptui[ $pt ]['rewrite_slug'] = $slug;
			$save                         = true;
		} elseif ( function_exists( 'jet_engine' ) && ! empty( jet_engine()->cpt ) && eg_pub_jet_cpt_rewrite( $pt, $slug, $dry_run ) ) {
			$row['source'] = 'jetengine';
		} else {
			$row['error'] = 'Este tipo de contenido no es de CPT UI ni de JetEngine: su base se cambia en el código que lo registra.';
			$out['ok']    = false;
			$out['rewrite'][] = $row;
			continue;
		}
		if ( ! $dry_run && defined( 'WPSEO_VERSION' ) ) {
			$table = $wpdb->prefix . 'yoast_indexable';
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
				$row['yoast_indexables'] = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE object_type = 'post' AND object_sub_type = %s", $pt ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
		}
		$out['rewrite'][] = $row;
	}
	if ( ! $dry_run ) {
		if ( $save ) {
			update_option( 'cptui_post_types', $cptui );
		}
		update_option( EG_PUB_OPTION_FLUSH, 1, false );
	}
	return $out;
}

/** Base de URL de un CPT de JetEngine (se guarda en sus ajustes avanzados). Devuelve false si no es de JetEngine. */
function eg_pub_jet_cpt_rewrite( $pt, $slug, $dry_run ) {
	foreach ( (array) jet_engine()->cpt->data->get_items() as $item ) {
		if ( $item['slug'] !== $pt ) {
			continue;
		}
		if ( ! $dry_run ) {
			$args                 = (array) jet_engine_safe_unserialize_array( $item['args'], 'eg_pub_jet_cpt_rewrite' );
			$args['rewrite']      = true;
			$args['rewrite_slug'] = $slug;
			global $wpdb;
			$wpdb->update( $wpdb->prefix . 'jet_post_types', array( 'args' => maybe_serialize( $args ) ), array( 'id' => (int) $item['id'] ) );
		}
		return true;
	}
	return false;
}

/** Campos de JetEngine de un CPT: nombre => definición. */
/**
 * Añade, cambia o quita campos de un CPT de JetEngine ya creado y cambia sus etiquetas. Escribe en la tabla de
 * JetEngine (jet_post_types) igual que su editor: meta_fields y labels serializados.
 */
function eg_pub_cpt_edit( $post_type, $fields, $labels ) {
	global $wpdb;
	$table = $wpdb->prefix . 'jet_post_types';
	$row   = $wpdb->get_row( $wpdb->prepare( "SELECT id, labels, meta_fields FROM {$table} WHERE slug = %s LIMIT 1", $post_type ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $row ) {
		return new WP_Error( 'eg_cpt_missing', 'No hay ningún CPT de JetEngine con el slug ' . $post_type . '.' );
	}
	$current = array_values( (array) jet_engine_safe_unserialize_array( $row['meta_fields'], 'eg_pub_cpt_edit' ) );
	$out     = array( 'post_type' => $post_type, 'added' => array(), 'updated' => array(), 'removed' => array(), 'labels' => false );

	foreach ( $fields as $f ) {
		$name = sanitize_key( $f['name'] ?? '' );
		if ( ! $name ) {
			continue;
		}
		$pos = null;
		foreach ( $current as $i => $c ) {
			if ( ( $c['name'] ?? '' ) === $name ) {
				$pos = $i;
				break;
			}
		}
		if ( ! empty( $f['remove'] ) ) {
			if ( null !== $pos ) {
				array_splice( $current, $pos, 1 );
				$out['removed'][] = $name;
			}
			continue;
		}
		$field = null !== $pos ? $current[ $pos ] : array(
			'title' => $name, 'name' => $name, 'object_type' => 'field', 'type' => 'text', 'width' => '100%',
			'id' => wp_rand( 10000, 99999 ), 'isNested' => false, 'is_nested' => false, 'options' => array(),
			'repeater-fields' => array(), 'is_required' => false, 'quick_editable' => false, 'description' => '',
			'args' => array(), 'conditions' => array(),
		);
		foreach ( array( 'title', 'description', 'width' ) as $key ) {
			if ( isset( $f[ $key ] ) ) {
				$field[ $key ] = sanitize_text_field( $f[ $key ] );
			}
		}
		if ( isset( $f['type'] ) ) {
			$field['type'] = sanitize_key( $f['type'] );
		}
		if ( 'gallery' === $field['type'] || 'media' === $field['type'] ) {
			$field['value_format'] = $field['value_format'] ?? 'id';
		}
		if ( isset( $f['options'] ) ) {
			$field['options'] = array();
			foreach ( (array) $f['options'] as $opt ) {
				$parts              = explode( '::', (string) $opt, 2 );
				$field['options'][] = array( 'key' => sanitize_key( $parts[0] ), 'value' => sanitize_text_field( $parts[1] ?? $parts[0] ), 'id' => wp_rand( 10000, 99999 ) );
			}
		}
		if ( null !== $pos ) {
			$current[ $pos ]  = $field;
			$out['updated'][] = $name;
		} else {
			$current[]      = $field;
			$out['added'][] = $name;
		}
	}

	$data = array( 'meta_fields' => maybe_serialize( array_values( $current ) ) );
	if ( $labels ) {
		$old            = (array) jet_engine_safe_unserialize_array( $row['labels'], 'eg_pub_cpt_edit' );
		$data['labels'] = maybe_serialize( array_merge( $old, array_map( 'sanitize_text_field', $labels ) ) );
		$out['labels']  = true;
	}
	if ( false === $wpdb->update( $table, $data, array( 'id' => (int) $row['id'] ) ) ) {
		return new WP_Error( 'eg_cpt_update', 'No se ha podido guardar el CPT: ' . $wpdb->last_error );
	}
	return $out;
}

function eg_pub_cpt_fields( $post_type ) {
	foreach ( (array) jet_engine()->cpt->data->get_items() as $item ) {
		if ( $item['slug'] === $post_type ) {
			$fields = (array) jet_engine_safe_unserialize_array( $item['meta_fields'], 'eg_pub_cpt_fields' );
			return array_column( $fields, null, 'name' );
		}
	}
	return array();
}

function eg_pub_cpt_meta_value( $field, $value ) {
	$type = $field['type'] ?? 'text';
	if ( in_array( $type, array( 'date', 'datetime', 'datetime-local' ), true ) && ! empty( $field['is_timestamp'] ) && ! is_numeric( $value ) ) {
		return '' === (string) $value ? '' : (string) strtotime( $value . ( 'date' === $type ? ' 00:00:00' : '' ) . ' UTC' );
	}
	if ( 'gallery' === $type ) {
		return implode( ',', array_map( 'absint', (array) $value ) );
	}
	if ( 'switcher' === $type ) {
		return filter_var( $value, FILTER_VALIDATE_BOOLEAN ) ? 'true' : 'false';
	}
	if ( 'number' === $type ) {
		return '' === (string) $value ? '' : (string) ( 0 + $value );
	}
	return is_array( $value ) ? $value : wp_kses_post( (string) $value );
}

/** Crea o actualiza una entrada de un CPT con sus campos de JetEngine y sus términos. */
function eg_pub_cpt_entry( $e ) {
	$type = sanitize_key( $e['post_type'] ?? '' );
	if ( ! $type || ! post_type_exists( $type ) ) {
		return new WP_Error( 'eg_entry_type', 'El tipo de contenido «' . $type . '» no existe.' );
	}
	$slug  = sanitize_title( $e['slug'] ?? ( $e['title'] ?? '' ) );
	$found = $slug ? get_posts( array( 'post_type' => $type, 'name' => $slug, 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 'suppress_filters' => true ) ) : array();
	$data  = array( 'post_type' => $type );
	foreach ( array( 'title' => 'post_title', 'content' => 'post_content', 'excerpt' => 'post_excerpt', 'status' => 'post_status', 'menu_order' => 'menu_order' ) as $in => $col ) {
		if ( isset( $e[ $in ] ) ) {
			$data[ $col ] = 'post_title' === $col ? sanitize_text_field( $e[ $in ] ) : ( 'menu_order' === $col ? (int) $e[ $in ] : ( 'post_status' === $col ? sanitize_key( $e[ $in ] ) : wp_kses_post( $e[ $in ] ) ) );
		}
	}
	if ( $found ) {
		$data['ID'] = (int) $found[0];
		$id         = wp_update_post( wp_slash( $data ), true );
	} else {
		$data['post_name']   = $slug;
		$data['post_status'] = $data['post_status'] ?? 'publish';
		$id                  = wp_insert_post( wp_slash( $data ), true );
	}
	if ( is_wp_error( $id ) ) {
		return $id;
	}
	$fields  = eg_pub_cpt_fields( $type );
	$unknown = array();
	foreach ( (array) ( $e['meta'] ?? array() ) as $key => $value ) {
		$key = sanitize_key( $key );
		if ( ! isset( $fields[ $key ] ) ) {
			$unknown[] = $key;
			continue;
		}
		update_post_meta( $id, $key, eg_pub_cpt_meta_value( $fields[ $key ], $value ) );
	}
	foreach ( (array) ( $e['terms'] ?? array() ) as $tax => $names ) {
		$tax = sanitize_key( $tax );
		if ( taxonomy_exists( $tax ) ) {
			wp_set_object_terms( $id, array_map( 'sanitize_text_field', (array) $names ), $tax );
		}
	}
	if ( ! empty( $e['featured_image'] ) ) {
		set_post_thumbnail( $id, absint( $e['featured_image'] ) );
	}
	return array( 'slug' => get_post_field( 'post_name', $id ), 'id' => (int) $id, 'created' => ! $found, 'link' => get_permalink( $id ) ) + ( $unknown ? array( 'unknown_meta' => $unknown ) : array() );
}

/** Crea o actualiza (por key) una plantilla de listado de JetEngine hecha con Elementor para las entradas de un CPT. */
function eg_pub_cpt_listing( $l ) {
	$key       = sanitize_key( $l['key'] ?? '' );
	$title     = sanitize_text_field( $l['title'] ?? '' );
	$post_type = sanitize_key( $l['post_type'] ?? '' );
	$elements  = $l['elements'] ?? null;
	if ( ! $key || ! $title || ! $post_type || ! is_array( $elements ) || ! $elements ) {
		return new WP_Error( 'eg_listing_input', 'Cada listado necesita key, title, post_type y elements (JSON de Elementor).' );
	}
	if ( ! post_type_exists( $post_type ) ) {
		return new WP_Error( 'eg_listing_type', 'El tipo de contenido «' . $post_type . '» no existe.' );
	}
	$found = get_posts( array( 'post_type' => 'jet-engine', 'post_status' => 'any', 'meta_key' => EG_PUB_META_LISTING_KEY, 'meta_value' => $key, 'numberposts' => 1, 'fields' => 'ids', 'suppress_filters' => true ) );
	$data  = array( 'post_type' => 'jet-engine', 'post_title' => $title, 'post_status' => 'publish' );
	if ( $found ) {
		$data['ID'] = (int) $found[0];
		$id         = wp_update_post( wp_slash( $data ), true );
	} else {
		$data['post_author'] = get_current_user_id();
		$id                  = wp_insert_post( wp_slash( $data ), true );
	}
	if ( is_wp_error( $id ) ) {
		return $id;
	}
	// Los mismos metadatos que guarda JetEngine al crear un listado desde el panel (fuente: entradas del CPT).
	$source = array( 'source' => 'posts', 'post_type' => $post_type, 'tax' => 'category' );
	update_post_meta( $id, EG_PUB_META_LISTING_KEY, $key );
	update_post_meta( $id, '_entry_type', 'listing' );
	update_post_meta( $id, '_listing_type', 'elementor' );
	update_post_meta( $id, '_listing_data', $source );
	update_post_meta( $id, '_elementor_page_settings', array_merge( (array) ( $l['settings'] ?? array() ), array(
		'listing_source'    => 'posts',
		'listing_post_type' => $post_type,
		'listing_tax'       => 'category',
		'repeater_source'   => '',
		'repeater_field'    => '',
		'repeater_option'   => '',
	) ) );
	update_post_meta( $id, '_elementor_template_type', 'jet-listing-items' );
	update_post_meta( $id, '_elementor_edit_mode', 'builder' );
	update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( eg_pub_template_ids( $elements ) ) ) );
	if ( defined( 'ELEMENTOR_VERSION' ) ) {
		update_post_meta( $id, '_elementor_version', ELEMENTOR_VERSION );
	}
	delete_post_meta( $id, '_elementor_css' );
	delete_post_meta( $id, '_elementor_element_cache' );
	return array( 'key' => $key, 'id' => (int) $id, 'created' => ! $found );
}

/**
 * Consultas del Query Builder de JetEngine (tabla jet_post_types, estado «query»). `$set` = true solo lista;
 * `{"<id>": {ajuste: valor}}` cambia esos ajustes dentro de la parte de su tipo (posts, terms, users…).
 * `{"new": {"copy_from": <id>, …}}` (o una lista de ellos) crea una consulta nueva copiando otra y aplicando los cambios.
 */
function eg_pub_jet_queries( $set, $dry_run, $full = false ) {
	global $wpdb;
	$table = $wpdb->prefix . 'jet_post_types';
	$keys  = array( 'post_type', 'posts_per_page', 'post_status', 'orderby', 'order', 'number', 'taxonomy', 'paged', 'offset' );
	$out   = array( 'ok' => true, 'dry_run' => $dry_run, 'queries' => array(), 'changed' => array() );
	$set   = is_array( $set ) ? $set : array();

	// Consultas nuevas copiando otra.
	if ( isset( $set['new'] ) ) {
		$news = is_array( $set['new'] ) && isset( $set['new'][0] ) ? $set['new'] : array( $set['new'] );
		unset( $set['new'] );
		$out['created'] = array();
		foreach ( $news as $n ) {
			$out['created'][] = eg_pub_jet_query_create( (array) $n, $dry_run );
		}
		foreach ( $out['created'] as $c ) {
			if ( empty( $c['ok'] ) ) {
				$out['ok'] = false;
			}
		}
	}

	$rows = $wpdb->get_results( "SELECT id, slug, labels, args FROM {$table} WHERE status = 'query' ORDER BY id", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( (array) $rows as $row ) {
		$args   = (array) jet_engine_safe_unserialize_array( $row['args'], 'eg_pub_jet_queries' );
		$labels = (array) jet_engine_safe_unserialize_array( $row['labels'], 'eg_pub_jet_queries' );
		$type   = (string) ( $args['query_type'] ?? '' );
		$id     = (string) (int) $row['id'];
		if ( isset( $set[ $id ] ) && is_array( $set[ $id ] ) && '' !== $type ) {
			$res  = eg_pub_jet_query_apply( $args, $set[ $id ] );
			$args = $res['args'];
			$data = array( 'args' => maybe_serialize( $args ) );
			if ( isset( $res['after']['_root.name'] ) && is_scalar( $res['after']['_root.name'] ) ) {
				$labels['name'] = (string) $res['after']['_root.name'];
				$data['labels'] = maybe_serialize( $labels );
			}
			if ( ! $dry_run ) {
				$wpdb->update( $table, $data, array( 'id' => (int) $row['id'] ) );
			}
			$out['changed'][] = array( 'id' => (int) $id, 'before' => (object) $res['before'], 'after' => (object) $res['after'] );
		}
		$part             = ( '' !== $type && isset( $args[ $type ] ) && is_array( $args[ $type ] ) ) ? $args[ $type ] : array();
		$out['queries'][] = array(
			'id'       => (int) $id,
			'name'     => (string) ( $labels['name'] ?? ( $args['name'] ?? $row['slug'] ) ),
			'type'     => $type,
			'settings' => (object) array_intersect_key( $part, array_flip( $keys ) ),
			'cache'    => (object) array_intersect_key( $args, array_flip( array( 'cache_query', 'cache_expires' ) ) ),
		);
		if ( $full ) {
			$out['queries'][ count( $out['queries'] ) - 1 ]['full'] = $args;
		}
	}
	$missing = array_values( array_diff( array_map( 'strval', array_keys( $set ) ), array_map( fn( $c ) => (string) $c['id'], $out['changed'] ) ) );
	if ( $missing ) {
		$out['missing'] = $missing;
	}
	if ( ( $out['changed'] || ! empty( $out['created'] ) ) && ! $dry_run && function_exists( 'rocket_clean_domain' ) ) {
		rocket_clean_domain();
	}
	return $out;
}

/**
 * Aplica cambios a los args de una consulta: las claves de primer nivel (caché, nombre, query_id…) van a la raíz;
 * el resto, a la parte de su tipo (posts, terms…). `_root` fuerza la raíz. Devuelve args, before y after.
 */
function eg_pub_jet_query_apply( array $args, array $changes ) {
	$root_keys = array( 'cache_query', 'cache_expires', 'name', 'description', 'query_id', 'api_access', 'api_access_cap', 'api_access_role', 'api_endpoint', 'api_namespace', 'api_path', 'show_preview', 'preview_page', 'preview_query_string' );
	$type      = (string) ( $args['query_type'] ?? '' );
	$part      = ( '' !== $type && isset( $args[ $type ] ) && is_array( $args[ $type ] ) ) ? $args[ $type ] : array();
	$root_set  = isset( $changes['_root'] ) && is_array( $changes['_root'] ) ? $changes['_root'] : array();
	$part_set  = array();
	foreach ( $changes as $k => $v ) {
		if ( '_root' === $k ) {
			continue;
		}
		$k = sanitize_key( $k );
		if ( in_array( $k, $root_keys, true ) || ( array_key_exists( $k, $args ) && ! is_array( $args[ $k ] ) && 'query_type' !== $k && $type !== $k && ! array_key_exists( $k, $part ) ) ) {
			$root_set[ $k ] = $v;
		} else {
			$part_set[ $k ] = $v;
		}
	}
	$before = array();
	foreach ( $part_set as $k => $v ) {
		if ( array_key_exists( $k, $part ) ) {
			$before[ $k ] = $part[ $k ];
		}
		$part[ $k ] = is_scalar( $v ) ? $v : (array) $v;
	}
	$after = $part_set;
	foreach ( $root_set as $k => $v ) {
		$k = sanitize_key( $k );
		if ( 'query_type' === $k || $type === $k ) {
			continue;
		}
		$before[ '_root.' . $k ] = $args[ $k ] ?? null;
		$args[ $k ]              = is_scalar( $v ) ? $v : (array) $v;
		$after[ '_root.' . $k ]  = $v;
	}
	if ( '' !== $type ) {
		$args[ $type ] = $part;
	}
	return array( 'args' => $args, 'before' => $before, 'after' => $after );
}

/**
 * Crea una consulta del Query Builder copiando la fila de `copy_from` y aplicando el resto de claves como cambios.
 * Comprueba que el query_id no lo use otra consulta.
 */
function eg_pub_jet_query_create( array $n, $dry_run ) {
	global $wpdb;
	$table = $wpdb->prefix . 'jet_post_types';
	$from  = (int) ( $n['copy_from'] ?? 0 );
	unset( $n['copy_from'] );
	if ( ! $from ) {
		return array( 'ok' => false, 'error' => 'Falta copy_from (id de la consulta a copiar).' );
	}
	$src = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d AND status = 'query'", $from ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $src ) {
		return array( 'ok' => false, 'copy_from' => $from, 'error' => 'No existe ninguna consulta con ese id.' );
	}
	$args   = (array) jet_engine_safe_unserialize_array( $src['args'], 'eg_pub_jet_query_create' );
	$labels = (array) jet_engine_safe_unserialize_array( $src['labels'], 'eg_pub_jet_query_create' );
	if ( '' === (string) ( $args['query_type'] ?? '' ) ) {
		return array( 'ok' => false, 'copy_from' => $from, 'error' => 'La consulta de origen no tiene tipo.' );
	}
	$res  = eg_pub_jet_query_apply( $args, $n );
	$args = $res['args'];

	// Nombre: el indicado o «<origen> (copia)».
	$name = isset( $n['name'] ) && is_scalar( $n['name'] ) ? (string) $n['name'] : ( (string) ( $labels['name'] ?? ( $args['name'] ?? 'Consulta' ) ) . ' (copia)' );
	$labels['name'] = $name;
	$args['name']   = $name;

	// query_id único: si no se da, se quita para no duplicar el de la consulta de origen.
	$qid = isset( $n['query_id'] ) && is_scalar( $n['query_id'] ) ? sanitize_key( (string) $n['query_id'] ) : '';
	if ( '' === $qid ) {
		unset( $args['query_id'] );
	} else {
		$args['query_id'] = $qid;
		foreach ( (array) $wpdb->get_results( "SELECT id, args FROM {$table} WHERE status = 'query'", ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$a = (array) jet_engine_safe_unserialize_array( $r['args'], 'eg_pub_jet_query_create' );
			if ( isset( $a['query_id'] ) && (string) $a['query_id'] === $qid ) {
				return array( 'ok' => false, 'copy_from' => $from, 'error' => 'El query_id «' . $qid . '» ya lo usa la consulta ' . (int) $r['id'] . '.', 'existing_id' => (int) $r['id'] );
			}
		}
	}

	$row = $src;
	unset( $row['id'] );
	$row['labels'] = maybe_serialize( $labels );
	$row['args']   = maybe_serialize( $args );
	$out           = array( 'ok' => true, 'copy_from' => $from, 'name' => $name, 'query_id' => $args['query_id'] ?? null, 'changes' => (object) $res['after'] );
	if ( $dry_run ) {
		$out['id'] = null;
		return $out;
	}
	if ( false === $wpdb->insert( $table, $row ) ) {
		return array( 'ok' => false, 'copy_from' => $from, 'error' => 'No se pudo guardar: ' . $wpdb->last_error );
	}
	$out['id'] = (int) $wpdb->insert_id;
	return $out;
}

/**
 * JetMenu: opción «Usar caché de plantillas» (use-template-cache en jet_menu_options) y vaciado de esa caché.
 * `$value` true|false cambia la opción y vacía; "clear" solo vacía.
 */
function eg_pub_jetmenu_cache( $value, $dry_run ) {
	global $wpdb;
	if ( ! function_exists( 'jet_menu' ) && ! class_exists( 'Jet_Menu' ) ) {
		return array( 'ok' => false, 'error' => 'JetMenu no está activo en esta web.' );
	}
	$opt_key = 'jet_menu_options';
	$opts    = get_option( $opt_key, array() );
	$opts    = is_array( $opts ) ? $opts : array();
	$before  = $opts['use-template-cache'] ?? null;
	$out     = array( 'ok' => true, 'dry_run' => $dry_run, 'option' => $opt_key, 'before' => $before, 'after' => $before, 'cleared' => array() );

	if ( 'clear' !== $value ) {
		$on           = filter_var( $value, FILTER_VALIDATE_BOOLEAN );
		$new          = $on ? 'true' : 'false';
		$out['after'] = $new;
		if ( ! $dry_run && $new !== $before ) {
			$opts['use-template-cache'] = $new;
			update_option( $opt_key, $opts );
		}
	}
	if ( $dry_run ) {
		return $out;
	}

	// Caché de plantillas de JetMenu (módulo Jet_Cache, según versión).
	$managers = array();
	foreach ( array( '\Jet_Cache\Manager', '\Jet_Menu\Jet_Cache\Manager', 'Jet_Cache' ) as $cls ) {
		if ( class_exists( $cls ) && method_exists( $cls, 'get_instance' ) ) {
			$managers[ $cls ] = call_user_func( array( $cls, 'get_instance' ) );
		}
	}
	if ( function_exists( 'jet_menu' ) ) {
		foreach ( array( 'jet_cache', 'cache_manager', 'cache' ) as $prop ) {
			if ( isset( jet_menu()->$prop ) && is_object( jet_menu()->$prop ) ) {
				$managers[ 'jet_menu()->' . $prop ] = jet_menu()->$prop;
			}
		}
	}
	foreach ( $managers as $name => $m ) {
		foreach ( array( $m, $m->db_manager ?? null ) as $target ) {
			if ( is_object( $target ) && method_exists( $target, 'delete_cache_by_source' ) ) {
				try {
					$target->delete_cache_by_source( 'jet-menu' );
					$out['cleared'][] = $name . '::delete_cache_by_source';
				} catch ( \Throwable $e ) {
					$out['errors'][] = $name . ': ' . $e->getMessage();
				}
				break;
			}
		}
	}
	// Transitorios de JetMenu que pudieran quedar.
	$n = $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_jet\\_menu%' OR option_name LIKE '\\_transient\\_timeout\\_jet\\_menu%' OR option_name LIKE '\\_transient\\_jet-menu%' OR option_name LIKE '\\_transient\\_timeout\\_jet-menu%'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( $n ) {
		$out['cleared'][] = 'transients:' . (int) $n;
	}
	wp_cache_flush();
	if ( function_exists( 'rocket_clean_domain' ) ) {
		rocket_clean_domain();
		$out['cleared'][] = 'wp-rocket';
	}
	return $out;
}
