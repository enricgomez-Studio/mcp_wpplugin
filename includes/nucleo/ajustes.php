<?php
/**
 * Núcleo de EG Studio: clave de acceso X-EG-Key, página de ajustes (Ajustes → EG Studio), permiso común de los
 * endpoints y envío de avisos por email. Lo usan todas las secciones del plugin.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const EG_PUB_OPTION_KEY  = 'eg_pub_api_key';
const EG_PUB_OPTION_USER = 'eg_pub_author_id';
const EG_PUB_OPTION_BLOG_AUTHOR = 'eg_pub_blog_author';
const EG_PUB_META_NOTION = '_eg_notion_id';
const EG_PUB_OPTION_MAIL = 'eg_pub_notify_email';
const EG_PUB_DEFAULT_MAIL = 'enric@enricgomez.com';

function eg_pub_notify_email() {
	$mail = get_option( EG_PUB_OPTION_MAIL, null );
	return null === $mail ? EG_PUB_DEFAULT_MAIL : (string) $mail;
}

/* ======================================================================
 * Clave de acceso: se genera sola la primera vez.
 * ==================================================================== */
function eg_pub_get_key() {
	$key = get_option( EG_PUB_OPTION_KEY );
	if ( ! $key ) {
		$key = wp_generate_password( 48, false, false );
		update_option( EG_PUB_OPTION_KEY, $key, false );
	}
	return $key;
}

/* ======================================================================
 * Página de ajustes (solo administradores): muestra la clave y el autor.
 * ==================================================================== */
add_action( 'admin_menu', function () {
	add_options_page( 'EG Studio', 'EG Studio', 'manage_options', 'eg-studio', 'eg_pub_settings_page' );
} );

// La página de ajustes se llamaba ?page=eg-publicacion hasta la v2.138.0: los enlaces viejos siguen funcionando.
add_action( 'admin_init', function () {
	if ( isset( $_GET['page'] ) && 'eg-publicacion' === $_GET['page'] && current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		wp_safe_redirect( admin_url( 'options-general.php?page=eg-studio' ) );
		exit;
	}
} );

function eg_pub_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( isset( $_POST['eg_pub_nonce'] ) && wp_verify_nonce( $_POST['eg_pub_nonce'], 'eg_pub_save' ) ) {
		if ( ! empty( $_POST['eg_pub_regenerate'] ) ) {
			delete_option( EG_PUB_OPTION_KEY );
		}
		if ( isset( $_POST['eg_pub_author'] ) ) {
			update_option( EG_PUB_OPTION_USER, max( 0, (int) $_POST['eg_pub_author'] ), false );
		}
		if ( isset( $_POST['eg_pub_author'] ) ) {
			eg_pub_save_types( isset( $_POST['eg_pub_types'] ) ? (array) wp_unslash( $_POST['eg_pub_types'] ) : array() );
			if ( defined( 'EG_PUB_MANT_OPTION_CHECK' ) ) {
				update_option( EG_PUB_MANT_OPTION_CHECK, empty( $_POST['eg_pub_mant_check'] ) ? '0' : '1', false );
			}
			if ( (bool) get_option( EG_PUB_OPTION_HOLD, false ) !== ! empty( $_POST['eg_pub_hold'] ) ) {
				update_option( EG_PUB_OPTION_HOLD, ! empty( $_POST['eg_pub_hold'] ), false );
				delete_site_transient( 'update_plugins' ); // Que WordPress vuelva a mirar si ofrece la versión nueva.
			}
		}
		if ( isset( $_POST['eg_pub_mail'] ) ) {
			$mails = array_filter( array_map( 'sanitize_email', array_map( 'trim', explode( ',', wp_unslash( $_POST['eg_pub_mail'] ) ) ) ) );
			update_option( EG_PUB_OPTION_MAIL, implode( ', ', $mails ), false );
		}
		echo '<div class="updated"><p>Guardado.</p></div>';
		if ( ! empty( $_POST['eg_pub_test'] ) ) {
			$sent = eg_pub_send_mail(
				'Prueba de aviso de publicación – ' . get_bloginfo( 'name' ),
				"Este es un email de prueba del plugin EG Studio.\n\nSi lo recibes, los avisos de posts publicados llegarán a esta dirección.\n\n" . home_url( '/' )
			);
			echo $sent
				? '<div class="updated"><p>Email de prueba enviado. Revisa también la carpeta de spam.</p></div>'
				: '<div class="error"><p>WordPress no ha podido enviar el email. Hay que configurar el envío de correo (SMTP) de esta web.</p></div>';
		}
	}
	$key    = eg_pub_get_key();
	$author = (int) get_option( EG_PUB_OPTION_USER );
	$mail   = eg_pub_notify_email();
	?>
	<div class="wrap">
		<h1>EG Studio</h1>
		<p>Gestión, mantenimiento, optimización y contenidos de esta web. Abajo, la clave para los escenarios de Make y los bloques activos.</p>
		<table class="form-table">
			<tr>
				<th>Endpoints</th>
				<td><code><?php echo esc_html( rest_url( 'eg/v1/' ) ); ?></code> + la ruta de cada tipología activa (abajo)</td>
			</tr>
			<tr>
				<th>Nombre de la cabecera</th>
				<td><code>X-EG-Key</code></td>
			</tr>
			<tr>
				<th>Clave</th>
				<td><input type="text" readonly class="regular-text code" style="width:32em" value="<?php echo esc_attr( $key ); ?>" onclick="this.select()"></td>
			</tr>
		</table>
		<form method="post">
			<?php wp_nonce_field( 'eg_pub_save', 'eg_pub_nonce' ); ?>
			<table class="form-table">
				<tr>
					<th>Autor de los posts</th>
					<td>
						<?php
						wp_dropdown_users( array(
							'name'             => 'eg_pub_author',
							'selected'         => $author,
							'role__in'         => array( 'administrator', 'editor', 'author' ),
							'show_option_none' => '— Primer administrador —',
						) );
						?>
					</td>
				</tr>
				<tr>
					<th>Avisar por email cuando se publique un post</th>
					<td>
						<input type="text" name="eg_pub_mail" class="regular-text" value="<?php echo esc_attr( $mail ); ?>">
						<p class="description">Un email por post (con los enlaces de todos los idiomas) cuando un post programado desde Make pasa a publicado. Varias direcciones separadas por comas. Vacío = sin avisos.</p>
						<label><input type="checkbox" name="eg_pub_test" value="1"> Enviar un email de prueba al guardar</label>
					</td>
				</tr>
				<tr>
					<th>Qué hace en esta web</th>
					<td>
						<?php
						$eg_pub_routes = array();
						foreach ( eg_pub_modules() as $module ) {
							$eg_pub_routes[ $module['type'] ] = array_merge( $eg_pub_routes[ $module['type'] ] ?? array(), (array) $module['routes'] );
						}
						foreach ( eg_pub_types() as $slug => $type ) :
							$eg_pub_missing = ! empty( $type['requires'] ) && ! defined( $type['requires'] );
							?>
							<label style="display:block;margin-bottom:8px<?php echo $eg_pub_missing ? ';opacity:.6' : ''; ?>">
								<input type="checkbox" name="eg_pub_types[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( eg_pub_type_enabled( $slug ) ); ?> <?php disabled( $eg_pub_missing && ! eg_pub_type_enabled( $slug ) ); ?>>
								<strong><?php echo esc_html( $type['label'] ); ?></strong>: <?php echo esc_html( $type['description'] ); ?>
								<?php foreach ( $eg_pub_routes[ $slug ] ?? array() as $route ) : ?>
									<code>/<?php echo esc_html( $route ); ?></code>
								<?php endforeach; ?>
								<?php echo $eg_pub_missing ? '<em>(' . esc_html( $type['label'] ) . ' no está activo en esta web)</em>' : ''; ?>
							</label>
						<?php endforeach; ?>
						<p class="description">Todas usan la misma clave. Vienen activadas todas las que la web puede usar (Elementor y WooCommerce se encienden solos al activar esos plugins); desmarca solo lo que no quieras en esta web. Lo que está apagado no responde (404) ni aparece como ability.</p>
					</td>
				</tr>
				<tr>
					<th>Servicios para el cliente</th>
					<td>
						<?php if ( function_exists( 'eg_pub_ai_service' ) ) : $eg_pub_ai = eg_pub_ai_service(); ?>
							<strong>Asistente IA</strong>: el cliente gestiona el blog o los productos desde su propio asistente.
							<?php if ( $eg_pub_ai['enabled'] ) : ?>
								Activo (<?php echo esc_html( implode( ', ', $eg_pub_ai['scopes'] ) ?: 'sin ámbitos' ); ?>, <?php echo $eg_pub_ai['publish'] ? 'puede publicar' : 'solo borradores'; ?>), <?php echo (int) count( eg_pub_ai_connections() ); ?> conexiones. <a href="<?php echo esc_url( admin_url( 'admin.php?page=eg-asistente' ) ); ?>">Ver conexiones</a>
							<?php else : ?>
								<em>Apagado.</em>
							<?php endif; ?>
							<p class="description">Servicio de pago: se activa desde Make con la ruta <code>/assistant</code>, no desde aquí.</p>
						<?php endif; ?>
					</td>
				</tr>
				<?php if ( function_exists( 'eg_pub_mant_entries' ) ) : ?>
				<tr>
					<th>Informe y mantenimiento</th>
					<td>
						<p>Registra las actualizaciones de WordPress, plugins y temas (las haga quien las haga) y prepara los datos del informe mensual. Solo lee: no instala ni cambia nada.</p>
						<label><input type="checkbox" name="eg_pub_mant_check" value="1" <?php checked( eg_pub_mant_check_enabled() ); ?> <?php disabled( defined( 'EG_PUB_NO_UPDATE_CHECK' ) ); ?>> Comprobar la web después de cada actualización y, si da error, volver a la versión anterior</label>
						<?php $eg_pub_last = eg_pub_mant_entries( gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ), gmdate( 'Y-m-d H:i:s' ), 8 ); ?>
						<?php if ( $eg_pub_last ) : ?>
							<p style="margin-top:10px"><strong>Últimos cambios:</strong></p>
							<ul style="margin:4px 0 0 18px;list-style:disc">
								<?php foreach ( $eg_pub_last as $eg_pub_row ) : ?>
									<li><?php echo esc_html( wp_date( 'd/m/Y H:i', strtotime( $eg_pub_row['fecha'] . ' UTC' ) ) . ' · ' . $eg_pub_row['nombre'] . ' ' . trim( $eg_pub_row['version_antes'] . ' → ' . $eg_pub_row['version_despues'], ' →' ) . ' (' . $eg_pub_row['accion'] . ( 'ok' !== $eg_pub_row['resultado'] ? ', ' . $eg_pub_row['resultado'] : '' ) . ')' ); ?></li>
								<?php endforeach; ?>
							</ul>
						<?php else : ?>
							<p class="description">Aún no hay cambios registrados.</p>
						<?php endif; ?>
					</td>
				</tr>
				<?php endif; ?>
				<tr>
					<th>Actualizaciones</th>
					<td>
						<label><input type="checkbox" name="eg_pub_hold" value="1" <?php checked( eg_pub_update_held() ); ?> <?php disabled( defined( 'EG_PUB_HOLD_VERSION' ) ); ?>> Mantener esta web en la versión <?php echo esc_html( EG_PUB_VERSION ); ?> (no actualizar sola)</label>
						<?php $eg_pub_latest = eg_pub_gh_release(); ?>
						<p class="description">
							<?php echo $eg_pub_latest ? 'Última versión publicada: ' . esc_html( $eg_pub_latest['version'] ) . '. ' : ''; ?>
							<?php echo defined( 'EG_PUB_HOLD_VERSION' ) ? 'Fijado en wp-config.php con EG_PUB_HOLD_VERSION.' : 'Desmárcalo para volver a recibir las versiones nuevas.'; ?>
						</p>
					</td>
				</tr>
				<tr>
					<th>Regenerar clave</th>
					<td><label><input type="checkbox" name="eg_pub_regenerate" value="1"> Crear una clave nueva (habrá que actualizarla en Make)</label></td>
				</tr>
			</table>
			<?php submit_button( 'Guardar' ); ?>
		</form>
	</div>
	<?php
}


/* ======================================================================
 * Permiso común de los endpoints (cabecera X-EG-Key) y respuesta de error.
 * ==================================================================== */
function eg_pub_permission( WP_REST_Request $request ) {
	$sent = (string) $request->get_header( 'x_eg_key' );
	if ( '' === $sent || ! hash_equals( eg_pub_get_key(), $sent ) ) {
		return new WP_Error( 'eg_auth', 'Clave X-EG-Key incorrecta.', array( 'status' => 401 ) );
	}
	// Actuar como el autor configurado (o el primer administrador).
	$user_id = max( 0, (int) get_option( EG_PUB_OPTION_USER ) );
	if ( ! $user_id || ! get_userdata( $user_id ) ) {
		$admins  = get_users( array( 'role' => 'administrator', 'number' => 1, 'orderby' => 'ID', 'fields' => 'ID' ) );
		$user_id = $admins ? (int) $admins[0] : 0;
	}
	if ( ! $user_id ) {
		return new WP_Error( 'eg_user', 'No hay ningún usuario autor configurado.', array( 'status' => 500 ) );
	}
	wp_set_current_user( $user_id );
	return current_user_can( 'publish_posts' );
}

function eg_pub_error( $code, $message, $status = 400 ) {
	return new WP_REST_Response( array( 'ok' => false, 'code' => $code, 'message' => $message ), $status );
}


/** Envía un aviso a los emails configurados en Ajustes → EG Studio (separados por comas). */
function eg_pub_send_mail( $subject, $body ) {
	$to = eg_pub_notify_email();
	if ( '' === trim( $to ) ) {
		return false;
	}
	return wp_mail( array_map( 'trim', explode( ',', $to ) ), $subject, $body );
}

