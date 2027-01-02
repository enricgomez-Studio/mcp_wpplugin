<?php
/**
 * Eventos de comercio electrónico de GA4 para WooCommerce (/seo-tech ga4_options {"ecommerce": true}), además de
 * purchase (seo-tecnico.php):
 *   view_item (ficha), view_item_list (tienda, categorías y etiquetas), add_to_cart (también el AJAX de los botones
 *   y de los listados), remove_from_cart, view_cart, begin_checkout, add_shipping_info y add_payment_info (al
 *   confirmar el pedido, se mandan en la página de pedido recibido).
 * Precios con IVA, en la moneda de la tienda. Respeta exclude_logged. Van por gtag, así que el modo de
 * consentimiento de EG Cookies los trata como el resto. Los scripts llevan nowprocket para el retraso de JS de
 * WP Rocket.
 * Lo que pasa en el servidor (añadir, quitar, confirmar) se guarda en la sesión de WooCommerce y se manda en la
 * siguiente página o, si se ha añadido por AJAX, en el fragmento del carrito.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function eg_pub_ga4_ecommerce_on() {
	$o = (array) get_option( EG_PUB_OPTION_GA4_OPT, array() );
	return ! empty( $o['ecommerce'] ) && (string) get_option( EG_PUB_OPTION_GA4, '' ) && function_exists( 'WC' ) && ! eg_pub_ga4_skip_user();
}

/** Producto en el formato de GA4 (precio con IVA). */
function eg_pub_ga4_item( $product, $qty = 1, $price = null ) {
	if ( ! $product instanceof WC_Product ) {
		return null;
	}
	$parent = $product->get_parent_id() ? wc_get_product( $product->get_parent_id() ) : $product;
	$cats   = get_the_terms( $parent ? $parent->get_id() : $product->get_id(), 'product_cat' );
	$item   = array(
		'item_id'   => $product->get_sku() ? $product->get_sku() : (string) $product->get_id(),
		'item_name' => $parent ? $parent->get_name() : $product->get_name(),
		'price'     => round( null !== $price ? (float) $price : (float) wc_get_price_including_tax( $product ), 2 ),
		'quantity'  => max( 1, (int) $qty ),
	);
	if ( $cats && ! is_wp_error( $cats ) ) {
		$item['item_category'] = $cats[0]->name;
	}
	if ( $product->is_type( 'variation' ) ) {
		$item['item_variant'] = wc_get_formatted_variation( $product, true, false, false );
	}
	return $item;
}

function eg_pub_ga4_script( array $events ) {
	$js = '';
	foreach ( $events as $e ) {
		$js .= 'gtag("event",' . wp_json_encode( $e[0] ) . ',' . wp_json_encode( $e[1], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . ');';
	}
	return $js ? '<script nowprocket>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}' . $js . '</script>' : '';
}

function eg_pub_ga4_queue( $event, array $params ) {
	if ( ! WC()->session ) {
		return;
	}
	$q   = (array) WC()->session->get( 'eg_ga4_queue', array() );
	$q[] = array( $event, $params );
	WC()->session->set( 'eg_ga4_queue', array_slice( $q, -20 ) );
}

function eg_pub_ga4_take_queue() {
	if ( ! function_exists( 'WC' ) || ! WC()->session ) {
		return array();
	}
	$q = (array) WC()->session->get( 'eg_ga4_queue', array() );
	if ( $q ) {
		WC()->session->set( 'eg_ga4_queue', array() );
	}
	return $q;
}

function eg_pub_ga4_cart_params() {
	$items = array();
	foreach ( WC()->cart ? WC()->cart->get_cart() : array() as $ci ) {
		$qty  = max( 1, (int) $ci['quantity'] );
		$item = eg_pub_ga4_item( $ci['data'], $qty, ( (float) $ci['line_total'] + (float) $ci['line_tax'] ) / $qty );
		if ( $item ) {
			$items[] = $item;
		}
	}
	return array(
		'currency' => get_woocommerce_currency(),
		'value'    => round( WC()->cart ? (float) WC()->cart->get_cart_contents_total() + (float) WC()->cart->get_cart_contents_tax() : 0, 2 ),
		'items'    => $items,
	);
}

// Añadir y quitar del carrito (cualquier vía: formulario, AJAX, Product Add-ons).
add_action( 'woocommerce_add_to_cart', function ( $key, $product_id, $qty, $variation_id ) {
	if ( ! eg_pub_ga4_ecommerce_on() ) {
		return;
	}
	$ci   = WC()->cart ? WC()->cart->get_cart_item( $key ) : array();
	$prod = ! empty( $ci['data'] ) ? $ci['data'] : wc_get_product( $variation_id ? $variation_id : $product_id );
	$item = eg_pub_ga4_item( $prod, $qty );
	if ( $item ) {
		eg_pub_ga4_queue( 'add_to_cart', array( 'currency' => get_woocommerce_currency(), 'value' => round( $item['price'] * $item['quantity'], 2 ), 'items' => array( $item ) ) );
	}
}, 20, 4 );

add_action( 'woocommerce_remove_cart_item', function ( $key, $cart ) {
	if ( ! eg_pub_ga4_ecommerce_on() || empty( $cart->cart_contents[ $key ] ) ) {
		return;
	}
	$ci   = $cart->cart_contents[ $key ];
	$qty  = max( 1, (int) $ci['quantity'] );
	$item = eg_pub_ga4_item( $ci['data'], $qty, ( (float) $ci['line_total'] + (float) $ci['line_tax'] ) / $qty );
	if ( $item ) {
		eg_pub_ga4_queue( 'remove_from_cart', array( 'currency' => get_woocommerce_currency(), 'value' => round( $item['price'] * $qty, 2 ), 'items' => array( $item ) ) );
	}
}, 10, 2 );

// Datos de envío y pago al confirmar el pedido: se mandan en la página de pedido recibido.
add_action( 'woocommerce_checkout_order_processed', function ( $order_id, $data, $order ) {
	if ( ! eg_pub_ga4_ecommerce_on() || ! $order instanceof WC_Order ) {
		return;
	}
	$base = array( 'currency' => $order->get_currency(), 'value' => round( (float) $order->get_total(), 2 ) );
	if ( $order->get_shipping_method() ) {
		eg_pub_ga4_queue( 'add_shipping_info', $base + array( 'shipping_tier' => $order->get_shipping_method() ) );
	}
	if ( $order->get_payment_method_title() ) {
		eg_pub_ga4_queue( 'add_payment_info', $base + array( 'payment_type' => $order->get_payment_method_title() ) );
	}
}, 10, 3 );

// Lo añadido por AJAX sale en el fragmento del carrito; el contenedor va en el pie.
add_filter( 'woocommerce_add_to_cart_fragments', function ( $fragments ) {
	if ( eg_pub_ga4_ecommerce_on() && wp_doing_ajax() ) {
		$fragments['div.eg-ga4-queue'] = '<div class="eg-ga4-queue" style="display:none">' . eg_pub_ga4_script( eg_pub_ga4_take_queue() ) . '</div>';
	}
	return $fragments;
} );

// Eventos de la página y los pendientes de la sesión.
add_action( 'wp_footer', function () {
	if ( ! eg_pub_ga4_ecommerce_on() ) {
		return;
	}
	$events = eg_pub_ga4_take_queue();
	$cur    = get_woocommerce_currency();
	if ( function_exists( 'is_product' ) && is_product() ) {
		$item = eg_pub_ga4_item( wc_get_product( get_queried_object_id() ) );
		if ( $item ) {
			$events[] = array( 'view_item', array( 'currency' => $cur, 'value' => $item['price'], 'items' => array( $item ) ) );
		}
	} elseif ( ( function_exists( 'is_shop' ) && is_shop() ) || ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() ) ) {
		global $wp_query;
		$items = array();
		foreach ( array_slice( (array) $wp_query->posts, 0, 30 ) as $i => $post ) {
			$item = eg_pub_ga4_item( wc_get_product( $post ) );
			if ( $item ) {
				$items[] = $item + array( 'index' => $i );
			}
		}
		$list = is_shop() ? 'tienda' : single_term_title( '', false );
		if ( $items ) {
			$events[] = array( 'view_item_list', array( 'item_list_name' => (string) $list, 'items' => $items ) );
		}
	} elseif ( function_exists( 'is_cart' ) && is_cart() && WC()->cart && ! WC()->cart->is_empty() ) {
		$events[] = array( 'view_cart', eg_pub_ga4_cart_params() );
	} elseif ( function_exists( 'is_checkout' ) && is_checkout() && ! is_order_received_page() && WC()->cart && ! WC()->cart->is_empty() ) {
		$events[] = array( 'begin_checkout', eg_pub_ga4_cart_params() );
	}
	echo '<div class="eg-ga4-queue" style="display:none">' . eg_pub_ga4_script( $events ) . '</div>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}, 30 );
