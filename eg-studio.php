<?php
/**
 * Plugin Name:       EG Studio
 * Description:       Gestión, mantenimiento y optimización de las webs de enricgomez Studio.
 * Version:           2.163.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            enricgomez Studio
 * Author URI:        https://www.enricgomez.com
 * Update URI:        https://github.com/enricgomez-Studio/mcp_wpplugin
 * Text Domain:       eg-studio
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 *
 * Copyright (C) 2026 EG Creative Studio, S.L. (enricgomez Studio)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const EG_PUB_VERSION = '2.163.0';
const EG_PUB_REPO    = 'enricgomez-Studio/mcp_wpplugin';
const EG_PUB_FOLDER  = 'eg-studio';
const EG_PUB_MAIN    = 'eg-studio/eg-studio.php';
// Archivo activo: este, o el cargador antiguo eg-publicacion.php en las webs que aún no se han pasado a eg-studio/.
define( 'EG_PUB_BASENAME', plugin_basename( defined( 'EG_PUB_LEGACY_LOADER' ) ? EG_PUB_LEGACY_LOADER : __FILE__ ) );

// Otra copia ya cargada: la versión antigua como mu-plugin o este plugin instalado dos veces.
if ( function_exists( 'eg_pub_get_key' ) ) {
	$eg_pub_other = ( new ReflectionFunction( 'eg_pub_get_key' ) )->getFileName();
	$eg_pub_other = str_replace( wp_normalize_path( ABSPATH ), '', wp_normalize_path( (string) $eg_pub_other ) );
	add_action( 'admin_notices', function () use ( $eg_pub_other ) {
		$is_mu = false !== strpos( $eg_pub_other, 'mu-plugins/' );
		echo '<div class="notice notice-error"><p><strong>EG Studio:</strong> ya hay otra copia cargada en <code>' . esc_html( $eg_pub_other ) . '</code>. '
			. ( $is_mu
				? 'Es la versión antigua: bórrala para que funcione este plugin (la clave y los ajustes se conservan).'
				: 'El plugin está instalado dos veces: desactiva y borra una de las dos copias en Plugins (la clave y los ajustes se conservan).' )
			. '</p></div>';
	} );
	return;
}

/*
 * Secciones del plugin (una carpeta por sección dentro de includes/):
 *   mantenimiento/  Informe y mantenimiento: solo lee y registra (actualizaciones, comprobación tras actualizar,
 *                   limpieza de temporales, datos del informe mensual). Activa en todas las webs.
 *   nucleo/         Clave, ajustes, tipologías y módulos, actualizaciones del propio plugin y abilities.
 *   blog/ elementor/ woocommerce/ gestion/
 *                   Gestión y cambios desde Make, por tipología. Cada endpoint solo existe si su tipología está
 *                   activa en la web (nucleo/modulos.php).
 *   cliente/        Servicios para el cliente (Asistente IA), apagado salvo que se active en la web.
 * El escudo de WP Rocket va primero: tiene que actuar al cargar el plugin, antes de plugins_loaded.
 */
$eg_pub_files = array(
	// Informe y mantenimiento.
	'mantenimiento/seguridad-rocket',
	'mantenimiento/seguridad-editor',
	'mantenimiento/registro',
	'mantenimiento/comprobacion',
	'mantenimiento/copia-bd',
	'mantenimiento/actualizar-pendientes',
	'mantenimiento/limpieza-temporales',
	'mantenimiento/informe',
	'mantenimiento/copias',
	// Núcleo.
	'nucleo/ajustes',
	'nucleo/modulos',
	// Gestión y cambios: Blog.
	'blog/publicar',
	'blog/aviso-cliente',
	'blog/post-media',
	'blog/faq',
	'blog/indexnow',
	// Gestión y cambios: Gestión de la web.
	'gestion/seo/seo',
	'gestion/seo/seo-tecnico',
	'gestion/seo/media-seo',
	'gestion/seo/ga4-ecommerce',
	'gestion/seguridad/limpieza',
	'gestion/contenido/medios-externos',
	'gestion/contenido/terminos',
	'gestion/seguridad/usuarios',
	'gestion/seguridad/comentarios',
	'gestion/rendimiento/rendimiento',
	'gestion/rendimiento/perfil',
	'gestion/rendimiento/perfil-ajustes',
	// Gestión y cambios: Elementor.
	'elementor/landings',
	'gestion/contenido/textos',
	'elementor/plantillas',
	'elementor/kit',
	'elementor/puntos-de-corte',
	'gestion/contenido/contenido',
	'gestion/contenido/formularios',
	'gestion/contenido/fichas',
	'gestion/contenido/tema',
	'gestion/contenido/jetengine',
	'gestion/contenido/importar',
	'gestion/contenido/enlaces',
	// Gestión y cambios: WooCommerce.
	'woocommerce/woocommerce',
	'woocommerce/variables',
	'woocommerce/precio-desde',
	'woocommerce/pedidos',
	'woocommerce/campanas',
	'woocommerce/wcpa',
	'woocommerce/wc-emails',
	'woocommerce/hpos',
	// Gestión y cambios: código, idiomas y base de datos.
	'gestion/codigo/webapp',
	'gestion/codigo/css',
	'gestion/codigo/scripts',
	'gestion/contenido/slugs-idiomas',
	'gestion/rendimiento/bd-limpieza',
	'gestion/contenido/revision-idiomas',
	'elementor/wpml-widgets',
	'woocommerce/ficha-pdf',
	// Servicios para el cliente.
	'cliente/asistente',
	'cliente/asistente-herramientas',
	'cliente/asistente-oauth',
	// Núcleo: actualizaciones del propio plugin, plugins propios y abilities.
	'nucleo/updater',
	'nucleo/migracion',
	'nucleo/actualizar',
	'nucleo/plugins-propios',
	'nucleo/abilities',
);
foreach ( $eg_pub_files as $eg_pub_file ) {
	require_once __DIR__ . '/includes/' . $eg_pub_file . '.php';
}
unset( $eg_pub_files, $eg_pub_file );
