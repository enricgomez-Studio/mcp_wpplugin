<?php
/**
 * Productos variables y traducciones para POST /product (tipología WooCommerce). Campos de set y langs:
 *   attributes      {"pa_medidas": ["Petit (6)", "Gran (12)"], "pa_alergenos-contiene": ["gluten"]}: atributos globales
 *                   del producto (nombre o slug de cada término; los que falten se crean y, con WPML, se traducen al
 *                   idioma del producto). Sustituye los valores de esos atributos y deja los demás como estén.
 *                   Con langs.<idioma>.attributes se dan los nombres traducidos, en el mismo orden.
 *   variation       ["pa_medidas"]: atributos que se usan para las variaciones.
 *   variations      [{"attributes": {"pa_medidas": "Petit (6)"}, "regular_price": "16.50", "sale_price"?, "sku"?,
 *                   "stock_status"?, "weight"?}]: convierte el producto en variable y deja exactamente estas
 *                   variaciones (actualiza las que coinciden, crea las que faltan y borra las sobrantes).
 *   addons          campos de WooCommerce Product Add-ons ([{"name": "Bizcocho", "type": "multiple_choice",
 *                   "display": "select", "required": 1, "options": [{"label": "Vainilla", "price": "", "price_type":
 *                   "flat_fee"}]}]); los guarda en _product_addons y pone _product_addons_exclude_global = 1.
 *                   [] los quita. Con langs.<idioma>.addons se dan los textos traducidos.
 * translate_to     "ca" o ["ca", "en"] (al nivel de create/set): crea con WPML la traducción de cada producto
 *                  elegido que aún no la tenga (copia del original enlazada a él, en borrador), y le aplica set y
 *                  langs.<idioma>. Categorías y etiquetas de la copia pasan a su traducción en ese idioma.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Idioma por defecto de WPML, o ''. */
function eg_pub_wc_default_lang() {
	return (string) apply_filters( 'wpml_default_language', '' );
}

/**
 * Término de $tax para $value (slug o nombre) en el idioma $lang. Si no existe lo crea (en $dry_run solo lo dice).
 * $tr_name es el nombre traducido que se usa al crear la traducción del término. Devuelve el ID o 0.
 */
function eg_pub_wc_attr_term( $tax, $value, $lang, $tr_name, $dry_run, &$notes ) {
	global $wpdb;
	$value   = trim( (string) $value );
	$default = eg_pub_wc_default_lang();
	if ( '' === $value ) {
		return 0;
	}
	// Buscar sin el filtro de idioma de WPML: por slug y por nombre.
	$ids = $wpdb->get_col( $wpdb->prepare(
		"SELECT t.term_id FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s AND ( t.slug = %s OR t.name = %s ) ORDER BY t.term_id",
		$tax,
		sanitize_title( $value ),
		$value
	) );
	$term_id = 0;
	foreach ( array_map( 'intval', $ids ) as $id ) {
		$t_lang = apply_filters( 'wpml_element_language_code', null, array( 'element_id' => $id, 'element_type' => $tax ) );
		if ( ! $t_lang || ! $lang || $t_lang === $lang ) {
			return $id;
		}
		if ( ! $term_id && ( ! $default || $t_lang === $default ) ) {
			$term_id = $id; // Término en el idioma por defecto: se busca o crea su traducción.
		}
	}
	if ( ! $term_id && $ids ) {
		$term_id = (int) $ids[0];
	}
	if ( ! $term_id ) {
		if ( $dry_run ) {
			$notes[] = 'se crearía el término «' . $value . '» en ' . $tax;
			return 0;
		}
		$made = wp_insert_term( $value, $tax );
		if ( is_wp_error( $made ) ) {
			$notes[] = $tax . ' «' . $value . '»: ' . $made->get_error_message();
			return 0;
		}
		$term_id = (int) $made['term_id'];
		if ( $default ) {
			do_action( 'wpml_set_element_language_details', array( 'element_id' => (int) $made['term_taxonomy_id'], 'element_type' => 'tax_' . $tax, 'trid' => false, 'language_code' => $default ) );
		}
	}
	if ( ! $lang || ! $default || $lang === $default ) {
		return $term_id;
	}
	$tr = (int) apply_filters( 'wpml_object_id', $term_id, $tax, false, $lang );
	if ( $tr && $tr !== $term_id ) {
		return $tr;
	}
	if ( $dry_run ) {
		$notes[] = 'se crearía la traducción (' . $lang . ') del término «' . $value . '» en ' . $tax;
		return 0;
	}
	$base = get_term( $term_id, $tax );
	$name = '' !== trim( (string) $tr_name ) ? trim( (string) $tr_name ) : $base->name;
	$made = wp_insert_term( $name, $tax, array( 'slug' => sanitize_title( $name ) === $base->slug ? $base->slug . '-' . $lang : sanitize_title( $name ) ) );
	if ( is_wp_error( $made ) ) {
		$existing = $made->get_error_data( 'term_exists' );
		if ( ! $existing ) {
			$notes[] = $tax . ' «' . $name . '» (' . $lang . '): ' . $made->get_error_message();
			return $term_id;
		}
		$made = array( 'term_id' => (int) $existing, 'term_taxonomy_id' => (int) get_term( (int) $existing, $tax )->term_taxonomy_id );
	}
	$trid = apply_filters( 'wpml_element_trid', null, (int) $base->term_taxonomy_id, 'tax_' . $tax );
	do_action( 'wpml_set_element_language_details', array( 'element_id' => (int) $made['term_taxonomy_id'], 'element_type' => 'tax_' . $tax, 'trid' => $trid, 'language_code' => $lang, 'source_language_code' => $default ) );
	return (int) $made['term_id'];
}

/** Copia del producto $id en $lang, enlazada con WPML. Devuelve el ID nuevo o WP_Error. */
function eg_pub_wc_translate_product( $id, $lang ) {
	if ( ! class_exists( 'WC_Admin_Duplicate_Product' ) ) {
		require_once WC()->plugin_path() . '/includes/admin/class-wc-admin-duplicate-product.php';
	}
	$source = wc_get_product( $id );
	if ( ! $source ) {
		return new WP_Error( 'eg_translate', 'no encuentro el producto ' . $id );
	}
	$src_lang = apply_filters( 'wpml_element_language_code', null, array( 'element_id' => $id, 'element_type' => 'post_product' ) );
	$copy     = ( new WC_Admin_Duplicate_Product() )->product_duplicate( $source );
	$copy->set_name( $source->get_name() );
	$copy->set_slug( '' );
	$copy->set_status( 'draft' );
	try {
		$copy->set_sku( $source->get_sku( 'edit' ) ); // Con WPML la traducción comparte el SKU.
	} catch ( Exception $e ) {
		unset( $e );
	}
	$copy->save();
	$new  = $copy->get_id();
	$trid = apply_filters( 'wpml_element_trid', null, $id, 'post_product' );
	do_action( 'wpml_set_element_language_details', array( 'element_id' => $new, 'element_type' => 'post_product', 'trid' => $trid, 'language_code' => $lang, 'source_language_code' => $src_lang ? $src_lang : null ) );
	// Categorías y etiquetas: su traducción en el idioma nuevo (si existe).
	foreach ( array( 'product_cat', 'product_tag' ) as $tax ) {
		$terms = wp_get_object_terms( $new, $tax, array( 'fields' => 'ids', 'suppress_filters' => true ) );
		if ( is_wp_error( $terms ) || ! $terms ) {
			continue;
		}
		$mapped = array_map( function ( $t ) use ( $tax, $lang ) {
			return (int) apply_filters( 'wpml_object_id', (int) $t, $tax, true, $lang );
		}, $terms );
		wp_set_object_terms( $new, array_values( array_unique( $mapped ) ), $tax );
	}
	// Las variaciones copiadas también pasan al idioma nuevo (se reconcilian luego con variations).
	foreach ( $copy->get_children() as $child ) {
		do_action( 'wpml_set_element_language_details', array( 'element_id' => $child, 'element_type' => 'post_product_variation', 'trid' => false, 'language_code' => $lang ) );
	}
	return $new;
}

/** Normaliza la lista de add-ons al formato de WooCommerce Product Add-ons. */
function eg_pub_wc_addons_normalize( $addons ) {
	$out = array();
	foreach ( array_values( (array) $addons ) as $pos => $a ) {
		if ( ! is_array( $a ) || '' === trim( (string) ( $a['name'] ?? '' ) ) ) {
			continue;
		}
		$options = array();
		foreach ( (array) ( $a['options'] ?? array() ) as $o ) {
			$o         = (array) $o;
			$options[] = array(
				'label'      => sanitize_text_field( (string) ( $o['label'] ?? '' ) ),
				'price'      => '' === (string) ( $o['price'] ?? '' ) ? '' : wc_format_decimal( str_replace( ',', '.', (string) $o['price'] ) ),
				'image'      => (string) ( $o['image'] ?? '' ),
				'price_type' => sanitize_key( (string) ( $o['price_type'] ?? 'flat_fee' ) ),
			);
		}
		$out[] = array_merge(
			array(
				'name'               => sanitize_text_field( (string) $a['name'] ),
				'title_format'       => 'label',
				'description_enable' => 0,
				'description'        => '',
				'type'               => 'multiple_choice',
				'display'            => 'select',
				'position'           => $pos,
				'required'           => 0,
				'restrictions'       => 0,
				'restrictions_type'  => 'any_text',
				'adjust_price'       => 0,
				'price_type'         => 'flat_fee',
				'price'              => '',
				'min'                => 0,
				'max'                => 0,
			),
			array_intersect_key( $a, array_flip( array( 'title_format', 'description_enable', 'description', 'type', 'display', 'required', 'restrictions', 'restrictions_type', 'adjust_price', 'price_type', 'price', 'min', 'max' ) ) ),
			array( 'options' => $options, 'position' => $pos )
		);
	}
	return $out;
}

/**
 * Aplica attributes, variations y addons de $c al producto $id (idioma $lang). Guarda salvo $dry_run.
 * Devuelve los cambios para la fila del producto.
 */
function eg_pub_wc_variable_apply( $id, $c, $lang, $dry_run, &$notes ) {
	$changes = array();
	if ( ! isset( $c['attributes'] ) && ! isset( $c['variations'] ) && ! isset( $c['addons'] ) ) {
		return $changes;
	}
	$product = wc_get_product( $id );
	if ( ! $product ) {
		return $changes;
	}

	// Add-ons (Product Add-ons): metadatos del producto.
	if ( isset( $c['addons'] ) ) {
		$addons = eg_pub_wc_addons_normalize( $c['addons'] );
		$old    = get_post_meta( $id, '_product_addons', true );
		if ( wp_json_encode( $old ) !== wp_json_encode( $addons ) ) {
			$changes['addons'] = array( 'before' => is_array( $old ) ? count( $old ) : 0, 'after' => wp_list_pluck( $addons, 'name' ) );
			if ( ! $dry_run ) {
				update_post_meta( $id, '_product_addons', $addons );
				update_post_meta( $id, '_product_addons_exclude_global', $addons ? 1 : 0 );
			}
		}
	}

	// Atributos globales.
	$var_taxes = array_map( 'sanitize_key', (array) ( $c['variation'] ?? array() ) );
	if ( isset( $c['variations'] ) && ! $var_taxes ) {
		foreach ( (array) $c['variations'] as $v ) {
			$var_taxes = array_merge( $var_taxes, array_map( 'sanitize_key', array_keys( (array) ( $v['attributes'] ?? array() ) ) ) );
		}
		$var_taxes = array_values( array_unique( $var_taxes ) );
	}
	$tr_names = is_array( $c['_tr_attributes'] ?? null ) ? $c['_tr_attributes'] : array();
	$attrs    = $product->get_attributes( 'edit' );
	$attr_log = array();
	foreach ( (array) ( $c['attributes'] ?? array() ) as $tax => $values ) {
		$tax = sanitize_key( $tax );
		if ( ! taxonomy_exists( $tax ) || ! wc_attribute_taxonomy_id_by_name( $tax ) ) {
			$notes[] = $id . ': no existe el atributo global ' . $tax;
			continue;
		}
		$term_ids = array();
		foreach ( array_values( (array) $values ) as $i => $value ) {
			$tr = $tr_names[ $tax ][ $i ] ?? '';
			$t  = eg_pub_wc_attr_term( $tax, $value, $lang, $tr, $dry_run, $notes );
			if ( $t ) {
				$term_ids[] = $t;
			}
		}
		$attr = new WC_Product_Attribute();
		$attr->set_id( wc_attribute_taxonomy_id_by_name( $tax ) );
		$attr->set_name( $tax );
		$attr->set_options( $term_ids );
		$attr->set_position( isset( $attrs[ $tax ] ) ? $attrs[ $tax ]->get_position() : count( $attrs ) );
		$attr->set_visible( true );
		$attr->set_variation( in_array( $tax, $var_taxes, true ) );
		$before           = isset( $attrs[ $tax ] ) ? $attrs[ $tax ]->get_options() : array();
		$attrs[ $tax ]    = $attr;
		$attr_log[ $tax ] = array( 'before' => $before, 'after' => $term_ids );
	}
	foreach ( $var_taxes as $tax ) {
		if ( isset( $attrs[ $tax ] ) && ! $attrs[ $tax ]->get_variation() ) {
			$attrs[ $tax ]->set_variation( true );
		}
	}
	if ( $attr_log ) {
		$changes['attributes'] = $attr_log;
	}

	if ( ! isset( $c['variations'] ) ) {
		if ( ! $dry_run && $attr_log ) {
			$product->set_attributes( $attrs );
			$product->save();
		}
		return $changes;
	}

	// Convertir en variable.
	if ( ! $product->is_type( 'variable' ) ) {
		$changes['type'] = array( 'before' => $product->get_type(), 'after' => 'variable' );
		if ( $dry_run ) {
			$changes['variations'] = array( 'create' => count( (array) $c['variations'] ) );
			return $changes;
		}
		$classname = WC_Product_Factory::get_product_classname( $id, 'variable' );
		$product   = new $classname( $id );
		wp_set_object_terms( $id, 'variable', 'product_type' );
	}
	$product->set_attributes( $attrs );
	if ( ! $dry_run ) {
		$product->save();
	}

	// Variaciones: clave = combinación de slugs (en el idioma del producto).
	$slug_of = function ( $tax, $value ) use ( $lang, $dry_run, &$notes, $id ) {
		$t = eg_pub_wc_attr_term( $tax, $value, $lang, '', true, $notes );
		if ( ! $t ) {
			return sanitize_title( (string) $value );
		}
		$term = get_term( $t, $tax );
		return $term && ! is_wp_error( $term ) ? $term->slug : sanitize_title( (string) $value );
	};
	$existing = array();
	foreach ( $product->get_children() as $child_id ) {
		$v = wc_get_product( $child_id );
		if ( ! $v ) {
			continue;
		}
		$key = array();
		foreach ( $v->get_attributes( 'edit' ) as $tax => $slug ) {
			$key[ $tax ] = $slug;
		}
		ksort( $key );
		$existing[ wp_json_encode( $key ) ] = $v;
	}
	$keep = array();
	$log  = array( 'created' => 0, 'updated' => 0, 'deleted' => 0, 'list' => array() );
	foreach ( array_values( (array) $c['variations'] ) as $menu_order => $spec ) {
		$spec = (array) $spec;
		$key  = array();
		foreach ( (array) ( $spec['attributes'] ?? array() ) as $tax => $value ) {
			$tax         = sanitize_key( $tax );
			$key[ $tax ] = $slug_of( $tax, $value );
		}
		ksort( $key );
		$k = wp_json_encode( $key );
		$v = $existing[ $k ] ?? null;
		if ( $dry_run ) {
			$log[ $v ? 'updated' : 'created' ]++;
			$log['list'][] = array( 'attributes' => $key, 'regular_price' => $spec['regular_price'] ?? null );
			if ( $v ) {
				$keep[] = $v->get_id();
			}
			continue;
		}
		if ( ! $v ) {
			$v = new WC_Product_Variation();
			$v->set_parent_id( $id );
			$v->set_attributes( $key );
			$v->set_status( 'publish' );
			$log['created']++;
		} else {
			$log['updated']++;
		}
		$v->set_menu_order( $menu_order );
		foreach ( array( 'regular_price', 'sale_price', 'weight' ) as $f ) {
			if ( array_key_exists( $f, $spec ) ) {
				$val = (string) $spec[ $f ];
				$v->{'set_' . $f}( '' === $val ? '' : wc_format_decimal( str_replace( ',', '.', $val ) ) );
			}
		}
		if ( ! empty( $spec['stock_status'] ) ) {
			$v->set_stock_status( sanitize_key( $spec['stock_status'] ) );
		}
		if ( array_key_exists( 'sku', $spec ) ) {
			$sku = sanitize_text_field( (string) $spec['sku'] );
			if ( '' === $sku || wc_product_has_unique_sku( $v->get_id(), $sku ) ) {
				try {
					$v->set_sku( $sku );
				} catch ( Exception $e ) {
					$notes[] = $id . ': SKU ' . $sku . ': ' . $e->getMessage();
				}
			} else {
				$notes[] = $id . ': el SKU ' . $sku . ' ya lo usa otro producto';
			}
		}
		$v->save();
		if ( $lang ) {
			$v_lang = apply_filters( 'wpml_element_language_code', null, array( 'element_id' => $v->get_id(), 'element_type' => 'post_product_variation' ) );
			if ( $v_lang !== $lang ) {
				do_action( 'wpml_set_element_language_details', array( 'element_id' => $v->get_id(), 'element_type' => 'post_product_variation', 'trid' => false, 'language_code' => $lang ) );
			}
		}
		$keep[]        = $v->get_id();
		$log['list'][] = array( 'id' => $v->get_id(), 'attributes' => $key, 'regular_price' => $v->get_regular_price( 'edit' ) );
	}
	foreach ( $existing as $v ) {
		if ( ! in_array( $v->get_id(), $keep, true ) ) {
			$log['deleted']++;
			if ( ! $dry_run ) {
				$v->delete( true );
			}
		}
	}
	if ( ! $dry_run ) {
		WC_Product_Variable::sync( $id );
		wc_delete_product_transients( $id );
	}
	$changes['variations'] = $log;
	return $changes;
}

/**
 * Enlaza con WPML las variaciones de cada traducción con las del original que tienen la misma combinación
 * (traduciendo los slugs de los términos), como hace WooCommerce Multilingual.
 */
function eg_pub_wc_link_variations( $ids ) {
	$default = eg_pub_wc_default_lang();
	if ( ! $default ) {
		return;
	}
	foreach ( $ids as $id ) {
		$lang = apply_filters( 'wpml_element_language_code', null, array( 'element_id' => $id, 'element_type' => 'post_product' ) );
		$orig = (int) apply_filters( 'wpml_object_id', $id, 'product', false, $default );
		if ( ! $lang || $lang === $default || ! $orig || $orig === $id ) {
			continue;
		}
		$p_tr = wc_get_product( $id );
		$p_or = wc_get_product( $orig );
		if ( ! $p_tr || ! $p_or || ! $p_tr->is_type( 'variable' ) || ! $p_or->is_type( 'variable' ) ) {
			continue;
		}
		$by_key = array();
		foreach ( $p_or->get_children() as $child ) {
			$v = wc_get_product( $child );
			if ( $v ) {
				$key = $v->get_attributes( 'edit' );
				ksort( $key );
				$by_key[ wp_json_encode( $key ) ] = $child;
			}
		}
		foreach ( $p_tr->get_children() as $child ) {
			$v = wc_get_product( $child );
			if ( ! $v ) {
				continue;
			}
			$key = array();
			foreach ( $v->get_attributes( 'edit' ) as $tax => $slug ) {
				$term = get_term_by( 'slug', $slug, $tax );
				$base = $term ? (int) apply_filters( 'wpml_object_id', $term->term_id, $tax, false, $default ) : 0;
				$bt   = $base ? get_term( $base, $tax ) : null;
				$key[ $tax ] = $bt && ! is_wp_error( $bt ) ? $bt->slug : $slug;
			}
			ksort( $key );
			$o = $by_key[ wp_json_encode( $key ) ] ?? 0;
			if ( $o ) {
				$trid = apply_filters( 'wpml_element_trid', null, $o, 'post_product_variation' );
				do_action( 'wpml_set_element_language_details', array( 'element_id' => $child, 'element_type' => 'post_product_variation', 'trid' => $trid, 'language_code' => $lang, 'source_language_code' => $default ) );
			}
		}
	}
}
