<?php
/**
 * Precio «Desde» en productos variables (tipología WooCommerce). Apagado por defecto.
 *   POST /wp-json/eg/v1/precio-desde
 *     Sin parámetros devuelve el ajuste. Para cambiarlo:
 *     activo   true | false
 *     ambito   "listados" (tienda, categorías, relacionados, bloques…; la ficha sigue con la franja) | "todo"
 *     textos   {"es": "Desde", "ca": "Des de", "en": "From"}: texto por idioma (WPML o idioma de la web); sin el
 *              idioma, el de "es" o «Desde».
 *     dry_run  true: devuelve cómo quedaría sin guardar.
 * Cuando el precio mínimo y el máximo de las variaciones son distintos, cambia «12,00 € – 20,00 €» por
 * «Desde 12,00 €»: el mínimo tal como se muestra (con o sin impuestos según WooCommerce, y rebajado si hay
 * rebaja) y el sufijo de precio de WooCommerce. Usa woocommerce_variable_price_html, así que lo que otros
 * añadan después con woocommerce_get_price_html (por ejemplo « / unidad») sigue saliendo.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const EG_PUB_PRICE_FROM_OPT = 'eg_pub_precio_desde';

add_filter( 'eg_pub_modules', function ( $modules ) {
	$modules['precio-desde'] = array( 'type' => 'woocommerce', 'routes' => array( 'precio-desde' ) );
	return $modules;
} );

add_action( 'rest_api_init', function () {
	if ( ! eg_pub_module_enabled( 'precio-desde' ) ) {
		return;
	}
	register_rest_route( 'eg/v1', '/precio-desde', array(
		'methods'             => 'POST',
		'callback'            => 'eg_pub_price_from_handle',
		'permission_callback' => eg_pub_module_permission( 'manage_woocommerce' ),
	) );
} );

function eg_pub_price_from_settings() {
	$s = get_option( EG_PUB_PRICE_FROM_OPT, array() );
	$s = is_array( $s ) ? $s : array();
	return array(
		'activo' => ! empty( $s['activo'] ),
		'ambito' => ( $s['ambito'] ?? '' ) === 'todo' ? 'todo' : 'listados',
		'textos' => isset( $s['textos'] ) && is_array( $s['textos'] ) && $s['textos'] ? $s['textos'] : array( 'es' => 'Desde', 'ca' => 'Des de' ),
	);
}

function eg_pub_price_from_handle( WP_REST_Request $r ) {
	$p   = (array) $r->get_json_params() + (array) $r->get_body_params();
	$old = eg_pub_price_from_settings();
	$new = $old;
	if ( array_key_exists( 'activo', $p ) ) {
		$new['activo'] = rest_sanitize_boolean( $p['activo'] );
	}
	if ( isset( $p['ambito'] ) ) {
		if ( ! in_array( $p['ambito'], array( 'listados', 'todo' ), true ) ) {
			return eg_pub_error( 'eg_precio_desde', 'ambito debe ser "listados" o "todo".' );
		}
		$new['ambito'] = $p['ambito'];
	}
	if ( isset( $p['textos'] ) ) {
		$t = array();
		foreach ( (array) $p['textos'] as $lang => $txt ) {
			$lang = sanitize_key( (string) $lang );
			$txt  = sanitize_text_field( (string) $txt );
			if ( '' !== $lang && '' !== $txt ) {
				$t[ $lang ] = $txt;
			}
		}
		if ( ! $t ) {
			return eg_pub_error( 'eg_precio_desde', 'textos debe ser {"es": "Desde", "ca": "Des de"}.' );
		}
		$new['textos'] = $t;
	}
	if ( empty( $p['dry_run'] ) && $new !== $old ) {
		update_option( EG_PUB_PRICE_FROM_OPT, $new, true );
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain(); // El precio sale en todas las páginas de la tienda.
		}
	}
	return rest_ensure_response( array( 'ok' => true, 'dry_run' => ! empty( $p['dry_run'] ), 'antes' => $old, 'ahora' => $new ) );
}

/** Texto «Desde» en el idioma actual. */
function eg_pub_price_from_text( array $textos ) {
	$lang = (string) apply_filters( 'wpml_current_language', '' );
	if ( '' === $lang ) {
		$lang = substr( determine_locale(), 0, 2 );
	}
	return $textos[ $lang ] ?? $textos['es'] ?? reset( $textos );
}

add_filter( 'woocommerce_variable_price_html', function ( $html, $product ) {
	$s = eg_pub_price_from_settings();
	if ( ! $s['activo'] || ! $product instanceof WC_Product_Variable || ! eg_pub_module_enabled( 'precio-desde' ) ) {
		return $html;
	}
	// Solo listados: en la ficha del propio producto se deja la franja (los relacionados sí cambian).
	if ( 'listados' === $s['ambito'] && function_exists( 'is_product' ) && is_product() && (int) get_queried_object_id() === (int) $product->get_id() ) {
		return $html;
	}
	$min = $product->get_variation_price( 'min', true );
	$max = $product->get_variation_price( 'max', true );
	if ( '' === $min || (float) $min === (float) $max ) {
		return $html;
	}
	return '<span class="eg-precio-desde">' . esc_html( eg_pub_price_from_text( $s['textos'] ) ) . '</span> ' . wc_price( $min ) . $product->get_price_suffix();
}, 20, 2 );
