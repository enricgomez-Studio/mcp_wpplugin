<?php
/**
 * Textos SEO de la biblioteca de medios (tipología Gestión de la web):
 *   POST /wp-json/eg/v1/media-seo
 *
 *   Lectura (sin items):
 *     page (1…), per_page (1-100, 50), lang ("all" por defecto, o "es", "ca"…), sin_alt (true: solo las que no
 *     tienen alt), ids ([…] en vez de paginar).
 *     → {ok, total, page, per_page, pages, items: [{id, lang, trid, file, url, title, alt, caption, description,
 *        width, height, bytes, mime, parent}]}
 *   Escritura:
 *     items [{id, title?, alt?, caption?, description?}] (hasta 50; solo cambia los campos que vienen; "" los vacía,
 *     también el alt). dry_run: true para ver antes y después sin guardar.
 *     → {ok, dry_run, cambiados, items: [{id, lang, antes: {…}, despues: {…}}], errores: [{id, error}]}
 *
 * Cualquier idioma: cada adjunto se escribe tal cual, el de catalán también. Escribe directamente en la base de
 * datos (sin wp_update_post ni update_post_meta) para que WPML no lance traducciones ni copie textos a otros
 * idiomas. No toca ficheros, slugs ni fechas.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'eg_pub_modules', function ( $modules ) {
	$modules['media-seo'] = array( 'type' => 'gestion', 'routes' => array( 'media-seo' ) );
	return $modules;
} );

add_action( 'rest_api_init', function () {
	if ( ! eg_pub_module_enabled( 'media-seo' ) ) {
		return;
	}
	register_rest_route( 'eg/v1', '/media-seo', array(
		'methods'             => 'POST',
		'callback'            => 'eg_pub_media_seo_handle',
		'permission_callback' => eg_pub_module_permission( 'upload_files' ),
	) );
} );

/** Idioma y grupo de traducción de WPML de un adjunto ('' y null sin WPML). */
function eg_pub_media_seo_lang( $id ) {
	$d = apply_filters( 'wpml_element_language_details', null, array( 'element_id' => $id, 'element_type' => 'attachment' ) );
	return array(
		'lang' => is_object( $d ) && ! empty( $d->language_code ) ? (string) $d->language_code : '',
		'trid' => is_object( $d ) && ! empty( $d->trid ) ? (int) $d->trid : null,
	);
}

/** Los textos actuales de un adjunto, leídos sin caché ni filtros. */
function eg_pub_media_seo_texts( $id ) {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT post_title, post_excerpt, post_content FROM {$wpdb->posts} WHERE ID = %d", $id ), ARRAY_A );
	$alt = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_wp_attachment_image_alt' ORDER BY meta_id LIMIT 1", $id ) );
	return array(
		'title'       => (string) ( $row['post_title'] ?? '' ),
		'alt'         => (string) $alt,
		'caption'     => (string) ( $row['post_excerpt'] ?? '' ),
		'description' => (string) ( $row['post_content'] ?? '' ),
	);
}

function eg_pub_media_seo_item( $id ) {
	$meta = wp_get_attachment_metadata( $id );
	$path = get_attached_file( $id, true );
	$l    = eg_pub_media_seo_lang( $id );
	return array(
		'id'     => (int) $id,
		'lang'   => $l['lang'],
		'trid'   => $l['trid'],
		'file'   => is_array( $meta ) && ! empty( $meta['file'] ) ? (string) $meta['file'] : (string) get_post_meta( $id, '_wp_attached_file', true ),
		'url'    => (string) wp_get_attachment_url( $id ),
	) + eg_pub_media_seo_texts( $id ) + array(
		'width'  => is_array( $meta ) ? (int) ( $meta['width'] ?? 0 ) : 0,
		'height' => is_array( $meta ) ? (int) ( $meta['height'] ?? 0 ) : 0,
		'bytes'  => ( $path && is_file( $path ) ) ? (int) filesize( $path ) : ( is_array( $meta ) ? (int) ( $meta['filesize'] ?? 0 ) : 0 ),
		'mime'   => (string) get_post_mime_type( $id ),
		'parent' => (int) wp_get_post_parent_id( $id ),
	);
}

function eg_pub_media_seo_handle( WP_REST_Request $r ) {
	global $wpdb;
	$p = (array) $r->get_json_params() + (array) $r->get_body_params();

	if ( empty( $p['items'] ) ) {
		$per  = max( 1, min( 100, (int) ( $p['per_page'] ?? 50 ) ) );
		$page = max( 1, (int) ( $p['page'] ?? 1 ) );
		$lang = sanitize_key( (string) ( $p['lang'] ?? 'all' ) );
		$args = array(
			'post_type'        => 'attachment',
			'post_status'      => 'inherit',
			'post_mime_type'   => 'image',
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'posts_per_page'   => $per,
			'paged'            => $page,
			'fields'           => 'ids',
			'suppress_filters' => true, // Todos los idiomas: sin el filtro de WPML.
		);
		if ( ! empty( $p['ids'] ) ) {
			$args['post__in']       = array_map( 'intval', (array) $p['ids'] );
			$args['posts_per_page'] = -1;
		}
		if ( 'all' !== $lang && '' !== $lang && defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT element_id FROM {$wpdb->prefix}icl_translations WHERE element_type = 'post_attachment' AND language_code = %s", $lang ) );
			$args['post__in'] = isset( $args['post__in'] ) ? array_values( array_intersect( $args['post__in'], array_map( 'intval', $ids ) ) ) : array_map( 'intval', $ids );
			if ( ! $args['post__in'] ) {
				$args['post__in'] = array( 0 );
			}
		}
		if ( ! empty( $p['sin_alt'] ) ) {
			$args['meta_query'] = array(
				'relation' => 'OR',
				array( 'key' => '_wp_attachment_image_alt', 'compare' => 'NOT EXISTS' ),
				array( 'key' => '_wp_attachment_image_alt', 'value' => '' ),
			);
		}
		$q = new WP_Query( $args );
		return rest_ensure_response( array(
			'ok'       => true,
			'total'    => (int) $q->found_posts,
			'page'     => $page,
			'per_page' => $per,
			'pages'    => ! empty( $p['ids'] ) ? 1 : (int) $q->max_num_pages,
			'items'    => array_map( 'eg_pub_media_seo_item', $q->posts ),
		) );
	}

	$items = array_values( (array) $p['items'] );
	if ( count( $items ) > 50 ) {
		return eg_pub_error( 'eg_media_seo', 'Como mucho 50 elementos por llamada.' );
	}
	$dry    = ! empty( $p['dry_run'] );
	$out    = array();
	$errors = array();
	$fields = array( 'title' => 'post_title', 'caption' => 'post_excerpt', 'description' => 'post_content' );
	foreach ( $items as $it ) {
		$it = (array) $it;
		$id = (int) ( $it['id'] ?? 0 );
		if ( ! $id || 'attachment' !== get_post_type( $id ) ) {
			$errors[] = array( 'id' => $id, 'error' => 'No es un adjunto.' );
			continue;
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			$errors[] = array( 'id' => $id, 'error' => 'El usuario del plugin no puede editar este adjunto.' );
			continue;
		}
		$before = eg_pub_media_seo_texts( $id );
		$after  = $before;
		foreach ( array( 'title', 'alt', 'caption' ) as $k ) {
			if ( array_key_exists( $k, $it ) ) {
				$after[ $k ] = sanitize_text_field( (string) $it[ $k ] );
			}
		}
		if ( array_key_exists( 'description', $it ) ) {
			$after['description'] = wp_kses_post( (string) $it['description'] );
		}
		if ( $after === $before ) {
			continue;
		}
		if ( ! $dry ) {
			$cols = array();
			foreach ( $fields as $k => $col ) {
				if ( $after[ $k ] !== $before[ $k ] ) {
					$cols[ $col ] = $after[ $k ];
				}
			}
			if ( $cols ) {
				$wpdb->update( $wpdb->posts, $cols, array( 'ID' => $id ) );
			}
			if ( $after['alt'] !== $before['alt'] ) {
				$has = $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_wp_attachment_image_alt' LIMIT 1", $id ) );
				if ( $has ) {
					$wpdb->update( $wpdb->postmeta, array( 'meta_value' => $after['alt'] ), array( 'post_id' => $id, 'meta_key' => '_wp_attachment_image_alt' ) );
				} else {
					$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $id, 'meta_key' => '_wp_attachment_image_alt', 'meta_value' => $after['alt'] ) );
				}
				wp_cache_delete( $id, 'post_meta' );
			}
			clean_post_cache( $id );
		}
		$out[] = array( 'id' => $id, 'lang' => eg_pub_media_seo_lang( $id )['lang'], 'antes' => $before, 'despues' => $after );
	}
	return rest_ensure_response( array(
		'ok'        => true,
		'dry_run'   => $dry,
		'cambiados' => count( $out ),
		'items'     => $out,
		'errores'   => $errors,
	) );
}
