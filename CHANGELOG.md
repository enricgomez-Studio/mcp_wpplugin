# Registro de cambios de EG Studio (antes EG Publicación)

Historial del plugin EG Publicación, de lo más nuevo a lo más antiguo. Es el registro común de los cambios del repositorio: antes de cambiar o decidir nada sobre el plugin, léelo junto con la [última release](https://github.com/enricgomez-Studio/mcp_wpplugin/releases/latest), y añade aquí tu cambio en el mismo PR (ver «Cómo trabajamos en este repositorio» en el [README](README.md)).

Cada entrada indica la versión, la fecha en que se publicó la release (UTC), el PR, qué cambia y a qué tipología, módulo y webs afecta. Las versiones siguen `MAYOR.MENOR.PARCHE`: parche para correcciones, menor para funciones nuevas compatibles, mayor si algo deja de funcionar como antes.

## Sin publicar

Cambios ya fusionados en `main` que aún no tienen release (no han subido la versión). Al publicar la siguiente versión, se mueven a su entrada.

- Nada por ahora.

## 2.164.0 · 03/01/2027 · PR (Claude, a petición de Enric desde los hilos de Nila Cakes y Don Carlo)

La 2.163.0 no llegó a publicarse: se instaló a mano en enricgomez.com y nilacakes.com sin los eventos de GA4. Esta versión la sustituye.


- Nuevo `POST /media-seo` (Gestión de la web): textos SEO de las imágenes de la biblioteca, en todos los idiomas.
  - Lectura paginada con `page`, `per_page` (hasta 100), `lang`, `sin_alt` o `ids`. Por imagen devuelve id, lang, trid de WPML, file, url, title, alt, caption, description, width, height, bytes, mime y parent.
  - Escritura con `items` [{id, title?, alt?, caption?, description?}], hasta 50 por llamada, con `dry_run` y los valores de antes y después. El alt se puede dejar vacío.
  - Escribe directamente en la base de datos, sin `wp_update_post`, para que WPML no lance traducciones. No toca ficheros ni slugs.
- Nuevo `POST /precio-desde` (WooCommerce), apagado por defecto: en los productos variables con precios distintos cambia la franja por «Desde {mínimo}».
  - Opciones: `activo`, `ambito` («listados» o «todo») y `textos` por idioma (por defecto es «Desde» y ca «Des de»).
  - Usa `woocommerce_variable_price_html`, así que lo que se añada después (« / unidad») sigue saliendo.
- GA4 (`/seo-tech ga4_options {"ecommerce": true}`, a petición de Enric desde el hilo de Don Carlo): eventos de comercio electrónico de WooCommerce, además de purchase.
  - Eventos: view_item, view_item_list, add_to_cart (también por AJAX, con Product Add-ons y JetWooBuilder), remove_from_cart, view_cart, begin_checkout, add_shipping_info y add_payment_info.
  - Precios con IVA. Respeta exclude_logged y el consentimiento.
  - Los scripts de GA4 llevan `nowprocket` para el retraso de JS de WP Rocket.
  - Lo de cada persona (añadir, quitar, envío y pago) nunca se escribe en páginas que puedan ir en caché. Sale en el fragmento del carrito, en carrito y pago, o con una petición aparte (`admin-ajax` `eg_ga4_queue`) que solo se hace si está la cookie `eg_ga4_q`.
- `/media-seo` comprueba que el usuario del plugin pueda editar cada adjunto (`edit_post`).
- Incluye el cambio de la 2.162.0, que no llegó a publicarse: la autoactualización usa un evento suelto si falta el intervalo propio. Secciones: Gestión (SEO y SEO técnico) y WooCommerce. Webs: todas.

## 2.162.0 · 02/01/2027 · PR (Claude, tras el repaso del hilo del servidor)

- La autoactualización propia ya no depende de que exista el intervalo `eg_pub_6h`. En dancesocksbcn.com otro plugin rehace la lista de intervalos del cron y borra los de los demás, así que el evento nunca llegaba a guardarse.
  - El intervalo se registra ahora al final, con prioridad `PHP_INT_MAX`.
  - Si aun así no existe, se programa un evento suelto en el minuto fijo de la web, y después de cada paso se deja programado el siguiente.
- Núcleo (`actualizar`). Webs: todas.

## 2.161.0 · 31/12/2026 · PR (Claude, tras el pico de carga del VPS del 31/12)

- La autoactualización propia cae en un minuto fijo y distinto para cada web dentro de las 6 h. El minuto sale del dominio, y las webs que ya la tenían programada se recolocan una vez.
- `POST /upgrade` ya no vacía toda la caché de WP Rocket al terminar, salvo que se pida con `"vaciar_cache": true`. WP Rocket ya limpia por su cuenta lo que toca cuando se actualizan plugins como Elementor.
- `copia_bd` (fallos encontrados por el hilo del servidor al revisar la 2.160.0, que aún no está en ninguna web):
  - Los «%» salían cambiados por el marcador interno de `$wpdb`. Ahora se quita.
  - Las filas se leen ordenadas por clave primaria.
  - La respuesta ya no incluye la ruta de la copia.
  - Probado con MariaDB, volcando y restaurando en otra base con «%», NULL, binarios, emojis y comillas: todas las tablas son idénticas.
- El minuto de la autoactualización se calcula una sola vez, con la opción `home` sin filtrar, para que WPML no lo cambie según el idioma.
- Sirve también para que GitHub vuelva a marcar como «latest» la última versión: la 2.160.0 se publicó antes que la 2.159.0 y «latest» se quedó en la 2.159.0.
- Núcleo (`actualizar`) e Informe y mantenimiento (`actualizar-pendientes`). Webs: todas.

## 2.160.0 · 30/12/2026 · PR (Claude, para la cola nocturna de la Oficina)

- `POST /upgrade` admite `"copia_bd": true`: antes de actualizar copia la base de datos de la web en un `.sql.gz`.
  - La copia se hace en PHP, sin exec ni mysqldump, con las tablas del prefijo de WordPress.
  - Va fuera del docroot (`../eg-studio-copias/`) si se puede. Si no, a una carpeta de wp-content con nombre aleatorio y protegida.
  - El fichero queda con permisos 0600. Las copias de más de 3 días se borran.
  - El trabajo trae `copia_bd` con `{pedida, archivo, bytes, tablas, segundos, fuera_web}`, o `{pedida, error}`.
  - Si la copia falla, no se toca nada y los elementos salen con el resultado `sin_copia`.
- Informe y mantenimiento (`copia-bd` nuevo, `actualizar-pendientes`). Webs: todas.

## 2.159.0 · 30/12/2026 · PR #232 + este (Claude, con el OK de Enric)

- Autoactualización propia del plugin cada 6 horas (cron `eg_pub_self_update`).
  - Antes dependía del ciclo de actualizaciones automáticas de WordPress (`wp_version_check`). En sonovet.net ese ciclo estaba aplazado hasta el 01/01, y por eso la 2.157.0 no llegaba a casi ninguna web.
  - Usa la release en caché, así que no consulta GitHub más que antes.
  - Respeta «Mantener esta web en la versión» y DISALLOW_FILE_MODS.
  - El último intento queda en la opción `eg_pub_self_update_last`.
- `/update` usa la misma instalación (`eg_pub_self_install`). Núcleo (`actualizar`). Webs: todas.

## 2.158.0 · 30/12/2026 · PR (Claude, a propuesta del hilo de la Oficina)

- `POST /upgrade` ya no instala UpdraftPlus 2.x sobre la 1.x: la 2.x es la Premium que da el portal GPL y se cuelga con las copias al NAS por FTP.
  - En el dry_run cada pendiente trae `bloqueado`, con el motivo o `null`.
  - Si se pide igualmente, o con `all:true`, el elemento sale con resultado `bloqueado` y el motivo en `mensaje`, y no se toca.
- Informe y mantenimiento (`actualizar-pendientes`). Webs: todas.

## 2.157.0 · 29/12/2026 · PR (Claude, a petición de Enric, para el botón de la Oficina)

- Nuevo `POST /upgrade`, que actualiza a petición los plugins y temas que la web tiene pendientes.
  - `{}` o `{"dry_run":true}` devuelve, por cada pendiente: si hay `paquete` descargable en esa web, la `fuente` (host), si es versión `mayor`, si toca `woocommerce` y si está `activo`. Con `refresh:true` vuelve a comprobar antes si hay versiones nuevas.
  - `{"plugins":[…],"themes":[…]}` o `{"all":true}` crea un trabajo y responde enseguida con su `job`. La actualización la hace la propia web en segundo plano, con una petición interna; si esa petición no llega, el cron hace de reserva.
  - `{"job":"…"}` devuelve el estado (`en_cola`, `en_curso` o `terminado`) y el resultado por elemento: `ok`, `error`, `revertido`, `sin_paquete` o `sin_pendiente`.
  - Actualiza todo lo que tenga paquete, también los plugins de pago con licencia activa y los GPL de Autoupdate. Cada actualización pasa por la comprobación tras actualizar y se apunta en el registro con origen `eg-studio`.
  - Solo puede haber un trabajo a la vez por web: si ya hay uno en marcha, responde 409.
- Informe y mantenimiento (`actualizar-pendientes` nuevo, `registro`). Webs: todas.

## 2.156.0 · 29/12/2026 · PR (Claude, a petición de Enric)

- `/report` incluye un bloque nuevo, `copias`, con los datos de UpdraftPlus (de `updraft_backup_history` y `updraft_service`): `activo`, `copias_periodo`, `ultima`, `destino_remoto` y `remoto_periodo`. Si la web no tiene UpdraftPlus, el bloque llega vacío (`[]`). ManageWP no aparece porque sus copias se guardan en sus servidores y el plugin Worker no deja historial en la web.
- Nuevo `POST /hardening {"bloquear_editor": true|false}`, que admite `dry_run` y, sin parámetros, devuelve el estado. Bloquea el editor de ficheros de wp-admin (temas y plugins) sin tocar wp-config: quita a todos los usuarios `edit_plugins`, `edit_themes` y `edit_files`. Se activa web a web. `/report` marca `edicion_ficheros_wp_admin: false` tanto si está la constante como si está este bloqueo.
- Informe y mantenimiento (`informe`, `seguridad-editor` nuevo). Webs: todas (el bloqueo, solo donde se active; primera, hotelmiamicalella.com).

## 2.155.0 · 17/12/2026 · PR (Claude, a petición de Enric)

- Registro de actualizaciones con el nuevo proveedor GPL, GNU Elements (plugin Autoupdate, carpeta `autoupdate/`). Sus actualizaciones se apuntan con `origen: gpl` y `paquete: gnuelements.com`. Autoupdate mete sus paquetes en las actualizaciones normales de WordPress, así que la actualización puede lanzarla WordPress en automático, ManageWP o una persona en wp-admin. En los tres casos cuenta como GPL porque el paquete viene de gnuelements.com. La detección de gplplugins.club se mantiene para las webs que aún lo tengan.
- Limpieza: `wp-content/autoupdate-backups`, que son las copias que guarda Autoupdate y borra él mismo a los 7 días, sale en `restos_para_revisar` con su tamaño. No se borra. Tampoco cuenta como «PHP en uploads».
- Informe y mantenimiento (`registro`, `informe`, `limpieza-temporales`). Webs: todas.

## 2.154.0 · 15/12/2026 · PR (Claude, para Club del Viatger)

- `/cpt` `queries.new`: crea una consulta del Query Builder de JetEngine copiando otra. Ejemplo: `{"queries":{"new":{"copy_from":7,"name":"…","query_id":"…","cache_query":false,"tax_query":[…]}}}`. Los cambios se aplican igual que al editar: las claves de primer nivel van a la raíz y el resto a la parte de su tipo. Admite una lista para crear varias y admite `dry_run`. Devuelve el id nuevo en `created`, que es el que va en `custom_query_id` del Listing Grid. Si no se da `query_id`, no se copia el de origen. Si el `query_id` ya lo usa otra consulta, da error.
- Al cambiar `name` de una consulta existente, ahora se actualiza también la etiqueta que se ve en el admin.
- Gestión de la web (`jetengine`). Webs: clubdelviatger.cat y las que usan JetEngine.

## 2.153.0 · 14/12/2026 · PR (Claude, a petición de Enric)

- Registro de actualizaciones con el nuevo proveedor GPL. Las que lanza GPL Auto Updater (`gplau-client`, gplplugins.club), o el antiguo GPL Downloads Auto Updater, se apuntan con `origen: gpl`. Las de ManageWP (plugin Worker) se apuntan con `origen: managewp`. Se detecta por el código que llama al actualizador, tanto en las automáticas (cron) como desde su pantalla, y si hay usuario se guarda en `detalle`.
- `paquete`: si el actualizador no da una URL, ya no se guarda un valor sin sentido (p. ej. «plugin»); con el actualizador GPL pone `gplplugins.club`.
- Informe: los PHP de `uploads/gplau-backups`, las copias que guarda el actualizador GPL, ya no salen como «PHP en uploads». La carpeta aparece en `limpieza.restos_para_revisar` con su tamaño, y no se borra.
- Informe y mantenimiento (`registro`, `informe`, `limpieza-temporales`). Webs: todas (hotelmiamicalella.com, primera con GPL Auto Updater).

## 2.152.1 · 11/12/2026 · PR (Claude, a petición de Enric)

- `/redirect` con Redirection: al actualizar una redirección que ya existía con ese origen, la reactiva si estaba desactivada. Antes devolvía `updated: true`, pero la redirección seguía sin aplicarse y la URL daba 404. La respuesta lo indica con `reenabled: true`.
- Gestión de la web (`redirecciones`). Webs: hotelneptuno.com (redirecciones 742-744) y todas las que usan Redirection.

## 2.152.0 · 10/12/2026 · PR (Claude, a petición de Enric)

- `/item` `create` admite `lang` y `translation_of`, el ID del original, que debe ser del mismo tipo. Crea la entrada como traducción del original en WPML, con el mismo trid, idioma `lang` y el idioma del original como origen.
- Salvo con `copy: false`, copia del original el contenido, el extracto, los campos (JetEngine, Elementor, imagen destacada…) y los términos, traducidos a ese idioma. Después aplica `set`, `meta` y `acf` de la petición.
- Si el original ya tiene traducción en ese idioma, devuelve error con su ID. Con `dry_run` muestra trid, idioma de origen y si se copiaría.
- Gestión de la web (`fichas`). Webs: miriamtirado.com (versión catalana de eventos del CPT evento).

## 2.151.0 · 10/12/2026 · PR (Claude, a petición de Enric)

- `/product` crea y edita productos variables, con nuevos campos en `set` y `langs`:
  - `attributes` `{"pa_medidas": ["Petit (6)", "Gran (12)"]}`: atributos globales por nombre o slug. Crea los términos que falten y, con WPML, su traducción al idioma del producto; en `langs.<idioma>.attributes` van los nombres traducidos, en el mismo orden.
  - `variation` `["pa_medidas"]`: qué atributos sirven para variaciones.
  - `variations` `[{"attributes": {"pa_medidas": "Petit (6)"}, "regular_price": "16.50", "sale_price"?, "sku"?, "stock_status"?, "weight"?}]`: convierte el producto en variable y deja exactamente esas variaciones. Actualiza las que coinciden, crea las que faltan y borra las sobrantes.
  - `addons`: campos de WooCommerce Product Add-ons, que se guardan en `_product_addons` con `_product_addons_exclude_global = 1`.
- `translate_to: "ca"` (o una lista) crea con WPML la traducción de cada producto original que aún no la tenga. Es una copia en borrador, enlazada al original, con las categorías en ese idioma. Después le aplica `set` y `langs.ca` y enlaza sus variaciones con las del original.
- Admite `dry_run`. Archivo nuevo: `woocommerce/variables.php`.
- Tipología WooCommerce (`productos`). Webs: nilacakes.com (productos de Navidad 2026).

## 2.150.0 · 09/12/2026 · PR #222 (Claude, a petición de Enric)

**Plugin reorganizado por secciones** (sin cambiar lo que hace: mismas rutas, funciones, opciones `eg_pub_`, abilities, clave y tipologías; comprobado comparando rutas, funciones y abilities con la 2.149.0). Los ficheros de `includes/` pasan a una carpeta por sección:
- `mantenimiento/`: **Informe y mantenimiento** (nueva). Solo lee y registra; activa en todas las webs. Incluye el escudo de WP Rocket (que sigue cargando el primero) y las copias con UpdraftPlus.
- `nucleo/`: clave, ajustes (antes en `publisher.php`, ahora `nucleo/ajustes.php`), tipologías y módulos, actualizaciones del propio plugin, plugins propios y abilities.
- `blog/` (`publisher.php` pasa a `blog/publicar.php`), `elementor/`, `woocommerce/`, `gestion/{contenido,seo,codigo,rendimiento,seguridad}/`: **Gestión y cambios** desde Make. Cada endpoint sigue existiendo solo si su tipología está activa.
- `cliente/`: Asistente IA.
- `eg-studio.php` carga las secciones desde una lista ordenada. `eg-publicacion.php` y los dos zips de la release no cambian.

**Sección Informe y mantenimiento** (nueva):
- Registro de actualizaciones (`mantenimiento/registro.php`, tabla `{prefijo}eg_pub_registro`, 400 días): núcleo, plugins, temas y traducciones, las haga quien las haga (automáticas de WordPress o del actualizador de un plugin GPL/de pago, wp-admin, gestor remoto como ManageWP, WP-CLI, o FTP/SSH detectado con la foto diaria de versiones). Guarda versión anterior y nueva, origen, dominio desde el que se descargó el paquete y resultado.
- Comprobación tras actualizar (`mantenimiento/comprobacion.php`): justo después de instalar un plugin o tema, pide la portada (también en modo mantenimiento, con el mismo acceso que usa WordPress); si da error fatal y antes funcionaba, la actualización se da por fallida y WordPress vuelve a la versión anterior con su copia temporal (`upgrade-temp-backup`). Sin copias propias. No se aplica a EG Studio. Se apaga en Ajustes → EG Studio o con `EG_PUB_NO_UPDATE_CHECK`.
- Limpieza semanal (`mantenimiento/limpieza-temporales.php`): borra restos de más de un día en `wp-content/upgrade/` y `wp-content/upgrade-temp-backup/`. Las carpetas de plugins/temas que parecen copias manuales (`-old`, `.bak`, zips…) solo se listan en el informe.
- `GET /report?desde=&hasta=` (o POST, para Make) (`mantenimiento/informe.php`): versiones, actualizaciones del periodo, pendientes, plugins (origen, auto-update), seguridad (administradores y nuevos, SSL, ficheros del núcleo modificados, PHP en uploads, edición de ficheros, errores visibles), limpieza y, con WooCommerce, ventas del periodo (pedidos, ingresos, reembolsos, ticket medio, productos más vendidos; sin datos de clientes).
- Ajustes → EG Studio: bloque «Informe y mantenimiento» con la comprobación y los últimos cambios registrados.
- Webs: todas (Enric decidió el 09/12 desplegarlo a todas para empezar a recoger datos).

## 2.149.0 · 05/12/2026 · PR (Claude, a petición de Enric)

- Escudo automático para WP Rocket vulnerable (CVE-2026-125812, ejecución remota sin login): si WP Rocket está activo con versión anterior a 3.24.2, el plugin corta con 403 las peticiones a `admin-ajax.php` con `action=rocket_beacon` y los sondeos `?wpr_probe=` / `?permalink_name=`, antes de que cargue WP Rocket. Se apaga solo al detectar 3.24.2 o superior (o sin WP Rocket). Solo mira la versión cuando la petición coincide. Desactivable con la constante `EG_PUB_NO_ROCKET_SHIELD`.
- `/update` devuelve `rocket_shield` (versión de WP Rocket, si el escudo está activo, peticiones cortadas y la última).
- Seguridad (`seguridad-rocket`). Webs: todas, sobre todo las que no están en nuestro servidor (shamaspa.com, ARSYS del cliente, con WP Rocket 3.24).

## 2.148.0 · 03/12/2026 · PR (Claude, a petición de Enric)

- `/cpt queries_full: true` (con `queries`) devuelve todos los ajustes de cada consulta del Query Builder de JetEngine (meta_query, tax_query, caché…), solo lectura.
- `/cpt queries` acepta claves de primer nivel de la consulta (fuera de los ajustes del tipo, p. ej. `posts`): `cache_query`, `cache_expires`, `query_id`, `name`, `description`, `api_access`… se escriben en la raíz. También se puede forzar con un subobjeto `_root: {…}`.
- `/cpt jetmenu_cache: true|false` cambia la opción «Usar caché de plantillas» de JetMenu (`use-template-cache`) y vacía la caché de plantillas de JetMenu (y la de WP Rocket). Admite `dry_run`. `jetmenu_cache: "clear"` solo la vacía.
- Gestión de la web (`jetengine`). Webs: clubdelviatger.cat (viajes nuevos que no salían en los listados por cachés).

## 2.147.0 · 03/12/2026 · PR (Claude, a petición de Enric)

- `/media` admite PDF (por `url` o `b64`): si el nombre acaba en `.pdf` o el contenido empieza por `%PDF-`, se guarda como PDF en la biblioteca de medios en vez de forzarlo a imagen `.jpg` (que WordPress rechazaba con «no tienes permisos para subir este tipo de archivo»). `optimize` no se aplica a PDF.
- Gestión de la web (`kit`). Webs: miriamtirado.com (entrevistas en PDF de la Sala de Prensa) y cualquiera que necesite subir PDF.

## 2.146.2 · 28/11/2026 · PR (Claude, a petición de Enric)

- Corrige `eg_pub_item_elementor_images`: la comprobación `is_int($node['id'])` fallaba cuando Elementor almacena el ID de adjunto como cadena (p. ej. `"id": "1234"` en lugar de `"id": 1234`). Ahora acepta tanto entero como cadena de dígitos.
- Gestión de la web (`fichas`). Webs: todas las que usen `elementor_images`.

## 2.146.1 · 28/11/2026 · PR (Claude, a petición de Enric)

- Corrige el retorno anticipado de `/item`: cuando solo se pasaba `elementor_images` (sin `set`, `acf`, `meta` ni `featured_image`) el manejador devolvía `dry_run: true` sin llegar a procesar las sustituciones. Ahora la condición de salida temprana también comprueba que `elementor_images` esté vacío.
- Gestión de la web (`fichas`). Webs: todas las que usen `elementor_images`.

## 2.146.0 · 28/11/2026 · PR (Claude, a petición de Enric)

- `/item elementor_images: [{old_url, new_id, partial}]`: nuevo parámetro que sustituye objetos de imagen en `_elementor_data` sin pasar por `wp_update_post` (compatible con WPML). Recorre el árbol de forma recursiva; identifica imágenes por URL exacta, parcial (`partial: true`) o por `old_id`. Compatible con el batch `items`.
- Gestión de la web (`fichas`). Webs: campingelfar.com (y cualquier web con Elementor).

## 2.145.0 · 28/11/2026 · PR (Claude, a petición de Enric)

- Un solo plugin «EG Studio» en Plugins. En las webs que siguen en la carpeta antigua salían dos («EG Studio» y «EG Studio (cargador antiguo)», a veces activos los dos): al final de la primera petición con esta versión, el plugin activo pasa a ser `<carpeta>/eg-studio.php` (también en multisitio y actualizaciones automáticas) y se borra el cargador `eg-publicacion.php`. No mueve la carpeta (ese paso sigue en pausa) ni toca clave, rutas o ajustes. Registro en la opción `eg_pub_loader_cleanup`.
- Todas las webs.

## 2.144.0 · 24/11/2026 · PR (Claude, a petición de Enric)

- `/seo-tech ga4_options: {"purchase": true, "exclude_logged": true}`: con la etiqueta de GA4 de EG Studio, manda el evento `purchase` de WooCommerce una sola vez por pedido en la página de pedido recibido (número, importe, IVA, envío y productos) y deja fuera a los usuarios conectados. Es lo que hacía Site Kit, para poder quitarlo.
- `/plugins remove` también quita plugins que EG Studio ya sustituye (filtro `eg_pub_replaceable_plugins`): `google-site-kit` (solo si hay GA4 en `/seo-tech ga4`) y `wp-consent-api` (solo sin Site Kit).
- Gestión de la web (`seo-tech`, `plugins`). Webs: clubdelviatger.cat.

## 2.143.0 · 24/11/2026 · PR (Claude, a petición de Enric)

- Descripción del plugin en la lista de plugins de WordPress neutra, sin detalles técnicos (ni asistentes de IA, ni rutas, ni Make, ni clave, ni GitHub): «Gestión, mantenimiento y optimización de las webs de enricgomez Studio.» La del cargador antiguo, «Archivo de compatibilidad de EG Studio. No lo desactives.» En Ajustes → EG Studio, el Asistente IA ya no nombra Claude ni ChatGPT.
- Todas las webs.

## 2.142.0 · 24/11/2026 · PR (Claude, a petición de Enric)

- `/perf webp_recompress: {"ids": [...] | "post_type": "viatges", "quality": 80, "min_saving": 10, "apply": true}` recomprime a la misma resolución el `.webp` de tamaño completo que deja Imagify (`foto.png.webp`), desde la imagen de la mediateca. Solo lo cambia si ahorra al menos `min_saving` %; guarda el anterior en `uploads/eg-webp-backup/` (`restore: true` lo devuelve). Sin `apply` solo calcula. `limit`/`offset` para ir por tandas.
- Gestión de la web (`perf`). Webs: clubdelviatger.cat (fotos de cabecera de las fichas: 437 KB → ~290 KB con igual o mejor calidad medida).

## 2.141.0 · 24/11/2026 · PR (Claude)

- **Paso a `eg-studio/` en pausa por defecto.** En clubdelviatger.cat (Plesk ajeno) el plugin desapareció tras actualizar de la 2.136.0 a la 2.140.0 y hubo que reinstalarlo a mano; en local el mismo camino funciona y la causa aún no se conoce. Hasta entenderlo, las webs siguen funcionando desde su carpeta antigua con el cargador `eg-publicacion.php`. Se activa por web con `POST /update {"migrate": true}` (o `define( 'EG_PUB_MIGRATE', true )`).
- Corrige un fallo latente: una web que aún funciona con el cargador antiguo descargaba `eg-studio.zip` (sin cargador) al actualizarse, lo que habría borrado el archivo activo y desactivado el plugin. Ahora descarga `eg-publicacion.zip`.
- Bloqueo del paso atómico (`add_option` no lo es con dos peticiones a la vez).
- `/update` (también con `dry_run`) devuelve `folder`: archivo activo, copias del plugin en `wp-content/plugins`, si el paso está activo y el registro del último paso.
- Todas las webs.

## 2.140.0 · 24/11/2026 · PR (Claude, a petición de Enric)

- `/perf fixes hero_preload: {"<tipo>": "featured" | "<URL>"}`: en las fichas de ese tipo de contenido precarga con prioridad alta la foto de cabecera que Elementor pinta como fondo (es el LCP y el navegador no la descubre hasta tener el CSS). `featured` = imagen destacada a tamaño completo. No cambia la imagen ni su calidad. `false` lo quita.
- Gestión de la web (`perf`). Webs: clubdelviatger.cat (fichas /viatge/ y entradas del blog: LCP móvil 5-6,5 s).

## 2.139.0 · 24/11/2026 · PR (Claude, a petición de Enric)

- El plugin pasa a la carpeta y el archivo **`eg-studio/eg-studio.php`** (antes `eg-publicacion/eg-publicacion.php`). Cada web se pasa sola tras actualizar (nuevo `includes/migracion.php`): al final de la primera petición con la versión nueva renombra la carpeta, cambia el plugin activo (también en multisitio y en la lista de actualizaciones automáticas) y borra el cargador antiguo. Si ya existe una `eg-studio/` subida a mano, se queda con la versión más nueva y borra la otra. Si falla (permisos), sigue funcionando desde la carpeta antigua, avisa en el escritorio y lo reintenta cada hora. `EG_PUB_NO_MIGRATE` lo impide.
- La release lleva dos zips: `eg-studio.zip` (el que usan las webs desde ahora) y `eg-publicacion.zip` (el que buscan las versiones anteriores), con el cargador `eg-publicacion.php` que carga el plugin desde la carpeta antigua hasta el paso.
- Ajustes en `?page=eg-studio`; el enlace antiguo `?page=eg-publicacion` redirige.
- Sin cambios: rutas `/wp-json/eg/v1/`, cabecera `X-EG-Key`, clave, ajustes (`eg_pub_…`) y nombres de las abilities. No hay que tocar Make.
- Webs: todas.

## 2.138.0 · 24/11/2026 · PR (Claude, a petición de Enric)

- El plugin pasa a llamarse **EG Studio** (antes EG Publicación) y su descripción explica lo que hace hoy: gestión, mantenimiento, optimización y contenidos de las webs del estudio, por bloques. Solo cambia el nombre visible (Plugins, Ajustes, menú, avisos y emails). La carpeta, el archivo, el zip, las rutas `/wp-json/eg/v1/`, la cabecera `X-EG-Key` y los ajustes siguen igual, así que no hay que tocar nada en Make ni en las webs.
- Ajustes → EG Studio: nuevo apartado «Servicios para el cliente» con el estado del Asistente IA (activo o apagado, ámbitos, conexiones) y el enlace a sus conexiones.
- Subir el zip a mano (Plugins → Añadir nuevo → Subir, ManageWP u otro gestor) en una web que ya tiene el plugin ahora lo **reinstala encima** de la copia que funciona, en su misma carpeta, aunque el zip traiga otra (p. ej. `mcp_wpplugin-main`). Antes se instalaba como un plugin nuevo y las dos copias chocaban, o se paraba con «la carpeta ya existe». La copia anterior se aparta durante la instalación y se recupera si algo falla. Sigue activo y conserva los ajustes. Solo afecta a paquetes que contienen `eg-publicacion.php`; el resto de plugins se instalan como siempre.
- Webs: todas.

## 2.137.0 · 24/11/2026 · PR (Claude, a petición de Enric)

- `llms_static` (`/seo-tech`): el `llms.txt` estático sigue siendo el que genera Rank Math, pero ahora se rehace también al guardar los ajustes de Rank Math (opciones de llms.txt y títulos), al cambiar el nombre o la descripción de la web, al crear, editar o borrar categorías y términos, y al retirar una entrada publicada (borrador, privada, papelera). Antes solo se rehacía cada hora y al guardar una entrada publicada. Los cambios seguidos se agrupan en una sola pasada a los dos minutos.
- Gestión de la web (`seo-tecnico`). Webs: hotelmiamicalella.com (Rank Math tarda 2,3 s en servir el llms.txt por WordPress y PageSpeed solo espera 2 s; el fichero se sirve en 0,3 s).

## 2.136.0 · 24/11/2026 · PR (Claude, a petición de Enric)

- `/plugins remove: "<carpeta>"` con `apply: true` desactiva y borra un plugin de cookies de terceros de una lista cerrada (Moove GDPR Cookie Compliance, Complianz, CookieYes, Cookie Notice, Cookiebot, Real Cookie Banner, Borlabs, Termly, PixelYourSite; filtro `eg_pub_removable_cookie_plugins`). Solo si EG Cookies está activo y encendido, para no dejar la web sin aviso. Regla de Enric: al pasar a EG Cookies se borra el plugin anterior. Sirve en webs de Plesk ajeno sin WP-CLI.
- Siempre activo (`plugins`). Webs: clubdelviatger.cat (Moove).

## 2.135.0 · 24/11/2026 · PR (Claude, a petición de Enric)

- `/scripts elementor: true` lista los códigos de Custom Code de Elementor Pro (id, título, estado, posición, inicio del código); `elementor_status: {"<id>": "draft"|"publish"}` con `apply: true` los apaga o enciende y vacía WP Rocket. Sirve para pasar un píxel puesto en Elementor a `/scripts` detrás del aviso de cookies (`type="text/plain" data-eg-category="marketing"`).
- Gestión de la web (`scripts`). Webs: clubdelviatger.cat (píxel de Meta que cargaba sin consentimiento).

## 2.134.0 · 24/11/2026 · PR (Claude, a petición de Enric)

- Nuevo `/users` (módulo `usuarios`, tipología Gestión de la web): `list: true` lista usuarios y roles; `create: {login, email, first_name, last_name, role, notify}` con `apply: true` crea un usuario con contraseña aleatoria y, por defecto, le envía el correo estándar de WordPress para elegir contraseña. No crea administradores (rechaza roles con `manage_options`). Requiere que el autor configurado pueda `create_users`.
- Al vaciar el CSS de Elementor (`elementor/core/files/clear_cache`) se borra la marca de tiempo de los ficheros de puntos de corte personalizados y se rehacen al momento (`compile_stylesheet_templates`). Antes `custom-frontend.min.css` y `custom-apple-webkit.min.css` quedaban borrados pero enlazados con el `?ver=` antiguo: 404 y web sin maquetar para visitantes (clubdelviatger.cat, 24/11).
- Webs: clubdelviatger.cat (usuario para el alumno de prácticas de marketing; web sin maquetar).

## 2.133.0 · 24/11/2026 · PR (Claude, a petición de Enric)

- `/perf fixes listing_bg` pasa a `{"size": "large", "listings": [IDs de plantillas de listado]}` y solo actúa en esos listados. Con `true` actuaba en todos, también en un listado usado como slider a pantalla completa (portada de clubdelviatger.cat), donde la foto de 1024 px se veía borrosa. El formato anterior (`true` o un tamaño) ya no activa nada. El estado devuelve `listing_bg.listings`.
- Gestión de la web (`perf`). Webs: clubdelviatger.cat.

## 2.132.0 · 24/11/2026 · PR #200 + (Claude, a petición de Enric)

- `/cpt queries`: `true` lista las consultas del Query Builder de JetEngine (id, nombre, tipo y ajustes principales: post_type, posts_per_page, orden…); `{"<id>": {"posts_per_page": 12}}` cambia esos ajustes dentro de la consulta y vacía la caché de WP Rocket (`dry_run` solo previsualiza). Una consulta con `posts_per_page: -1` anula el número de elementos del Listing Grid y su scroll infinito.
- Gestión de la web (`cpt`). Webs: clubdelviatger.cat (/viatges/ pintaba los 103 viajes de golpe).

## 2.131.0 · 24/11/2026 · PR (Claude, a petición de Enric)

- `/seo-tech ai_catalog`: el catálogo de agentes se sirve también en `/.well-known/ard.json` y se guarda como ficheros estáticos `.well-known/ard.json` y `.well-known/ai-catalog.json`. Lighthouse 13 prueba primero `ard.json` y solo espera 2 s por fichero; servido por WordPress tardaba unos 2 s y la auditoría «ard-schema» daba «No se ha podido cargar el archivo de catálogo». Con `apply` siempre rehace los ficheros (aunque el catálogo no cambie); `false` los borra si son nuestros (md5). El estado devuelve `ai_catalog_files`.
- Gestión de la web (módulo `seo-tecnico`). Webs: hotelmiamicalella.com (navegación agéntica 3/4). Sirve en todas las webs con `ai_catalog`.

## 2.130.0 · 24/11/2026 · PR (Claude, a petición de Enric)

- `/rocket add|remove` admite la lista `cdn_reject_files` («Excluir ficheros del CDN» de WP Rocket), p. ej. `["/wp-content/(.*).css"]`: el CSS que bloquea el renderizado se sirve desde el propio dominio, por la misma conexión que el HTML, en vez de abrir otra con el CDN antes de pintar.
- Gestión de la web (módulo `rendimiento`). Webs: hotelmiamicalella.com (Bunny CDN, 38 hojas de estilo). Sirve en cualquier web con CDN en WP Rocket.

## 2.129.0 · 24/11/2026 · PR (Claude, a petición de Enric)

- `/scripts` admite `position: "head_top"`: el código se imprime al principio del `<head>` (prioridad 1 de `wp_head`), antes de las hojas de estilo y del CSS en línea de Elementor. Sirve para precargar la imagen principal: con `head` salía al final de un `<head>` de 275 KB y el navegador la descubría tarde.
- `/seo-tech llms_static` (`true`/`false`): guarda el llms.txt de Rank Math como fichero `llms.txt` en la raíz para que el servidor lo sirva sin cargar WordPress (el virtual tardaba 2-4 s y PageSpeed daba «Timed out fetching resource» en la auditoría de llms.txt). Se rehace cada hora y 3 minutos después de publicar o guardar una entrada; solo escribe si la respuesta es Markdown con encabezado y no pisa un llms.txt que no sea nuestro. `false` lo borra. El estado devuelve `llms_static`.
- Gestión de la web (módulos `scripts` y `seo-tecnico`). Webs: hotelmiamicalella.com (PageSpeed). Sirve en todas las webs con Rank Math.

## 2.128.0 · 24/11/2026 · PR (Claude, a petición de Enric)

- `/perf fixes listing_bg` (`true` = tamaño «large», o el nombre de otro tamaño, p. ej. `"medium_large"`): en las fichas de los listados de JetEngine, las imágenes que Elementor pide a tamaño completo por etiqueta dinámica (fondo con la imagen destacada o un campo de imagen) salen a ese tamaño. Cada tarjeta dejaba de descargar la foto original (hasta 2560 px, 600-900 KB en WebP) para verse a 400 px. Solo actúa dentro de los listados; cabeceras y resto de la web igual. Al cambiarlo vacía la caché de Elementor y de WP Rocket. El estado devuelve `listing_bg.size`.
- Gestión de la web (`perf`). Webs: clubdelviatger.cat (listados de viajes: /viatges/ cargaba 38 MB de fotos). Sirve en cualquier web con listados de JetEngine con fondo dinámico.

## 2.127.0 · 23/11/2026 · PR (Claude, a petición de Enric)

- `/product shop_settings` admite `exclude_states` (p. ej. `["ES:PM","ES:GC","ES:TF","ES:CE","ES:ML"]`: quita esas provincias de las direcciones de facturación y envío, para vender solo a la península; `[]` las vuelve a poner) y `order_emails` (destinatarios de los avisos de pedido nuevo, cancelado y fallido). La respuesta trae `shipping_zones` (zonas, regiones y métodos de envío, solo lectura).
- `/product set` admite `length`, `width` y `height` (medidas del producto) y la lista devuelve `dimensions`.
- Tipología WooCommerce (módulo `productos`). Webs: comprabarbacoa.com (Josep: solo península y avisos a info@casanoguera.com e info@comprabarbacoa.com).

## 2.126.0 · 23/11/2026 · PR #194 (Claude, a petición de Enric)

- Elementor: un contenedor, sección o widget con las clases `eg-desde-AAAAMMDDHHMM` y/o `eg-hasta-AAAAMMDDHHMM` (hora de la web) solo se pinta dentro de ese intervalo, p. ej. `eg-desde-202611230000 eg-hasta-202611302359` para los banners de Black Friday. Se marcan como dinámicos para la caché de elementos de Elementor.
- `/promo purge_at` (`["2026-11-30 23:59"]`) deja programado el vaciado de la caché de WP Rocket en esos momentos, para que los banners con fecha se apaguen también en la caché de página. Solo previsualiza; guarda con `apply: true`.
- Módulos `ficha-pdf` (visibilidad condicional) y `promo` (tipología WooCommerce). Webs: nilacakes.com (Black Friday). Sirve en todas.

## 2.125.0 · 22/11/2026 · PR (Claude, a petición de Enric)

- `/product shop_settings` admite también ajustes del pago de WooCommerce: `sell_countries` (`["ES"]`: vende y envía solo a esos países; `[]` vuelve a todos), `phone_required` (teléfono obligatorio u opcional), `terms_page` (ID de la página de condiciones: WooCommerce pide aceptarlas con casilla y enlace; `0` lo quita) y `hide_paid_when_free` (si el pedido tiene envío gratuito, oculta las tarifas de pago y deja solo el gratuito y la recogida en tienda). El guardián SSH no deja guardar opciones con listas, por eso van aquí.
- `/seo-tech hide_generator: true` deja de publicar la versión de WordPress (meta generator, feeds y `?ver=` de los archivos del núcleo) y la meta generator de WooCommerce. El estado devuelve `hide_generator`.
- `/text` rechaza `replace` en forma de lista de cadenas (`["a", "b"]`): tomaba los índices 0, 1… como texto a buscar y cambiaba todos los dígitos de la web. Siguen valiendo `{"de": "a"}` y `[{"from": "...", "to": "..."}]`.
- Tipología WooCommerce (módulo `productos`), Gestión de la web (`seo-tech`) y módulo `textos`. Webs: comprabarbacoa.com (revisión previa a la publicación).

## 2.124.0 · 22/11/2026 · PR (Claude, a petición de Enric)

- **Aviso al cliente de cada post nuevo** (`includes/aviso-cliente.php`, siempre activo): cuando un post programado desde Make se publica, en el mismo momento que el aviso por email a Enric, la web manda los datos del post (dominio, título, extracto, imagen destacada, enlaces de todas las traducciones WPML) a un único escenario de Make del estudio, que busca al cliente en Notion (Clientes → sección «Avisos blog») y deja el correo preparado en Gmail. Si el dominio no tiene ficha o avisos en Notion, no pasa nada. Una vez por post (`_eg_client_noticed`).
- Nuevo `POST /client-notice`: estado y últimos envíos; `enabled: false` lo apaga en una web; `post_id`/`path` devuelve los datos que se mandarían y con `send: true` los manda (como prueba salvo `test: false`).
- Webs: todas al actualizar (los borradores solo salen para los clientes con avisos activados en Notion).

## 2.123.0 · 19/11/2026 · PR (Claude, a petición de Enric)

- `/rocket` acepta `clear_hints: true`: borra los «elementos prioritarios» de WP Rocket (Performance Hints: imagen crítica precargada, fuentes, preconnect y lazy render) con el mismo filtro que el botón «Limpiar elementos prioritarios» de su barra, y vacía la caché de páginas. Sirve cuando Rocket sigue precargando una imagen que ya no está en la página. La respuesta trae `hints` con el resultado.
- Webs: bowling-golf.cat (precargaba en la portada una foto que ya no se usa).

## 2.122.0 · 19/11/2026 · PR (Claude, a petición de Enric)

- Nuevo `POST /wpml-widgets` (Gestión de la web, módulo `wpml-widgets`, `manage_options`): registra en WPML widgets de Elementor cuyos textos WPML no muestra en su editor de traducción y que, al retraducir, se copian del original. De momento, las diapositivas de Elementor Pro (`slides`: título, descripción, texto del botón y enlace de cada diapositiva). Sin parámetros hace un diagnóstico (versión de WPML, si el widget está registrado y con qué campos, método de traducción y traducciones editadas a mano con Elementor); `enable` / `disable` con `apply: true` lo activa o lo quita.
- Webs: hotelneptuno.com.

## 2.121.0 · 19/11/2026 · PR (Claude, a petición de Enric)

- Asistente IA: acceso con **OAuth** al servidor MCP. El cliente pega `/wp-json/eg/v1/mcp` en su Claude o ChatGPT, entra con su usuario de la web y elige qué podrá hacer su asistente (blog, productos), sin URL privada. OAuth 2.1 con PKCE S256, registro dinámico de clientes (RFC 7591) y metadatos (RFC 8414 y RFC 9728) en `/.well-known/` y en `/wp-json/eg/v1/oauth/`. El 401 del servidor MCP indica dónde están los metadatos. Tokens de acceso de 1 hora y de refresco de 90 días, rotativos, guardados como hash. La pantalla «Asistente IA» explica primero esta forma y muestra el tipo de cada conexión.
- Webs: ninguna todavía (el servicio sigue apagado por defecto).

## 2.120.0 · 19/11/2026 · PR (Claude, a petición de Enric)

- Nuevo servicio **Asistente IA** (perfil cliente): servidor MCP remoto propio en `/wp-json/eg/v1/mcp/<clave>` para que el cliente cree y edite posts del blog y productos de WooCommerce desde su propio Claude o ChatGPT. Nace apagado: se activa por web con `POST /assistant` (tipología Gestión de la web, clave X-EG-Key), con los ámbitos contratados (`blog`, `productos`), si puede publicar y las reglas de estilo de la web. Conexiones por usuario de WordPress, revocables, con registro de acciones, en el nuevo menú «Asistente IA» del escritorio. Sin borrar nada ni tocar páginas, ajustes o usuarios. Detalle en el README.
- Webs: ninguna todavía (piloto para el lanzamiento de enero de 2027).

## 2.119.3 · 19/11/2026 · PR (Claude)

- `/i18n-slugs` `set`: las páginas hijas de una traducción no entraban en el cambio (get_posts pasaba por el filtro de idioma de WPML) y se quedaban sin su 301. Ahora se buscan con una consulta directa.
- Webs: hotelneptuno.com.

## 2.119.2 · 19/11/2026 · PR (Claude)

- `/backup` `run`: lanza la copia con los eventos del botón «Copia de seguridad ahora» de UpdraftPlus (`updraft_backupnow_backup_database` / `_all`). Con `run: "db"` se usaba el evento de la copia programada, que UpdraftPlus ignora cuando la base de datos y los ficheros van con el mismo horario: no se hacía nada. Nuevo `nocloud: true` para dejar la copia solo en el servidor (sin la subida remota).
- Webs: hotelneptuno.com.

## 2.119.1 · 19/11/2026 · PR (Claude)

- `/backup` `log: true` (o un número de líneas, hasta 300): devuelve el final del registro más reciente de UpdraftPlus, para ver por qué una copia no arranca o dónde se para.
- Webs: hotelneptuno.com (la copia de la base de datos lanzada no dejaba trabajo ni fichero).

## 2.119.0 · 19/11/2026 · PR (Claude)

- Nuevo módulo `/i18n-slugs` (Gestión de la web, requiere WPML): lista las traducciones publicadas cuyo slug sigue igual que el del original (`all: true` para todas), con su ruta, y con `redirects: true` las redirecciones de Redirection con avisos (`shadows_live` si tapan una página publicada, `chain`, `loop`). `set` (`{"<id>": "slug-nuevo"}`) cambia el slug y, para la entrada y sus hijas, crea la 301 de la URL vieja a la nueva, reapunta las redirecciones que iban a la vieja y desactiva las que tenían la nueva como origen. Borra el indexable de Yoast. Solo previsualiza; guarda con `apply: true`.
- Nuevo módulo `/db-clean` (Gestión de la web): informe de lo que infla la base de datos (tablas más grandes, metadatos repetidos idénticos por clave, revisiones, borradores automáticos, papelera, transitorios caducados, metadatos huérfanos, opciones con carga automática, Action Scheduler, registros de Redirection) y limpieza por partes con `parts` + `apply: true` (`dup_meta`, `revisions` con `keep`, `auto_drafts`, `trash` de más de 30 días, `transients`, `orphan_meta`, `scheduler`, `redirection_logs`, `optimize`). No limpia si hay una copia de UpdraftPlus en curso.
- Webs: hotelneptuno.com (URLs en castellano en las traducciones; `_elementor_data` repetido decenas de veces por traducción).

## 2.118.0 · 19/11/2026 · PR (Claude)

- Nuevo módulo `/scripts` (tipología Gestión de la web, capacidad `unfiltered_html`): códigos de terceros (chat, píxeles, widgets) por clave, pegados tal cual los da el proveedor, en la cabecera (`position: "head"`), justo tras `<body>` (`"body"`) o en el pie (`"footer"`). Mismo funcionamiento que `/css`: `enabled` (nace apagado), `pages` (con WPML cuentan sus traducciones), `label`, historial de 10 versiones, `rollback`, `delete`; solo previsualiza y guarda con `apply: true`, vaciando la caché de WP Rocket. Para probar sin publicar: `?eg_js=<clave>`; `?eg_js=off` quita todos en esa visita.
- `/backup`: un trabajo de UpdraftPlus sin terminar de hace más de 6 horas (p. ej. atascado reintentando la subida FTP) sale como `stale` y ya no impide lanzar una copia nueva.
- Webs: hotelneptuno.com (widget de chat HiJiffy; la subida FTP de UpdraftPlus siempre falla y dejaba el trabajo de las 06:16 en «pruning»).

## 2.117.1 · 19/11/2026 · PR (Claude)

- Seguridad, `/gateways`: el listado de ajustes de pasarelas tapaba solo los valores de primer nivel cuyo nombre parecía una clave. Ahora también tapa dentro de listas anidadas (p. ej. `webhook_data` de Stripe, que llevaba la clave secreta en claro), los nombres con `sha256` (claves de firma de Redsys) y cualquier valor con forma de clave (`sk_live_`, `sk_test_`, `whsec_`…) aunque el nombre no lo diga.
- Webs: todas las que tienen el módulo Pedidos. Detectado en casanoguera.com.

## 2.117.0 · 19/11/2026 · PR (Claude)

- `/i18n-check` `fix`: escribe textos traducidos en varias traducciones de una vez, por la misma ruta que devuelve la revisión (`{"<id de traducción>": {"<id de elemento>": {"slides.0.heading": "…"}}}`). Solo cambia rutas que ya existen y son texto; previsualiza y guarda con `apply: true`, con copia en `_eg_pub_elementor_backup` y vaciado de caché de esa página. La revisión completa amplía el tiempo máximo de ejecución.
- Webs: hotelneptuno.com.

## 2.116.0 · 19/11/2026 · PR (Claude)

- `/i18n-check` `rows: true` (con `ids`): si una traducción tiene varias filas `_elementor_data`, detalla cada una (`meta_id`, `bytes`, `md5` y `same`, cuántos textos siguen iguales al original con esa fila), para ver si la traducción buena está en una fila que Elementor no usa. Ya no cuenta `slides_name` (nombre interno del repetidor).
- Webs: hotelneptuno.com (traducciones con hasta 126 filas `_elementor_data`).

## 2.115.1 · 19/11/2026 · PR (Claude)

- `/i18n-check`: cada traducción sale una sola vez. Si una entrada tenía varias filas `_elementor_data` se repetía tantas veces como filas (en hotelneptuno.com, 26 veces la misma página) y la revisión completa acababa en error 500. Nuevo campo `meta_rows` con el número de filas.
- Webs: hotelneptuno.com.

## 2.115.0 · 19/11/2026 · PR (Claude, a petición de Enric)

- `/backup`: `in_progress` ya no da siempre `true` en webs con copias programadas (el aviso semanal de UpdraftPlus contaba como copia en curso); ahora cuenta solo lo que ya tocaba ejecutar o un trabajo de UpdraftPlus sin terminar. El estado añade `cron` (avisos de UpdraftPlus con su hora), `jobs` (trabajos en marcha: fase, tabla o entidad y errores) y `files` (últimos ficheros de la carpeta de copias). Los errores de la última copia salen con su texto en vez de «Array».
- `/backup` `run: "db"`: copia solo de la base de datos, con el destino remoto de la web.
- Webs: hotelneptuno.com (no se veía si la copia lanzada había terminado). En el resto, solo cambia la respuesta.

## 2.114.0 · 19/11/2026 · PR (Claude, a petición de Enric)

- Nuevo módulo «revision-idiomas» (tipología Gestión de la web): `POST /i18n-check`, solo lectura. Recorre las traducciones de WPML hechas con Elementor y devuelve los textos de cada widget que siguen idénticos al original en el idioma principal (también dentro de repetidores como las diapositivas). Filtros opcionales `langs`, `ids`, `widgets` y `full`. Los arreglos se hacen después con `/template patch`.
- Webs: hotelneptuno.com (banners de diapositivas en castellano en las traducciones).

## 2.113.0 · 18/11/2026 · PR (Claude, a petición de Enric)

- `/perf` `fixes`: nuevo ajuste `thumbs_webp`. Crea la copia `foto.png.webp` de cada miniatura a medida de Elementor (`uploads/elementor/thumbs`), que Imagify no convierte porque no está en la biblioteca de medios. Con el mismo nombre que usa Imagify, nginx la sirve con `try_files $uri.webp` cuando el navegador acepta WebP. Al activarlo convierte las que faltan (Imagick o GD, calidad 82; si el WebP pesa más no se guarda) y deja una tarea diaria de WP-Cron para las nuevas. Los originales no se tocan; con `false` se quita la tarea.
- Webs: clubdelviatger.cat (las miniaturas de las fichas de viajes salían en PNG). En el resto no cambia nada si no se activa.

## 2.112.0 · 18/11/2026 · PR (Claude, a petición de Enric)

- `/publish` y `/item` (cuando cambian el contenido) rehacen el meta `_wpb_shortcodes_custom_css` de WPBakery a partir de los atributos `css=".vc_custom_…{…}"` del contenido. Ese meta solo lo genera el editor de WPBakery al guardar, así que las entradas que llegaban por la API salían sin los fondos y márgenes de sus filas.
- Webs: las que usan WPBakery (desire-vips.com). En el resto no cambia nada (el contenido no lleva `.vc_custom_`).

## 2.111.0 · 17/11/2026 · PR (Claude, a petición de Enric)

- El repositorio pasa a la organización del estudio: `enricgomez-Studio/mcp_wpplugin`. `EG_PUB_REPO`, `Update URI` y los enlaces del README apuntan ahí, y la cabecera indica la licencia GPL-3.0 y el copyright de EG Creative Studio, S.L. GitHub redirige la dirección antigua, así que las webs con versiones anteriores siguen recibiendo actualizaciones; con esta ya leen directamente del repo nuevo.
- Webs: todas (solo cambia de dónde se descargan las actualizaciones).

## 2.110.0 · 17/11/2026 · PR (Claude, a petición de Enric)

- Se retira el módulo provisional de banner de cookies (`includes/cookies.php`, 2.99.0): el banner, el Consent Mode v2 y `POST /cookies` los da ahora el plugin propio EG Cookies. La opción `eg_pub_cookies` se queda en la base de datos (EG Cookies la copió al activarse) y no se borra nada.
- `/plugins`: EG Cookies se instala desde su repositorio en la organización del estudio, `enricgomez-Studio/eg-cookies`.
- Webs: sonovet.net (única que usaba el módulo; ya tiene EG Cookies 1.0.x). En las demás no cambia nada.

## 2.109.0 · 17/11/2026 · PR (Claude, a petición de Enric)

- `/product` (WooCommerce): `recount_ratings` recalcula la valoración media, el recuento por estrellas y el número de reseñas a partir de las reseñas aprobadas, como hace WooCommerce al aprobar una reseña. Acepta IDs o SKU, o `true` para todos los productos con reseñas. Por defecto solo compara lo guardado con lo calculado; `apply: true` lo guarda y purga la caché del producto.
- Motivo: en casanoguera.com Search Console marca «aggregateRating» no válido porque el Fuet Extra tiene una reseña de 5★ y `_wc_average_rating` guardado a 0.
- Webs: casanoguera.com. En las demás no cambia nada hasta que se use.

## 2.108.0 · 17/11/2026 · PR #170 y #171 (Claude, a petición de Enric)

- `/media`: `optimize` acepta `crop: {"x", "y", "w", "h"}` (píxeles de la imagen original). Recorta antes de reducir y recomprimir, para quitar márgenes o rótulos que vienen en el archivo (p. ej. «Banner web CAT_Mobile» que Canva deja debajo).
- Webs: miriamtirado.com (banners móviles de Navidad 2026). En las demás no cambia nada hasta que se use.

## 2.107.1 · 16/11/2026 · PR (Claude)

- `/localize-media`: también apunta a esta web los ficheros de plugins y temas del origen que existan aquí (p. ej. el placeholder de Elementor guardado con la URL del hotel) y devuelve `residual` con lo que aún nombre `<source>/wp-content` para revisarlo a mano.
- Webs: test-neptunoapartments.com.egserver.cloud.

## 2.107.0 · 16/11/2026 · PR (Claude, a petición de Enric)

- Nuevo `/localize-media` (módulo Medios externos, tipología Gestión de la web): copia a esta web las imágenes e iconos que se siguen cargando desde otro dominio (misma ruta en uploads, alta en Medios de los originales) y cambia las URLs en contenido, metadatos de Elementor y opciones. Por tandas (`limit`) hasta `pending: 0`.
- Webs: test-neptunoapartments.com.egserver.cloud (clon de hotelneptuno.com: separar las imágenes de las dos webs).

## 2.106.0 · 16/11/2026 · PR (Claude, a petición de Enric)

- `/gateways` (módulo Pedidos, tipología WooCommerce): ver y cambiar los ajustes de las pasarelas de pago (p. ej. Redsys: entorno, FUC, terminal, clave) y su orden en la página de pago. Las claves salen tapadas; solo guarda con `apply: true`. Sirve también para una pasarela de un plugin inactivo que ya tenga ajustes guardados.
- Webs: oidfa-spain.org (TPV de pruebas de Getnet/Redsys).

## 2.105.0 · 16/11/2026 · PR (Claude)

- `/rocket`: nuevo interruptor `manual_preload` (precarga de la caché) y nuevo parámetro `lifespan_hours` (1-48) para la vida de la caché; la vista sin parámetros muestra `lifespan` (intervalo y unidad). No admite 0: una caché que no caduca deja nonces y tokens de formularios caducados en el HTML.
- Webs: clubdelviatger.cat (formularios Formidable fallaban con caché sin caducidad).

## 2.104.1 · 16/11/2026 · PR (Claude)

- `/orders`: los campos de la pasarela ya no incluyen tokens ni identificadores de tarjeta o de usuario (p. ej. `PayTPV_TokenUser`, `PayTPV_IdUser`).
- Webs: dulcelucca.com.

## 2.104.0 · 16/11/2026 · PR (Claude, a petición de Enric)

- `/orders` (módulo nuevo «Pedidos», tipología WooCommerce): diagnóstico de pedidos de solo lectura y sin datos personales (ni nombre, email, teléfono, dirección ni IP; en notas y registros se tapan emails y tarjetas). Estado, fechas, total, pasarela, transacción, productos, notas del pedido y campos de la pasarela; con `logs` también las últimas líneas de los registros de WooCommerce de una fuente (p. ej. la pasarela) y de `fatal-errors`.
- Webs: dulcelucca.com (dos pedidos fallidos al abrir la campaña). En las demás no cambia nada hasta que se use.

## 2.103.0 · 14/11/2026 · PR (Claude, a petición de Enric)

- `/media`: nueva opción por imagen `skip_imagify: true`. Imagify no optimiza automáticamente esa subida, para imágenes que ya vienen optimizadas y que una segunda compresión pixela (banners con texto). La respuesta trae `imagify: "skipped"`.
- Webs: miriamtirado.com (banners de Navidad 2026: Imagify nivel 2 los recomprimía un 25 % más). En las demás no cambia nada hasta que se use.

## 2.102.0 · 14/11/2026 · PR (Claude, a petición de Enric)

- `/media`: nueva opción por imagen `optimize` (`true` o `{"max_width": 1920, "quality": 82, "format": "jpg"|"webp"}`). Reduce y recomprime la imagen en el servidor antes de guardarla, así se puede subir directamente desde una URL pesada (p. ej. un PNG de Drive) sin pasarla en base64. La respuesta trae `optimized` con los bytes antes y después.
- Webs: miriamtirado.com (banners de la campaña de Navidad 2026). En las demás no cambia nada hasta que se use.

## 2.101.0 · 14/11/2026 · PR (Claude, a petición de Enric)

- `/comments`: nuevo `comments: false`, que cierra los comentarios en toda la web. Los cierra en las entradas y páginas que ya existen, deja cerradas las nuevas y, mientras siga activo, WordPress no acepta comentarios ni pingbacks (formulario, REST y XML-RPC) ni pinta el formulario o los comentarios. `comments: true` quita el bloqueo. Nuevo `trash_status` (`hold` o `spam`) para mandar a la papelera todos los de ese estado. La respuesta dice si el bloqueo está activo (`comments_blocked`).
- Webs: campingelfar.com (spam en comentarios, 14/11/2026). En las demás no cambia nada hasta que se use.

## 2.100.0 · 13/11/2026 · PR #160 (Claude, a petición de Enric)

- Nuevo POST `/plugins` (siempre activo): instala y activa plugins propios desde sus releases de GitHub (`{"install": "eg-cookies"}`), los lista con su versión y la última release, o los desactiva. Solo los de la lista `eg_pub_own_plugins`; de momento EG Cookies.
- Módulo `cookies`: si el plugin EG Cookies está activo, el módulo provisional se aparta (no registra `/cookies` ni pinta su banner). EG Cookies copia su configuración al activarse. El módulo se quitará en una versión siguiente, cuando las webs que lo usan tengan EG Cookies.
- Webs: sonovet.net (paso del banner provisional a EG Cookies). En las demás no cambia nada.

## 2.99.0 · 13/11/2026 · PR (Claude)

- Nuevo POST `/cookies` (Gestión de la web, módulo `cookies`): banner de cookies propio con Google Consent Mode v2. Consentimiento por defecto denegado en el `<head>` antes de cualquier etiqueta de Google; Aceptar/Rechazar con el mismo peso; enlace a la política por idioma (WPML); textos ca/es/en; enlaces a `#cookies` reabren el banner; al rechazar borra las cookies `_ga`. Con `events` manda a GA4 los clics en teléfono, WhatsApp (también Click to Chat), reservas (`booking_hosts`) y reglas propias. Previsualiza salvo `apply:true`.
- Webs: sonovet.net.

## 2.98.0 · 13/11/2026 · PR (Claude, a petición de Enric)

- `/item` (tipología Gestión de la web, módulo fichas): `set.date` cambia la fecha de publicación (`AAAA-MM-DD` o con hora), que es la que ordena listados como el de proyectos; guarda `_wp_old_date` como WordPress. `create` (`{"post_type", "title", "slug"?, "status"?}`) crea una entrada nueva de cualquier tipo (borrador si no se dice otro estado) y le aplica en la misma llamada `set`, `meta`, `acf` y `featured_image`. `items` hace hasta 100 peticiones de `/item` en una sola llamada (cada una por separado; la respuesta trae el resultado de cada una), p. ej. retocar un campo en todas las fichas de un CPT.
- Webs: enricgomez.com (fechas y titulares de los proyectos, alta de proyectos nuevos). En las demás no cambia nada.

## 2.97.0 · 13/11/2026 · PR #157 (Claude)

- `/seo-tech` `ga4`: `"G-XXXXXXX"` guarda la ID de medición de Google Analytics 4 e imprime la etiqueta gtag.js en el `<head>` de toda la web; `""` o `null` la quita. Solo previsualiza; guarda con `apply: true`. El estado devuelve `ga4`. Sirve para webs sin Google Tag Manager, sin tocar plantillas ni fragmentos de código de Elementor.
- Webs: neptunoapartments.com (staging).

## 2.96.0 · 13/11/2026 · PR (Claude, a petición de Enric)

- `/perf` `fixes`: nuevo ajuste `img_sizes`, un mapa de id de adjunto → atributo `sizes` (filtro `wp_calculate_image_sizes`). WordPress pone «100vw hasta el ancho del tamaño elegido» y, si en el móvil la imagen ocupa menos que la pantalla, el navegador descarga una versión más grande de la necesaria (PageSpeed: «Mejorar la entrega de imágenes»). Vale para las imágenes que se pintan con `wp_get_attachment_image`, como los widgets de imagen de Elementor. Al guardarlo se vacía la caché de WP Rocket; `{}` lo quita.
- Webs: nilacakes.com (imágenes de la home). En las demás no cambia nada mientras no se active.

## 2.95.0 · 13/11/2026 · PR (Claude, a petición de Enric)

- `/promo` (tipología WooCommerce, módulo campañas): cupones de WooCommerce con fecha de inicio y de fin. `coupons: true` los lista. `coupon` crea o cambia el cupón con ese código: porcentaje (`percent`) o importe fijo (`amount`), categorías por slug o id (con WPML se añaden sus traducciones), productos, uso individual, sin productos rebajados, envío gratis, mínimo y límites de uso. WooCommerce solo tiene fecha de caducidad: la de inicio se guarda en `_eg_pub_valid_from` y, antes de esa hora, el cupón responde «todavía no está activo» (en catalán en las páginas en catalán). `delete: true` lo manda a la papelera. Como el resto de `/promo`, sin `apply: true` solo previsualiza.
- Webs: nilacakes.com (cupón de Black Friday en cookies). En las demás no cambia nada.

## 2.94.0 · 13/11/2026 · PR (Claude)

- `/seo`: nuevo campo `noindex` (true/false) en `set` o `langs` para sacar de buscadores un contenido concreto (Yoast `_yoast_wpseo_meta-robots-noindex`, Rank Math `rank_math_robots`); `false` lo devuelve al valor por defecto. La lectura muestra `seo.noindex`. Para páginas de confirmación o de uso interno.
- Webs: sonovet.net (/app-cita-confirmada/).

## 2.93.3 · 10/11/2026 · PR (Claude)

- `/perf` `cdn_fonts` con `patch_min`: borra también las filas de `wpr_preload_fonts` (precarga automática de fuentes de WP Rocket) que apuntan a ficheros de fuentes que ya no existen; Rocket las vuelve a medir en las siguientes visitas. En miriamtirado.com las páginas precargaban las Poppins con nombres viejos (404). La respuesta indica `preloads_deleted`.
- Webs: miriamtirado.com.

## 2.93.2 · 10/11/2026 · PR (Claude)

- `/perf` `cdn_fonts` con `patch_min`: las copias minificadas de Rocket del CSS de fuentes locales de Elementor se rehacen desde el CSS original de `uploads/elementor/google-fonts/css/`. En miriamtirado.com Elementor había regenerado las fuentes con nombres nuevos y la copia de Rocket seguía pidiendo las antiguas (404 en todas las Poppins). La copia `.gz` se deja siempre igual que el `.css`.
- Webs: miriamtirado.com.

## 2.93.1 · 10/11/2026 · PR (Claude)

- `/perf` `cdn_fonts`: al corregir los CSS minificados existentes rehace también su copia `.gz`, que nginx sirve directamente a los navegadores y al CDN; en la 2.93.0 el `.css` quedaba bien pero el `.gz` seguía con las URL antiguas. Con `patch_min: true` se repara en webs donde ya estaba activo.
- Webs: miriamtirado.com.

## 2.93.0 · 10/11/2026 · PR (Claude, a petición de Enric)

- `/perf` `fixes`: nuevo ajuste `cdn_fonts`. Las fuentes locales de Elementor (`uploads/elementor/google-fonts`) llevan la URL absoluta de la web dentro de su CSS y el CDN de WP Rocket no la cambia, así que el CSS salía del CDN pero las fuentes se pedían al servidor. Con el ajuste, las URL de fuentes de `wp-content` pasan al CNAME del CDN de Rocket en el CSS minificado (`rocket_css_content`) y en el HTML cacheado (`rocket_buffer`). Al activarlo corrige en su sitio los CSS minificados que ya existen (`patched` en la respuesta; `patch_min: true` lo repite), sin vaciar la caché. Solo actúa si el CDN de Rocket está activo.
- Webs: miriamtirado.com (Bunny). En las demás no cambia nada mientras no se active.

## 2.92.0 · 09/11/2026 · PR (Claude, a petición de Enric)

- Ajustes → EG Publicación: todas las tipologías que la web puede usar están activas siempre, sin marcarlas a mano: Blog y Gestión de la web en todas, Elementor si Elementor está activo y WooCommerce si WooCommerce está activo. Si uno de esos plugins se activa más tarde, su tipología se enciende sola.
- Cambia también en las webs que ya habían guardado los ajustes: la lista de tipologías marcadas que guardaban las versiones anteriores deja de contar y, al actualizar, cada web pasa a tener todo lo que puede usar. Para apagar algo en una web concreta se desmarca y se guarda (se guarda como «apagado», opción `eg_pub_types_off`). Todos los endpoints siguen pidiendo la clave `X-EG-Key`.
- Webs: todas al actualizar. Motivo: las webs nuevas de IGCAT (7) y no tener que ir web a web activando tipologías.

## 2.91.0 · 06/11/2026 · PR #148 (Claude)

- `/promo` (módulo nuevo «Campañas», tipología WooCommerce): `rules` lista las reglas de Woo Discount Rules; `clone` copia una regla (filtros y exclusiones incluidos) en otra con fechas, porcentaje, etiqueta del carrito e insignia nuevas, y `update` cambia una existente. `closure` programa el aviso de la tienda de WooCommerce en cada idioma y un cierre en el que no se puede comprar ni pagar. En cada inicio y fin se vacía la caché de WP Rocket con el cron, para que las páginas cambien a su hora. Solo previsualiza; guarda con `apply: true`.
- Webs: miriamtirado.com (campaña de Navidad y cierre del 24/12 al 6/1). En las demás no cambia nada mientras no se use.

## 2.90.0 · 05/11/2026 · PR (Claude)

- `/template` (módulo Plantillas): nuevo `{"export": true}` de solo lectura que devuelve el JSON de Elementor completo, con los ajustes de página, de todo lo publicado hecho con Elementor (páginas, entradas, productos, plantillas y kit); con una lista de IDs, solo esos. Sirve para revisar el diseño de toda una web de una vez en vez de pedirlo elemento a elemento.
- Primer uso: rediseño de oidfa-spain.org.
- Webs: todas (sin cambios de comportamiento; solo lectura).

## 2.89.0 · 05/11/2026 · PR (Claude)

- Nuevo módulo «css» (tipología Gestión de la web, `POST /css`, `includes/css.php`): hojas de estilo propias por clave que se pintan en el `<head>`, con historial de 10 versiones, `rollback` y `delete`. Cada hoja se enciende o apaga (`enabled`) y puede ir solo en unas páginas (`pages`, con sus traducciones de WPML). Para probar antes de publicar, `?eg_css=<clave>` la pinta en esa visita aunque esté apagada y `?eg_css=off` quita todas. Las hojas siguen pintándose aunque se apague la tipología: se quitan apagándolas o borrándolas.
- Primer uso: el motor de reservas de Roiback en hotelneptuno.com (clave `roiback`), con la copia de los estilos originales guardada aparte.
- Webs: hotelneptuno.com.

## 2.88.0 · 04/11/2026 · PR (Claude)

- Módulo «webapp»: pantalla de carga más ágil. Se quita en cuanto el HTML está listo (antes esperaba a todas las imágenes), con un mínimo de 0,6 s y un máximo de 3 s, y el aro gira más rápido. El logo sale redondo: se genera `round-256.png` (círculo del color de fondo con el logo y esquinas transparentes) junto al resto de iconos.
- Webs: test-pizzeriadoncarlo.com.egserver.cloud.

## 2.87.1 · 04/11/2026 · PR (Claude)

- Módulo «webapp»: la pantalla de carga sale cada vez que se abre la app (primera página sin página anterior), no una vez por sesión, porque iOS conserva la sesión al volver a abrirla; se mantiene al menos 1,1 s para que se vea.
- Webs: test-pizzeriadoncarlo.com.egserver.cloud.

## 2.87.0 · 04/11/2026 · PR (Claude)

- Módulo «webapp», carga más rápida con la app instalada: el service worker usa «navigation preload» (la página se pide a la vez que arranca) y, al instalarse, deja ya guardados el CSS, el JS y las fuentes de la página de inicio.
- Pantalla de carga solo dentro de la app instalada (`settings.splash`, activada por defecto): el icono sobre el color de fondo con un aro girando al abrirla (una vez por sesión, se quita al cargar o a los 5 s como máximo) y una barra fina arriba al pasar de una página a otra. En el navegador no cambia nada.
- Webs: test-pizzeriadoncarlo.com.egserver.cloud.

## 2.86.0 · 04/11/2026 · PR (Claude)

- Módulo «webapp»: en iPhone, al abrir «Ver cómo» el aviso baja junto a la barra de Safari y una línea discontinua animada lo une con la flecha, que lleva un pulso para que se vea bien dónde tocar. Añade la clase `eg-wa-guide` al body mientras la guía está abierta (para ocultar barras fijas propias de la web).
- Webs: test-pizzeriadoncarlo.com.egserver.cloud.

## 2.85.0 · 04/11/2026 · PR (Claude)

- Módulo «webapp»: la guía de instalación en iPhone admite hasta 3 pasos (`install.ios_step3`) y el icono `{menu}` (el botón de la izquierda de la barra de Safari en iOS 26). Por defecto: menú de la barra → Compartir → «Añadir a pantalla de inicio». `install.ios_arrow` coloca la flecha (p. ej. `18%`, debajo del botón del menú).
- Webs: test-pizzeriadoncarlo.com.egserver.cloud.

## 2.84.1 · 04/11/2026 · PR (Claude)

- Módulo «webapp»: `install.days` admite 0, para que el aviso de instalación vuelva a salir en cada visita aunque se cierre (útil para pruebas). Con 1 o más, los días que tarda en volver a salir tras cerrarlo.
- Webs: test-pizzeriadoncarlo.com.egserver.cloud.

## 2.84.0 · 04/11/2026 · PR (Claude)

- Módulo «webapp»: el aviso de instalación en iPhone ya no es solo texto. Muestra un botón «Ver cómo» que despliega dos pasos con el icono real de Compartir y el de «Añadir a pantalla de inicio», y una flecha animada que señala la barra de Safari (solo iPhone; sin animación si el móvil pide menos movimiento). Ajustes nuevos `install.ios_button`, `install.ios_step1` e `install.ios_step2` ({share} y {add} se cambian por los iconos); `install.ios_text` desaparece. Apple no deja instalar con un botón, así que el último paso sigue siendo del usuario.
- Webs: test-pizzeriadoncarlo.com.egserver.cloud.

## 2.83.0 · 04/11/2026 · PR (Claude)

- Nuevo módulo «webapp» (tipología Gestión de la web, `POST /webapp`): la web como aplicación instalable (PWA). Manifiesto e iconos generados a partir de una imagen (192, 512, maskable y Apple), metas de iOS/Android, service worker (las páginas siempre de la red, caché solo de CSS/JS/fuentes/imágenes, página propia sin conexión con teléfono, nunca carrito, checkout ni mi cuenta) y aviso de instalación (botón en Android/Chrome, instrucciones en iPhone). Apagado por defecto (`settings.enabled`); al apagarlo, los móviles que lo tenían reciben un service worker que se desinstala solo.
- Avisos push de pedido (Web Push con VAPID, cifrado aes128gcm propio, sin librerías): en la página de pedido recibido se ofrece «¿Te avisamos?»; al cambiar el estado del pedido se envía el aviso con el mismo texto del SMS de Twilio. Si el aviso llega, el SMS de WooCommerce Twilio SMS Notifications de ese cambio no se envía (`replace_sms`); sin push, el SMS sale como siempre. Ruta pública `POST /webapp-subscribe` (valida la clave del pedido) y `test_push` para probar.
- Webs: test-pizzeriadoncarlo.com.egserver.cloud. En las demás no cambia nada mientras no se active.

## 2.82.0 · 04/11/2026 · PR (Claude)

- `/template` admite `id` + `build`: pasa a Elementor una página o entrada hecha con el editor clásico (guarda el JSON, la marca como Elementor y pone la plantilla de página). No sobrescribe contenidos que ya usan Elementor.
- Webs: test-pizzeriadoncarlo.com.egserver.cloud (Términos y condiciones de compra con el diseño nuevo). En las demás no cambia nada mientras no se use.

## 2.81.0 · 04/11/2026 · PR (Claude)

- `/seo-tech` admite `rankmath_settings` (cambia claves de los ajustes de Rank Math: títulos y SEO local, generales y sitemap) y `rankmath_get` (lee esos ajustes). Solo previsualiza; guarda con `apply: true`.
- Webs: test-pizzeriadoncarlo.com.egserver.cloud (SEO local del restaurante y títulos con Rank Math). En las demás no cambia nada mientras no se use.

## 2.80.0 · 04/11/2026 · PR (Claude)

- Nuevo `/hpos` (tipología Gestión de la web, módulo «hpos», requiere WooCommerce): estado de HPOS (almacenamiento principal, sincronización, pedidos pendientes y compatibilidad de los plugins activos), activar o desactivar la sincronización, sincronizar lotes al momento y cambiar el almacenamiento principal con la función de WooCommerce. Solo previsualiza; aplica con `apply: true`.
- Webs: test-pizzeriadoncarlo.com.egserver.cloud (prueba de HPOS antes de la web real). En las demás no cambia nada mientras no se use.

## 2.79.0 · 04/11/2026 · PR (Claude)

- Nuevo `/cleanup` (tipología Gestión de la web, módulo «limpieza»): busca y quita scripts inyectados identificados por una firma (`signature`) del contenido de las entradas y de los metadatos de texto plano. Las opciones solo se listan. Solo previsualiza; con `apply: true` quita los bloques `<script>` con la firma sin cambiar la fecha de modificación y vacía WP Rocket.
- Webs: test-pizzeriadoncarlo.com.egserver.cloud (script de redirección a spam en 54 entradas). En las demás no cambia nada mientras no se use.

## 2.78.0 · 04/11/2026 · PR (Claude)

- `/wc-emails` admite `style` (colores, logo de cabecera, alineación, fuente y pie de los emails de WooCommerce), `css` (CSS propio que WooCommerce pasa a estilos en línea al enviar) y `preview` (HTML del email con el pedido de ejemplo de WooCommerce, mostrando los cambios aún sin guardar). Solo previsualiza; guarda con `apply: true`. Al desactivar el plugin el CSS propio deja de aplicarse; los colores y el logo quedan en los ajustes de WooCommerce.
- Webs: test-pizzeriadoncarlo.com.egserver.cloud (emails con el diseño de la web). En las demás no cambia nada mientras no se use.

## 2.77.0 · 04/11/2026 · PR (Claude)

- `/template` admite `id` + `conditions` sin más datos: cambia solo las condiciones de visualización de una plantilla que ya existe (p. ej. una hecha a mano en Elementor), sin tocar su diseño. Rehace la caché de condiciones de Elementor Pro y vacía WP Rocket. La respuesta trae `conditions_before` y `conditions`. Antes las condiciones solo se guardaban al crear o reescribir una plantilla con `key`.
- Webs: campingelfar.com (el listado del blog, plantilla 8982, también para categorías y etiquetas). En las demás no cambia nada mientras no se use.

## 2.76.0 · 04/11/2026 · PR (Claude)

- `/theme` admite `gtranslate`: cambia ajustes que ya existen en la opción de GTranslate (solo valores simples), p. ej. quitar el selector flotante o cambiar el aspecto del selector. La respuesta trae los ajustes actuales. Solo previsualiza; guarda con `apply: true`.
- Webs: test-pizzeriadoncarlo.com.egserver.cloud (selector de idioma en la cabecera). En las demás no cambia nada mientras no se use.

## 2.75.0 · 04/11/2026 · PR (Claude)

- `/product` (WooCommerce) admite `shop_settings`: revisa y cambia cómo se añade al carrito. `ajax_archive` (AJAX de WooCommerce en listados), `ajax_single` (AJAX en la ficha de JetWooBuilder, si está instalado) y `redirect_to_cart` (ir al carrito tras añadir). Solo previsualiza; guarda con `apply: true` y vacía la caché de WP Rocket.
- Webs: test-pizzeriadoncarlo.com.egserver.cloud (compra rápida sin salir de la página). En las demás no cambia nada mientras no se use.

## 2.74.0 · 04/11/2026 · PR (Claude)

- `/product` (WooCommerce) admite `cart_texts`: cambia el texto del botón de añadir al carrito en la ficha (`single`) y en listados y tarjetas (`loop`), por categoría de producto (slug) o para todos (`*`). Solo previsualiza; guarda con `apply: true`. Vacía la caché de WP Rocket al guardar.
- Webs: test-pizzeriadoncarlo.com.egserver.cloud («¡Al horno!» en pizzas, «¡Al pedido!» en bebidas, postres y vinos). En las demás no cambia nada mientras no se use.

## 2.73.0 · 04/11/2026 · PR (Claude)

- `/theme` revisa plugins sin tocar nada: `plugins: true` los lista con versión, estado y actualización disponible; `widget` dice qué plugin y fichero pintan un widget de Elementor; `read` lista los ficheros de un plugin o devuelve uno (.php, .css, .js, .json, .txt, .md; máx. 300 KB). Sirve para revisar plugins a medida en webs alojadas fuera del servidor.
- Webs: campingelfar.com (widget de alojamientos de la home). En las demás no cambia nada mientras no se use.

## 2.72.0 · 04/11/2026 · PR (Claude)

- `/term` organiza categorías (y cualquier taxonomía pública): `list: true` lista los términos en todos los idiomas (id, nombre, slug, entradas, idioma y trid de WPML) y, con `posts: true`, las entradas publicadas, programadas y en borrador con su fecha, idioma y categorías. `create` crea términos en un idioma y los enlaza como traducción (`translation_of`); `assign` cambia las categorías de cada entrada. Sin `apply: true` solo previsualiza.
- Webs: campingelfar.com (categorías del blog). En las demás no cambia nada mientras no se use.

## 2.71.1 · 03/11/2026 · PR (Claude)

- `/template` (Elementor): al crear una plantilla nueva con `conditions` y `lang`, las condiciones se guardan después de asignar el idioma de WPML. Antes la caché de condiciones de Elementor Pro se rehacía cuando la plantilla aún no tenía idioma, la dejaba fuera y no se aplicaba hasta volver a guardarla.
- Webs: campingelfar.com (plantilla de resultados de búsqueda). Afecta a cualquier web con WPML que cree plantillas con condiciones.

## 2.71.0 · 03/11/2026 · directo a main (Claude, a petición de Enric)

- Ajustes → EG Publicación: en una web donde el plugin se instala por primera vez (sin ajustes guardados), vienen marcadas todas las tipologías que la web puede usar: Blog y Gestión de la web siempre, Elementor si Elementor está activo y WooCommerce si WooCommerce está activo. Antes solo venía el Blog y los demás endpoints respondían 404 hasta marcarlos a mano. Mientras no se guarden los ajustes, una tipología que pase a cumplir su requisito (p. ej. instalar Elementor después) se activa sola; al guardar, manda lo marcado.
- IndexNow (Ajustes → EG IndexNow): si nunca se ha guardado el ajuste, viene activado, salvo en webs ocultas a los buscadores (staging) o si ya avisa otro plugin (Rank Math con Instant Indexing, All in One SEO, SEOPress o el plugin IndexNow), para no enviar dos veces. Un ajuste guardado se respeta.
- Webs que ya guardaron los ajustes o que vienen de la 2.7.x o anterior: no cambia nada. Una web que nunca guardó los ajustes pasa también a tener todas las tipologías disponibles (todos los endpoints siguen pidiendo la clave `X-EG-Key`).
- Webs: test-nuriagrima.cat.egserver.cloud (staging nuevo). Afecta a las instalaciones nuevas.

## 2.70.0 · 03/11/2026 · PR (Claude)

- `/template` (Elementor) admite `list: true`: devuelve, sin cambiar nada, las plantillas de Elementor de todos los idiomas (id, título, tipo, estado, idioma de WPML, condiciones del Theme Builder, clave de EG) y la portada y la página de entradas de Ajustes → Lectura.
- Webs: campingelfar.com (plantillas del blog). En las demás no cambia nada mientras no se use.

## 2.69.0 · 03/11/2026 · PR (Claude)

- `/comments`: `trash` (lista de IDs) manda comentarios a la papelera y `pings: false` desactiva pingbacks y trackbacks (no avisa a los enlazados, no los acepta en entradas nuevas y los cierra en las existentes). Solo previsualiza; guarda con `apply: true`.
- Webs: hotelmiamicalella.com (autopingback del post del Ironman). Sirve en todas.

## 2.68.0 · 03/11/2026 · PR (Claude)

- Aviso por email de post publicado: cada idioma lleva ya su enlace (/ca/, /en/, /fr/...). Antes, en el wp-cron WPML usaba el idioma por defecto y todas las traducciones salían con la URL del castellano. El original va primero.
- Nuevo `POST /comments` (tipología Gestión de la web): lista comentarios, pingbacks y trackbacks de cualquier estado con autor, URL de origen, IP y entrada. Filtros `type`, `status`, `post_id`, `limit`. Solo lectura.
- Webs: hotelmiamicalella.com (aviso del post del Ironman y revisión de un pingback). Sirve en todas.

## 2.67.0 · 03/11/2026 · PR #121 (Claude)

- Nuevo `POST /wc-emails` (tipología Gestión de la web, requiere WooCommerce): lista los emails de WooCommerce y, con `extra` (`{"customer_completed_order": {"es": "…", "ca": "…"}}`), añade un texto al final del email en el idioma del pedido (WPML), p. ej. la petición de reseña con el enlace directo a Google. Se aplica con un filtro: el email de WooCommerce no cambia. Solo previsualiza; guarda con `apply: true`.
- Webs: nilacakes.com (reseñas de Google en el email de pedido completado). Sirve en todas las tiendas.

## 2.66.1 · 03/11/2026 · PR (Claude)

- Visibilidad `eg-si-meta-<clave>` (desde 2.65.0): los elementos con esa clase se marcan como dinámicos para la caché de elementos de Elementor. Antes la caché guardaba el elemento ya pintado y la condición solo se evaluaba una vez para todas las fichas (el bloque de la ficha técnica salía también en productos sin PDF).
- Webs: comprabarbacoa.com (staging). Sirve en todas las que usan la clase.

## 2.66.0 · 03/11/2026 · PR #119 (Claude)

- `/theme`: `lang_labels` también cambia, solo en ese idioma de WPML, textos fijos de plugins (gettext) por su original o por su traducción, p. ej. `{"ca": {"Pickup date": "Data de recollida"}}` para plugins sin traducción al catalán.
- `/wpml-strings`: `context: "*"` busca en todos los contextos y `value` busca por el texto original (p. ej. el título de una pasarela de pago).
- Webs: nilacakes.com (checkout en catalán: fechas de recogida y pago con Redsys). Sirve en todas las que usan WPML.

## 2.65.0 · 03/11/2026 · PR (Claude)

- Ficha técnica en PDF de los productos en un campo propio, `ficha_tecnica_pdf` (URL), con un recuadro «Ficha técnica (PDF)» en la ficha del producto en wp-admin para elegirlo de la biblioteca o pegar la URL. Elementor Pro lo lee con la etiqueta dinámica «Campo personalizado».
- Visibilidad condicional en Elementor: un elemento con la clase CSS `eg-si-meta-<clave>` solo se pinta si la entrada actual tiene ese metadato con valor (p. ej. el bloque de descarga solo sale en los productos con PDF).
- Nuevo `POST /ficha-pdf` (cualquier tipología, requiere WooCommerce): estado, y con `migrate: true` pasa el primer enlace .pdf de cada descripción al campo y quita ese bloque del texto; `copy: true` sube antes el PDF a la biblioteca. Solo previsualiza; guarda con `apply: true`.
- Webs: test-cbarbacoa.com (fichas técnicas de los productos OFYR y Kamado Joe).

## 2.64.0 · 03/11/2026 · PR (Claude)

- `/cpt`: `fields` añade, cambia o quita campos de un CPT de JetEngine que ya existe (antes solo se podían poner al crearlo) y `labels` cambia sus etiquetas. Mismo formato simplificado que al crear el CPT; los valores guardados no se tocan.
- Webs: test-viajestauro.com (campo de vídeo de los eventos). Sirve en todas las que usan JetEngine.

## 2.63.2 · 03/11/2026 · PR (Claude)

- `/import-wp`: el extracto del post también se limpia de shortcodes de WPBakery (antes se guardaba con `[vc_row]…` y salía así en los listados del blog).
- Webs: test-viajestauro.com. Sirve en todas.

## 2.63.1 · 03/11/2026 · PR (Claude)

- `/import-wp`: limpia los restos de maquetadores de la web de origen que aquí no existen. Quita los shortcodes de WPBakery (`[vc_row]`, `[vc_column_text]`…, conservando el texto y las imágenes de dentro; `[vc_btn]` desaparece), el envoltorio `wpb-content-wrapper`, los `<style>` que imprimen los shortcodes del tema (The7 y similares) y los párrafos vacíos que quedan. Los enlaces a páginas de la web de origen pasan al post importado con el mismo slug o, si no existe, se quedan solo en texto (avisa en `notes`).
- Webs: test-viajestauro.com (14 posts antiguos con WPBakery que se veían como texto). Sirve en todas.

## 2.63.0 · 03/11/2026 · PR #114 (Claude)

- `/wcpa-forms`: también lista (`type: "options"`), copia y traduce las listas de opciones globales de WCPA (`wcpa_pt_options`, JSON en `_wcpa_options_data`). Los formularios las usan por su clave y, si la traducción está vacía, WCPA muestra las opciones del idioma principal.
- Webs: nilacakes.com (8 listas de opciones en catalán: entrepans, begudes, cookies…).

## 2.62.0 · 03/11/2026 · PR #113 (Claude)

- Nuevo `POST /wcpa-forms` (módulo «WCPA», Gestión de la web): lista los formularios de Acowebs WooCommerce Custom Product Addons con su idioma de WPML, si tienen campos y sus textos. `copy` (`{"<origen>": <destino>}`) copia los ajustes y campos de WCPA de un formulario a otro y `translate` (`{"Bebida": "Beguda"}`) traduce los textos que se ven (no los valores internos de las opciones). Con `apply: true` vacía las cachés de WCPA, que no caducan, en todos los idiomas.
- Motivo: la traducción automática de WPML crea los formularios traducidos sin campos, y la ficha en ese idioma no muestra opciones.
- Webs: nilacakes.com (13 formularios en catalán). Sirve en todas las webs con WCPA y WPML.

## 2.61.0 · 03/11/2026 · PR #112 (Claude)

- `/theme` `lang_labels`: también se aplica al HTML entero de cada plantilla o página de Elementor (`elementor/frontend/the_content`), porque con la caché de elementos de Elementor el widget no se vuelve a pintar y el texto no cambiaba. Al guardar un cambio de `lang_labels` vacía esa caché (`_elementor_element_cache`) y los CSS de Elementor.
- Webs: nilacakes.com («Ara personalitza'l...» en la ficha de producto en catalán).

## 2.60.0 · 03/11/2026 · PR #111 (Claude)

- `/redirect` con `regex`: `id` cambia una redirección de Rank Math que ya existe (patrón, destino y código) en lugar de crear otra, y `status: "inactive"` la deja desactivada. Devuelve `status`.
- Webs: nilacakes.com (corregir la redirección de las URL catalanas /ca/producto/). Sirve en todas con Rank Math.

## 2.59.0 · 03/11/2026 · PR (Claude)

- `/media` admite vídeo: un `url` o `filename` acabado en `.mp4` o `.webm` se sube a la biblioteca como vídeo (antes se forzaba a imagen y fallaba). El `b64` acepta cualquier tipo en la cabecera `data:`. Sirve para poner vídeos de fondo en cabeceras de Elementor.
- Webs: test-cbarbacoa.com (vídeo de la cabecera de la home). Sirve en todas las webs con la tipología Elementor.

## 2.58.0 · 03/11/2026 · PR (Claude)

- Nuevo `POST /backup` (siempre activo, cualquier tipología): copias de UpdraftPlus desde Make. Sin parámetros devuelve el estado: la última copia (fecha, si terminó bien y sus errores), las cinco últimas del historial, si hay una en curso y el destino remoto. Con `run: true` lanza una copia completa (base de datos y archivos) con los ajustes de UpdraftPlus de la web, en segundo plano con el cron de WordPress. Si ya hay una en curso, no lanza otra.
- Webs: test-cbarbacoa.com (copia antes de cambiar la tipografía). Sirve en todas las webs con UpdraftPlus.

## 2.57.0 · 03/11/2026 · PR #108 (Claude)

- `/wpml-strings` (nuevo, módulo de enlaces): lista y traduce cadenas de WPML String Translation (`context`, `name`, `set` con `id`/`lang`/`value`) y con `flush: true` regenera los enlaces permanentes y vacía WP Rocket. Sirve para traducir las bases de URL de WooCommerce (`producto` → `producte`).
- `/redirect`: nuevo `regex` para guardar en Rank Math una redirección por expresión regular (p. ej. `^ca/producto/(.*)$` → `/ca/producte/$1`).
- `/theme`: nuevo `lang_labels` (`{"ca": {"de": "a"}}`) cambia textos de widgets de Elementor solo en ese idioma de WPML, al pintar el widget; el estado devuelve `lang_labels`.
- Webs: nilacakes.com (base de producto en catalán, redirecciones y «Ara personalitza'l…»). Sirve en todas con WPML.

## 2.56.0 · 03/11/2026 · PR (Claude)

- `/status`: nuevo `gone` (`410`, o `{"code": 301, "to": "/ruta/"}`). Al despublicar, guarda en cada entrada que estaba publicada la redirección de la URL que tenía en su idioma, con el mismo sistema que `/redirect` (Rank Math, Redirection o la lista propia del plugin). Con `with_translations` da de baja una página en todos los idiomas en una sola llamada, sin tener que buscar la URL traducida (WPML traduce el slug). Cada entrada devuelve `redirect` con `from`, `code` y `ok`.
- Webs: desire-vips.com (bajas de perfiles: borrador en ES y EN + 410). Sirve en todas.

## 2.55.0 · 02/11/2026 · PR (Claude)

- `/template` con `id`: nuevo `insert_after` (`{"<id de elemento>": {elemento} o [elementos]}`) añade elementos nuevos justo detrás de ese elemento, en el mismo contenedor, sin reenviar el contenedor ni rehacer sus otros hijos (si el elemento nuevo no trae `id`, se le asigna uno). Devuelve `inserted_after`. Se combina con `patch`, `replace` y `remove` y guarda la copia en `_eg_pub_elementor_backup`.
- `/template` con `id` y `get`: lee sin cambiar nada. `["<id>", …]` devuelve esos elementos completos (ajustes e hijos); `true` devuelve el árbol de la página o plantilla (id y tipo de cada elemento).
- Webs: test-cbarbacoa.com (carrito de Elementor Pro en la cabecera junto al botón «Tienda Online»). Sirve en todas.

## 2.54.0 · 02/11/2026 · PR (Claude)

- `/seo-tech` (módulo SEO técnico): nuevo `rankmath_modules` (`{"redirections": "on"|"off", …}`) activa o desactiva módulos de Rank Math con su propia función; al activar, Rank Math crea las tablas que falten. Activar un módulo ya activo cuenta como cambio, para poder reparar sus tablas. El estado devuelve `rank_math_modules` y `rank_math_tables`. Solo con `apply: true`.
- Motivo: en test-cbarbacoa.com el módulo de redirecciones estaba activo sin sus tablas; cada visita escribía errores de base de datos tan largos que nginx cortaba con 502 («upstream sent too big header») al añadir al carrito. Sirve en todas las webs con Rank Math.

## 2.53.0 · 02/11/2026 · PR (Claude)

- `/product` (módulo Productos): nuevos `upsell_ids` y `cross_sell_ids` en `set` para relacionar productos: ventas dirigidas («Quizás te interese…» en la ficha) y ventas cruzadas (en el carrito). Se dan como lista de IDs o SKU; `[]` los quita. No admite el propio producto ni repetidos, avisa en `notes` de los que no encuentra y con `dry_run` solo dice qué cambiaría. `list` devuelve además `tags`, `upsell_ids` y `cross_sell_ids` de cada producto.
- Webs: test-cbarbacoa.com (relacionar los productos OFYR, Kamado Joe, accesorios y mobiliario). Sirve en todas las webs con WooCommerce.

## 2.52.0 · 01/11/2026 · PR (Claude)

- `/item` (módulo Fichas): nuevo `acf_new` (`[{"name", "label", "type"?}]`) añade campos al grupo de ACF de la entrada (el del campo que diga `group_of`, o el primero), de tipo interruptor (`true_false`) si no se indica otro (`text`, `textarea`, `number`, `image`, `url`). No duplica un campo que ya exista con ese nombre (sale en `existing`) y devuelve en `created` la clave de cada campo nuevo. Solo con grupos guardados en la base de datos. Con `dry_run` solo dice qué crearía. Para darles valor, una llamada `acf` aparte.
- Webs: test-neptunoapartments.com (interruptores del equipamiento de los apartamentos). Sirve en todas las webs con ACF.

## 2.51.1 · 01/11/2026 · PR #102 (Claude)

- `/template` con `images`: si un ID de adjunto nuevo no existe en la biblioteca de medios ya no se ignora sin avisar; sale en `bad_images` (y si no queda ninguna foto válida que cambiar, la llamada da error `eg_bad_image`).
- Webs: test-neptunoapartments.com. Sirve en todas.

## 2.51.0 · 01/11/2026 · PR #101 (Claude)

- `/template` con `id`: nuevo `images` (`{"<ID de adjunto actual>": <ID de adjunto nuevo>}`) cambia fotos en el sitio en una página o plantilla de Elementor, en cualquier control de imagen (imagen, fondo, fondo superpuesto o al pasar el ratón, diapositivas, cajas, galerías), sin tocar el resto ni los ids de los elementos. Devuelve en `images` cuántas veces cambió cada foto y en `missing` las que no estaban. Se puede combinar con `patch`, `replace` y `remove`, y guarda la copia en `_eg_pub_elementor_backup`.
- Webs: test-neptunoapartments.com (cambiar las fotos heredadas del hotel por las de los apartamentos). Sirve en todas las webs con Elementor.

## 2.50.0 · 01/11/2026 · PR #100 (Claude)

- `/internal-links` (módulo Enlaces): busca en el JSON de Elementor de todas las páginas y plantillas los enlaces escritos a mano que apuntan a una entrada de la propia web (botones, imágenes, títulos, listas de iconos y cualquier control de enlace, también en repetidores) y, en los menús, los elementos con enlace personalizado a la web. Sin `apply` solo los lista; con `apply: true` les pone la etiqueta dinámica «Enlace interno» con el ID de la entrada (la URL queda de respaldo) y pasa los elementos de menú a enlace de entrada. `domains` añade otros dominios que cuentan como internos e `ids` limita a unas entradas. Deja fuera anclas, parámetros, tel:, mailto: y externos, y lista en `unresolved` los que no corresponden a ninguna entrada. Guarda la copia en `_eg_pub_elementor_backup`.
- Webs: test-neptunoapartments.com (enlaces internos dinámicos para WPML y cambios de URL). Sirve en todas las webs con Elementor Pro.

## 2.49.0 · 01/11/2026 · PR #99 (Claude)

- `/cpt`: nuevo `rewrite` (`{"<post_type>": "<base>"}`) cambia la base de las URL de un tipo de contenido ya registrado, sea de CPT UI (no hace falta JetEngine) o de JetEngine. Regenera los enlaces permanentes en la petición siguiente, borra los indexables de Yoast de ese tipo para que el canonical y el sitemap salgan con la URL nueva y avisa si ya hay una página con esa ruta y el CPT tiene archivo. Con `dry_run` solo dice qué cambiaría.
- Webs: test-neptunoapartments.com (las fichas de apartamento pasan de /habitacion/ a /apartamentos-calella-costa-barcelona/, como en la web actual).

## 2.48.1 · 01/11/2026 · PR #98 (Claude)

- `/form` con `settings`: rehace el CSS del formulario (Forminator solo lo rehacía al guardar desde el admin), así los cambios de color del botón se ven al momento.
- Webs: hotelneptuno.com (botón de los formularios de eventos blanco sobre fondo blanco).

## 2.48.0 · 01/11/2026 · PR #97 (Claude)

- `/form`: `where: true` dice en qué entradas (páginas, plantillas de Elementor, contenido) se usa el formulario, con su idioma y el elemento de Elementor. `copy: true` (con `title`) crea una copia del formulario y devuelve su ID. `swap` (`{"to": ID, "pages": [IDs]}`) cambia en esas entradas el formulario por otro. Así cada idioma puede tener su propio formulario traducido cuando todos compartían uno.
- Webs: hotelneptuno.com (el mismo formulario de contacto en castellano en todos los idiomas).

## 2.47.0 · 01/11/2026 · PR #96 (Claude)

- `/form` (módulo nuevo «Formularios», tipología Gestión de la web): lee y cambia los textos de un formulario de Forminator (etiquetas, placeholders, texto de aceptación, opciones, botón de enviar y mensajes) sin tocar el resto. Los cambios se mezclan con lo que hay.
- Webs: hotelneptuno.com (formularios de contacto, trabaja con nosotros y eventos con los textos en castellano en ca/en/fr/de).

## 2.46.1 · 01/11/2026 · PR #95 (Claude)

- `/item`: al cambiar `slug`, `parent`, `title` o `status` en una web con Yoast, borra el indexable de Yoast de la entrada y de sus hijas para que lo rehaga en la siguiente visita. Como `/item` guarda sin `wp_update_post`, Yoast seguía sirviendo el canonical, el og:url y el sitemap con la URL antigua. La respuesta lo indica en `changes` (`yoast_indexable`).
- Webs: shamaspa.com (canonical de /spa/ apuntando a /spa-2/). Afecta a todas las webs con Yoast cuando se use `/item` para esos campos.

## 2.46.0 · 01/11/2026 · PR #94 (Claude)

- `/redirect` sin Rank Math ni Redirection: la redirección la guarda el propio EG Publicación (opción `eg_pub_redirects`, `plugin: eg-publicacion` en la respuesta) y la aplica solo cuando la URL de origen da 404, en `template_redirect` antes de `redirect_canonical`, para que WordPress no adivine otra página. 410 y 451 devuelven ese código. Con Rank Math o Redirection no cambia nada.
- Webs: shamaspa.com (sin plugin de redirecciones; quitar el «-2» de las URL de spa y de la página de litigios con su 301).

## 2.45.0 · 01/11/2026 · PR #93 (Claude)

- `/redirect`: si la web no tiene Rank Math, guarda la redirección en el plugin Redirection (primer grupo activo de WordPress, origen exacto con barra final; si ya hay una con ese origen, la cambia). 410 y 451 se guardan como error. La respuesta trae `plugin` (`rank-math` o `redirection`). Con Rank Math no cambia nada.
- Webs: hotelneptuno.com (Yoast + Redirection; URL traducidas de equipo, servicios y ofertas con 301 desde las antiguas).

## 2.44.0 · 30/10/2026 · PR #92 (Claude)

- `/perf` `fixes`: ajustes de rendimiento del servidor que se activan o quitan desde el endpoint (opción `eg_pub_perf_fixes`). El primero, `jet_validator`: JetElements 2.9.2.7 vuelve a montar la lista completa de controles de cada elemento de Elementor (con los registros de iconos y animaciones) al pintarlo, al generar su CSS y al cargar cada documento. El ajuste cambia esos tres ganchos por los mismos pasos con la lista guardada por tipo de elemento durante la petición. Si no encuentra los tres ganchos (otra versión de JetElements), no toca nada y lo dice en `fixes.jet_validator.active`.
- Webs: miriamtirado.com (0,7 s por página sin caché, 2 s en frío). En las demás no cambia nada mientras no se active.

## 2.43.1 · 30/10/2026 · PR #91 (Claude)

- `/perf`: `wait: false` lanza las páginas sin esperarlas (para las que tardan más de un minuto, como el carrito de miriamtirado.com) y `results: true` recoge después los perfiles guardados. El mu-plugin sigue midiendo aunque se corte la conexión.
- Webs: miriamtirado.com.

## 2.43.0 · 30/10/2026 · PR #90 (Claude)

- `/perf` (módulo nuevo «Perfil», tipología Gestión de la web): mide en el propio servidor qué plugin se come el tiempo de cada página pública o del admin, sin caché: carga de cada plugin, funciones enganchadas por plugin, las más lentas, SQL, llamadas HTTP externas y memoria. Instala el mu-plugin `eg-pub-perfil.php`, inerte salvo con el token de un solo uso que genera el endpoint; `uninstall: true` lo quita.
- Webs: miriamtirado.com (páginas sin caché de 3 a 8 s y admin lento). En las demás no cambia nada mientras no se use.

## 2.42.0 · 30/10/2026 · PR #89 (Claude)

- `/seo-tech` `ai_catalog`: sirve `/.well-known/ai-catalog.json` (catálogo de Agentic Resource Discovery, `specVersion` 1.0, `host` y una entrada con el `llms.txt` de la web si existe, con `representativeQueries`), como JSON con `Access-Control-Allow-Origin: *`. Se calcula al guardar con `apply: true`; `false` lo quita y la ruta vuelve a dar 404. PageSpeed (Lighthouse 13.5, categoría experimental «Agentic browsing») marcaba «El esquema ai-catalog.json no es válido».
- Webs: nilacakes.com. En las demás no cambia nada mientras no se use.

## 2.41.3 · 30/10/2026 · PR #88 (Claude)

- `/rocket` `clear`: purga Cloudflare directamente con su API (purge_everything), usando el email, la clave y la zona guardados en el complemento de Cloudflare de WP Rocket. En la 2.41.2 el complemento no purgaba al vaciar desde la API REST. La respuesta trae `cloudflare` (`ok` y errores), o `null` si el complemento no está configurado.
- Webs: sonovet.net.

## 2.41.2 · 30/10/2026 · PR #87 (Claude)

- `/rocket`: `clear: true` vacía la caché de WP Rocket igual que su botón, así que también purga Cloudflare cuando su complemento está activo (vaciar los ficheros por SSH no lo hace). La respuesta dice `cleared`.
- Webs: sonovet.net (Cloudflare con caché de HTML). En las demás no cambia nada mientras no se use.

## 2.41.1 · 30/10/2026 · PR #86 (Claude)

- `/seo-tech` `inspect`: cada página trae `cache` con las cabeceras `cf-cache-status`, `cache-control`, `age`, `server` y `x-powered-by`, si el HTML lo ha servido WP Rocket (`rocket`) y los segundos que tardó (`seconds`). Para comprobar la caché de Cloudflare y de WP Rocket sin salir del servidor.
- Webs: sonovet.net (Cloudflare). En las demás no cambia nada mientras no se use.

## 2.41.0 · 30/10/2026 · PR #85 (Claude)

- `/theme`: `sg_exclude` (`{"minify": [...], "combine": [...], "defer": [...]}`, y `remove` con la misma forma) añade o quita handles de scripts de las exclusiones de SiteGround Optimizer y, al guardar, vacía su caché. La respuesta trae las listas actuales. Para scripts que dejan de funcionar al volver a minificarlos, como los de Slider Revolution (`sr7`, `tp-tools`).
- Webs: dulcelucca.com (slider de la home que se quedaba cargando). En las demás no cambia nada mientras no se use.

## 2.40.1 · 30/10/2026 · PR #84 (Claude)

- `/item`: `meta` no se leía de la petición en la 2.40.0, así que la llamada se quedaba en lectura sin cambiar nada. Corregido.
- Webs: dulcelucca.com.

## 2.40.0 · 30/10/2026 · PR #83 (Claude)

- `/theme` (módulo nuevo «Tema», tipología Gestión de la web): lee y cambia los ajustes del tema guardados con Options Framework (The7) buscándolos con `find`, y `labels` cambia textos fijos del tema o de los plugins por su original (p. ej. la etiqueta «Out Of Stock» de las fotos de producto por «Muy pronto»), con gettext: al quitar el cambio o el plugin vuelve el texto original. Previsualiza salvo `apply: true`.
- `/item`: `with_meta: true` lee los campos personalizados de la entrada y `meta` los cambia (p. ej. el sidebar de The7 de un producto). No toca los internos de WordPress.
- Webs: dulcelucca.com (etiqueta «Muy pronto» hasta abrir la campaña y diseño de la ficha de producto). En las demás no cambia nada mientras no se use.

## 2.39.0 · 30/10/2026 · PR #82 (Claude)

- `/rocket`: nuevo `elementor` para los ajustes de rendimiento de Elementor que no se pueden tocar sin wp-admin: cómo se imprime el CSS (`css_print_method`: `internal` lo mete en el HTML y ahorra peticiones), iconos como SVG en lugar de las fuentes de Font Awesome (`font_icon_svg`), carga de CSS optimizada, compatibilidad con Font Awesome 4 y `font_display`. Previsualiza salvo `apply: true`; al guardar rehace el CSS de Elementor y vacía la caché de WP Rocket. La respuesta incluye los valores actuales en `elementor`.
- Webs: sonovet.net (LCP en móvil). En las demás no cambia nada mientras no se use.

## 2.38.3 · 30/10/2026 · PR #81 (Claude)

- `/item`: `set.content_replace` (`[{"from", "to"}]`) cambia trozos exactos del contenido tal cual, shortcodes y HTML incluidos, sin reenviar ni volver a filtrar la página entera. Cada `from` tiene que salir exactamente una vez. Para páginas de WPBakery, donde `/text` no llega porque solo cambia el texto visible.
- Webs: dulcelucca.com (ventanas «+ info» de la home). En las demás no cambia nada mientras no se use.

## 2.38.2 · 30/10/2026 · PR #80 (Claude)

- `/item`: `with_content: true` en la lectura (`dry_run` o sin cambios) devuelve el contenido completo de la entrada tal cual, shortcodes incluidos. Hace falta para preparar sustituciones exactas con `/text` en páginas de WPBakery.
- Webs: dulcelucca.com (ventanas «+ info» de la home). En las demás no cambia nada mientras no se use.

## 2.38.1 · 30/10/2026 · PR #79 (Claude)

- `/product` (`image`, `gallery`), `/item` (imágenes de ACF y `featured_image`) y `/media` aceptan la imagen en base64 (`{"b64": "…", "filename": "…", "alt": "…"}`), para subir fotos ya optimizadas que no están en ninguna URL pública (p. ej. las de Drive del cliente). La misma imagen no se sube dos veces.
- Webs: dulcelucca.com (fotos del panettone de pistacho). En las demás no cambia nada mientras no se use.

## 2.38.0 · 30/10/2026 · PR #78 (Claude)

- Nuevo `POST /seo-tech` (módulo «SEO técnico», tipología Gestión de la web): `inspect` lee el HTML de URLs de la propia web y resume canonical, hreflang, meta robots, JSON-LD, preloads e imágenes iniciales (`loading`, `fetchpriority`), y con `robots_txt` el robots.txt; `business` guarda el negocio local (p. ej. `VeterinaryCare` con dirección, teléfono y horarios), que con Yoast se fusiona en su Organization; `robots` añade líneas al robots.txt virtual (p. ej. bots de IA); `hreflang` activa los idiomas alternativos de WPML en el `<head>`. Previsualiza salvo `apply: true`.
- Webs: sonovet.net (parte técnica del Plan SEO). En las demás no cambia nada mientras no se use.

## 2.37.1 · 30/10/2026 · PR #77 (Claude)

- `/product`: `sale_from` y `sale_to` programan o quitan las fechas de la rebaja, y `list` devuelve esas fechas, si está rebajado ahora (`on_sale`) y el precio que se cobra (`price`). Hacía falta para saber si las rebajas de 2025 siguen activas.
- Webs: dulcelucca.com.

## 2.37.0 · 30/10/2026 · PR #76 (Claude)

- `/seo`: nuevo `indexar` para el ajuste global de Yoast que decide si las entradas, páginas, categorías u otros tipos salen en Google (`noindex-*` de `wpseo_titles`). Previsualiza por defecto; guarda con `apply: true` y vacía la caché de WP Rocket.
- Webs: taxi-calella.com (todas las entradas del blog estaban en noindex). En las demás no cambia nada mientras no se use.

## 2.36.0 · 30/10/2026 · PR #75 (Claude)

- `/product` (tipología WooCommerce): cambia también precio normal y rebajado, SKU, peso, existencias, estado (también desde la papelera), imagen principal y galería (ID, URL o `{"url", "alt"}`). Nuevo `create` para crear un producto en borrador, vacío o copiado de otro (`from`, ID o SKU), y `list: true` para ver todos los productos con su estado, papelera incluida.
- Webs: dulcelucca.com (catálogo de panettones 2026). En las demás no cambia nada mientras no se use.

## 2.35.4 · 30/10/2026 · PR #74 (Claude)

- FAQ: el margen entre el título «Preguntas frecuentes» y el primer desplegable baja a la mitad (0,75em); el de la 2.34.1 quedaba demasiado grande.
- Webs: todas las que usan las FAQ del plugin (taxi-santasusanna.com, taxi-calella.com).

## 2.35.3 · 30/10/2026 · PR #73 (Claude)

- `/post-media`: en las entradas sin imagen del contenido registrada por el plugin (traducciones hechas por la traducción automática de WPML), usa la primera imagen del contenido.
- Webs: taxi-calella.com.

## 2.35.2 · 30/10/2026 · PR #72 (Claude)

- `/post-media`: el cambio de imagen o de texto alternativo del contenido se guarda sin `wp_update_post`, así WPML no relanza la traducción automática de la entrada (en taxi-calella.com la creaba de nuevo en inglés). Vacía la caché de WP Rocket de esa entrada.
- Webs: taxi-calella.com.

## 2.35.1 · 30/10/2026 · PR #71 (Claude)

- `/post-media`: `content_alt` cambia el texto alternativo de la imagen del contenido (con `update_attachment_alt: true` también en la biblioteca) y `featured_alt` el de la imagen destacada, sin volver a publicar la entrada.
- Webs: taxi-calella.com (textos alternativos del post de Barcelona en los 5 idiomas).

## 2.35.0 · 30/10/2026 · PR #70 (Claude)

- `/post-media`: nuevo `content_attachment_id` para cambiar la imagen dentro del contenido de una entrada por otra de la biblioteca, sin volver a publicarla y conservando su texto alternativo. `attachment_id` pasa a ser opcional si se manda este.
- Webs: taxi-calella.com (imagen del coche del post de La Roca Village y sus traducciones).

## 2.34.1 · 30/10/2026 · PR #69 (Claude)

- Preguntas frecuentes (tipología Blog): más margen entre el título «Preguntas frecuentes» y el primer desplegable (1,5em), en el estilo por defecto y también cuando la web tiene su propio CSS (`faq_css`). Antes el título quedaba pegado al acordeón.
- Webs: taxi-santasusanna.com y taxi-calella.com (posts del blog con FAQ). En las demás solo cambia el espacio de las FAQ si las usan.

## 2.34.0 · 29/10/2026 · PR #68 (Claude)

- `/menu`: `items` acepta también enlaces personalizados `{url, title, position?, parent?}`, p. ej. el ancla de una sección de una página. Se reconocen por su URL: si ya existe uno con esa URL, se actualiza en vez de duplicarse. Antes solo se podían añadir páginas, y una misma página no podía estar dos veces en el menú.
- Webs: sonovet.net (elemento «Per a clíniques veterinàries / Para clínicas veterinarias» al apartado de clínicas de Contacte). En las demás no cambia nada mientras no se use.

## 2.33.3 · 29/10/2026 · PR #67 (Claude)

- `/import-wp`: reconoce las imágenes del origen con y sin `www` (en viajestauro.com las galerías no se trasladaban porque las imágenes iban con www). Quita el CSS de galería que imprime el origen y los `class=""` vacíos, y crea los posts con los comentarios cerrados.
- Webs: test-viajestauro.com.egserver.cloud.

## 2.33.2 · 29/10/2026 · PR #66 (Claude)

- `/import-wp`: nuevos `include` y `exclude` (IDs de los posts en el origen) para elegir o descartar posts, p. ej. versiones duplicadas de un post con el mismo slug.
- Webs: test-viajestauro.com.egserver.cloud.

## 2.33.1 · 29/10/2026 · PR #65 (Claude)

- `/import-wp`: nuevo `lang` para orígenes con WPML (solo trae los posts de ese idioma; sin él, la API devuelve todos los idiomas y las traducciones con el mismo slug se pisaban). `dry_run` devuelve el idioma de cada post.
- Webs: test-viajestauro.com.egserver.cloud.

## 2.33.0 · 29/10/2026 · PR #64 (Claude)

- Nuevo endpoint **`/import-wp`** (módulo «Importar blog», tipología Gestión de la web): traslada los posts publicados de otra web WordPress (`source`) leyendo su API pública. Mantiene slug, fecha, título, extracto, categorías, etiquetas y la meta descripción de Yoast; sube a la biblioteca la imagen destacada y las imágenes del texto (el archivo original, sin el sufijo de tamaño) y cambia el texto para que apunte a ellas; las galerías pasan a `[gallery]` con las imágenes nuevas. Quita los `data-start`/`data-end` de los textos pegados de ChatGPT. Por tandas (`page`, `per_page`, 3 por defecto; devuelve `next_page`), `slugs` para posts concretos, `status` y `dry_run` para listar. Repetirlo actualiza los posts sin duplicar imágenes. Cada post devuelve `left_urls` con lo que aún apunte a imágenes del origen.
- Webs: test-viajestauro.com.egserver.cloud (blog de viajestauro.com). En las demás no cambia nada mientras no se use.

## 2.32.2 · 29/10/2026 · PR #63 (Claude)

- `/publish`: el ID de Notion se busca con y sin guiones. Una traducción enviada por Make (ID con guiones) no encontraba el original publicado con una llamada directa (ID sin guiones) y daba «El post original en castellano todavía no está en WordPress» (409). Lo mismo al volver a publicar un post: ahora se actualiza en vez de duplicarse.
- Webs: taxi-calella.com (traducciones de La Roca Village). En las demás solo cambia la búsqueda.

## 2.32.1 · 29/10/2026 · PR #62 (Claude)

- `/item`: nuevo `set.author` (ID, usuario o email de un usuario que pueda escribir entradas) para cambiar quién firma una entrada ya publicada sin reenviarla; el estado (`dry_run`) devuelve `author`.
- Webs: taxi-calella.com (los posts ya publicados pasan a «Taxi Calella»). En las demás no cambia nada mientras no se use.

## 2.32.0 · 29/10/2026 · PR #61 (Claude)

- `/publish`: nuevo `author` (ID, nombre de usuario o email de un usuario que pueda escribir entradas) para que los posts del blog los firme ese usuario, con su avatar. Queda guardado en la web (opción `eg_pub_blog_author`) y se aplica también a los posts que llegan sin el parámetro (escenario de Notion) y a los que se vuelven a publicar. El plugin sigue actuando con el usuario configurado en Ajustes, así que los demás endpoints no cambian de permisos. La respuesta devuelve `author`.
- Webs: taxi-calella.com (posts firmados por «Taxi Calella»). En las demás no cambia nada mientras no se use.

## 2.31.0 · 29/10/2026 · PR #60 (Claude)

- `/template`: nuevo `patch_widgets` (`{"<tipo de widget>": {ajustes}}`) con `ids` (lista de páginas o plantillas) o `id`: cambia esos ajustes en todos los widgets de ese tipo de cada página, sin saber sus ids de elemento. Guarda la copia en `_eg_pub_elementor_backup`, borra el CSS de Elementor y vacía la caché de WP Rocket de cada página. Devuelve un resultado por página.
- Webs: taxi-calella.com (los carruseles de imágenes de los traslados salían rotos en público: el lazy load del carrusel de Elementor choca con las etiquetas `<picture>` de Imagify; se apaga con `{"image-carousel": {"lazyload": ""}}`). En las demás no cambia nada mientras no se use.

## 2.30.0 · 27/10/2026 · PR #58 (Claude)

- `/item`: nuevo `set.parent` para cambiar la página superior de una página (o de otro tipo jerárquico). `0` la deja sin superior. Rechaza tipos no jerárquicos, la propia entrada, otro tipo o una entrada que cuelgue de ella. El slug se recalcula con la nueva superior.
- Webs: test-neptunoapartments.com.egserver.cloud (Shama Spa y Gastronomía pasan a colgar de Instalaciones, como en las URLs de GNA). En las demás no cambia nada mientras no se use.

## 2.29.0 · 27/10/2026 · PR #57 (Claude)

- `/cpt`: nuevo **`listings`** para crear o actualizar (por `key`) plantillas de listado de JetEngine hechas con Elementor para un CPT (`title`, `post_type`, `elements` con el JSON de Elementor y `settings` opcional). Devuelve el ID que va en el widget Listing Grid (`lisitng_id`). La lista de `dry_run` añade los listados existentes y `listing_legacy_disabled` (si es true, el Listing Grid ignora sus filtros propios y hay que filtrar con el Query Builder).
- Webs: test-viajestauro.com.egserver.cloud (listado y página de eventos). En las demás no cambia nada mientras no se use.

## 2.28.1 · 27/10/2026 · PR #56 (Claude)

- `/term`: con WPML, cambiar el nombre o la descripción de un término traducido (p. ej. una categoría en catalán) fallaba con «El slug … ya lo está utilizando otro término», porque WPML pasa la comprobación de slug al idioma principal. Ahora se cambia al idioma del término mientras se guarda. El texto de debajo y el SEO ya funcionaban.
- Webs: nilacakes.com (versión catalana). En las demás no cambia nada.

## 2.28.0 · 27/10/2026 · PR #55 (Claude)

- `/cpt`: nuevo **`entries`** para crear o actualizar (por tipo y slug) entradas de un CPT de JetEngine con título, contenido, extracto, estado, orden, imagen destacada, términos y campos de JetEngine (`meta`). Las fechas en AAAA-MM-DD se guardan como timestamp si el campo lo es, las galerías como lista de IDs y los switcher como true/false. Los campos que no existen en el CPT se devuelven en `unknown_meta` sin guardarse.
- Webs: test-viajestauro.com.egserver.cloud (dar de alta los proyectos como eventos). En las demás no cambia nada mientras no se use.

## 2.27.2 · 27/10/2026 · PR #54 (Claude)

- `/cpt`: busca la herramienta add-cpt de JetEngine a partir de la carpeta real del plugin JetEngine y, si no la encuentra, dice en el error qué ruta ha probado. La 2.27.1 seguía sin cargarla en test-viajestauro.
- Webs: test-viajestauro.com.egserver.cloud.

## 2.27.1 · 27/10/2026 · PR #53 (Claude)

- Corrige la 2.27.0: `/cpt` respondía que JetEngine no traía la herramienta add-cpt porque JetEngine solo carga sus herramientas MCP cuando arranca su servidor MCP. Ahora carga el fichero de la herramienta si hace falta.
- Webs: test-viajestauro.com.egserver.cloud.

## 2.27.0 · 27/10/2026 · PR #52 (Claude)

- Nuevo endpoint **`/cpt`** (módulo «JetEngine», tipología Gestión de la web): crea tipos de contenido (CPT) y taxonomías de JetEngine con sus campos, sin entrar en el panel. `post_type` usa el mismo formato que la herramienta MCP «add-cpt» de JetEngine (`general_settings`, `labels`, `advanced_settings`, `meta_fields` con `name`, `title`, `type`, `options`…); `taxonomies` crea taxonomías (`name`, `slug`, `object_type`, `hierarchical`) y sus `terms`. Lo que ya existe con el mismo slug no se toca y se devuelve como `existing`. `dry_run` (o una llamada vacía) lista los CPT y taxonomías de JetEngine con sus campos. Tras crear, regenera las URL en la siguiente carga. Necesita una versión de JetEngine que traiga sus herramientas MCP (si no, responde con un error claro).
- Webs: test-viajestauro.com.egserver.cloud (CPT «Proyectos» con sus campos y la taxonomía de categorías). En las demás no cambia nada mientras no se use.

## 2.26.1 · 27/10/2026 · PR #51 (Claude)

- Corrige la 2.26.0: `/template` con `id` y `patch`, `replace` o `remove` daba un error crítico (500) porque la función no recibía `remove`. Con la 2.26.0 cualquier `patch` de `/template` fallaba sin cambiar nada.
- Webs: las que tengan la 2.26.0 (test-neptunoapartments.com).

## 2.26.0 · 27/10/2026 · PR #50 (Claude)

- `/template` con `id`: nuevo **`remove`** (`["<id de elemento>", …]`) quita elementos con sus hijos, también secciones de primer nivel, sin reenviar la página. Se combina con `patch` y `replace`. Desde esta versión, `patch`, `replace` y `remove` guardan antes el JSON anterior en `_eg_pub_elementor_backup` (como `copy_from`) y vacían la caché de WP Rocket de esa página.
- Webs: test-neptunoapartments.com (quitar de la home las secciones del hotel: TripAdvisor, eventos, preguntas frecuentes). En las demás no cambia nada mientras no se use.

## 2.25.0 · 27/10/2026 · PR #49 (Claude)

- Nuevo endpoint **`/item`** (módulo «Fichas», tipología Gestión de la web): edita una entrada existente de cualquier tipo y sus campos de ACF. `dry_run` lista los campos con su tipo y valor; `set` cambia título, slug, extracto, contenido, estado u orden; `acf` cambia campos (imágenes y galerías por ID, URL o `{"url","alt"}`, sin duplicar subidas); `featured_image` pone la destacada. Guarda sin `wp_update_post` para que WPML no traduzca solo.
- Webs: test-neptunoapartments.com (convertir las fichas de habitaciones del hotel en los 8 apartamentos). En las demás no cambia nada mientras no se use.

## 2.24.1 · 27/10/2026 · PR #60 (Claude)

- `/product`: al quitar o añadir términos (`remove_terms`, `add_terms`) invalida la caché de términos del producto en WooCommerce. Con Redis u otra caché de objetos, la ficha seguía mostrando los atributos de antes (p. ej. un alérgeno quitado) hasta vaciar la caché a mano.
- Webs: las que usan `/product` con caché de objetos (nilacakes.com). Corrección, no cambia nada más.

## 2.24.0 · 27/10/2026 · PR #47 (Claude)

- `/product`: nuevo campo **`slug`** en `set` o `langs`. Cambia la URL del producto (con `wp_unique_post_slug`, así nunca choca con otra) y guarda la anterior en `_wp_old_slug`, como hace el editor de WordPress: la URL vieja redirige con un 301 a la nueva. `dry_run` muestra el cambio en `post_name`.
- Webs: nilacakes.com (slugs descriptivos para los productos con nombres genéricos, p. ej. `/producto/pistacho/` → `/producto/cookie-pistacho/`). En las demás no cambia nada mientras no se use.

## 2.23.0 · 27/10/2026 · PR #60 (Claude)

- `/menu`: **`labels`** (`{"id de elemento": "texto"}`) cambia solo el texto de elementos que ya están en el menú, sin tocar su posición ni su padre. Hasta ahora, cambiar el texto pasando la página en `items` la movía a la posición de la lista y la sacaba de su submenú. **`keep_place: true`** deja en su sitio las páginas que ya están y añade las nuevas al final. Cada elemento de `items` admite `position` y `parent`. `dry_run` devuelve también `parent` y `order`. Sin estos parámetros funciona igual que antes.
- Webs: sonovet.net (textos cortos de los servicios en el menú y nuevo acceso «Per a clíniques veterinàries»). En las demás no cambia nada mientras no se use.

## 2.22.0 · 27/10/2026 · PR #44 (Claude)

- `/menu`: `create: true` crea el menú si no existe (con `menu` como nombre), para montar webs nuevas desde Make, y `location` lo asigna a una ubicación del tema (p. ej. `menu-1` en Hello Elementor). Sin estos parámetros funciona igual que antes.
- Webs: test-viajestauro.com.egserver.cloud (menú principal y del pie). En las demás no cambia nada.

## 2.21.0 · 27/10/2026 · PR #43 (Claude)

- **Nuevo `POST /kit`** (tipología Elementor, módulo `kit`, `includes/kit.php`): estilos globales del kit activo de Elementor sin entrar en wp-admin. `colors` y `typography` cambian los colores y tipografías del sistema (`primary`, `secondary`, `text`, `accent`); `custom_colors` y `custom_typography` añaden o cambian los globales propios por `_id`; `settings` fusiona cualquier otro ajuste del kit (ancho del contenedor, botones, enlaces…). `fonts` (`[{"family", "css_url"}]`) descarga los woff2 de una hoja `@font-face` (p. ej. Fontshare) a `uploads/eg-fonts/`, la sirve en local y añade la familia al selector de fuentes de Elementor (grupo «Fuentes propias»). Por defecto solo previsualiza; `apply: true` guarda y vacía la caché de CSS de Elementor. Pide `manage_options`.
- **Nuevo `POST /media`** (mismo módulo): `items` (`[{"url", "alt", "title", "key"}]`) descarga imágenes a la biblioteca y devuelve `id` y `src`, para usarlas en el JSON de `/template` y `/landing`. Con `key`, repetir la llamada devuelve la imagen ya subida en lugar de duplicarla. Pide `upload_files`.
- Webs: test-viajestauro.com.egserver.cloud (montaje de la web nueva). En las demás no cambia nada mientras no se use.

## 2.20.0 · 27/10/2026 · PR #60 (Claude)

- `/template` con `id` admite **`copy_from`**: copia a la página `id` el JSON de Elementor, sus ajustes, la plantilla de página y el SEO (título, descripción y frase clave de Yoast o Rank Math) de otra página, sin tocar su URL, su slug ni su idioma en WPML. Con `copy_title: true` copia también el título. Antes guarda el JSON anterior en `_eg_pub_elementor_backup` y después vacía la caché de Elementor y la de esa página en WP Rocket.
- Webs: sonovet.net (sustituir las páginas publicadas por los borradores revisados del Plan SEO). En las demás no cambia nada mientras no se use.

## 2.19.0 · 27/10/2026 · PR #41 (Claude)

- `/template` con `id` admite **`replace`**: `{"<id de elemento>": {elemento completo}}` sustituye ese elemento entero, con sus hijos, en el JSON de Elementor de una plantilla o página. Sirve para reestructurar una sección (añadir una imagen, pasar a dos columnas) sin reenviar la página completa por `/landing`. Se aplica antes que `patch` y se pueden mandar los dos; la respuesta trae `replaced`.
- Webs: sonovet.net (ajustes estéticos del borrador de la home). En las demás no cambia nada mientras no se use.

## 2.18.0 · 27/10/2026 · PR #40 (Claude)

- **Nuevo `POST /rocket`** (Gestión de la web, módulo `rendimiento`, `includes/rendimiento.php`): ajustes de WP Rocket sin entrar en wp-admin. `add`/`remove` añaden o quitan valores de las listas (`exclude_lazyload`, `cache_reject_uri`, `cache_reject_cookies`, `exclude_css`, `exclude_js`, `exclude_defer_js`, `delay_js_exclusions`) sin tocar el resto, y `set` cambia interruptores (`lazyload`, `async_css`, `remove_unused_css`, `delay_js`...). Por defecto solo previsualiza; `apply: true` guarda y vacía la caché. Sin parámetros devuelve los ajustes y si la licencia parece oficial (las GPL no tienen CSS no usado ni CSS crítico). Pide `manage_options` al autor configurado.
- `/term`: el texto de debajo del listado (`bottom_description`) se puede editar también en wp-admin, en la pantalla de la categoría («Texto debajo del listado»). Sus preguntas frecuentes (h3 + respuesta bajo un h2 de preguntas frecuentes/FAQ) salen como schema `FAQPage` en el archivo de la categoría.
- Webs: nilacakes.com (excluir del lazy load las imágenes de la primera pantalla, sacar `resumen-de-compra` de la caché y FAQ de la categoría Cookies). En las demás no cambia nada mientras no se use.

## 2.17.0 · 27/10/2026 · PR #39 (Claude)

- **Nuevo `POST /update`** (`includes/actualizar.php`): instala al momento la última release de GitHub, sin esperar a la actualización automática de WordPress (que mira GitHub cada 6 horas y se aplica en el cron). Está activo en todas las webs, sea cual sea su tipología, con la clave X-EG-Key de siempre, así que se llama desde el escenario de Make de cada web con `path: update`. `dry_run: true` solo devuelve la versión instalada y la última. Respeta «Mantener esta web en la versión». Deja el plugin activo (fuera del cron, WordPress lo desactiva al actualizarlo) y devuelve la versión que queda instalada.
- Webs: todas. Esta versión llega a cada web por la actualización automática; desde entonces las siguientes se pueden instalar al momento con `/update`.

## 2.16.0 · 27/10/2026 · PR #38 (Claude)

- `/term` (Gestión de la web): nuevo campo `bottom_description`, el texto largo de una categoría que va **debajo** del listado de productos para no empujar los productos hacia abajo (la `description` de WooCommerce sale encima). Se guarda en el metadato `eg_pub_bottom_description` y se pinta tras el listado (`woocommerce_after_shop_loop`, que lanzan WooCommerce y el widget «Productos de archivo» de Elementor Pro). Si una plantilla no lo muestra, el shortcode `[eg_texto_categoria]` lo coloca donde se ponga; nunca sale dos veces.
- Webs: nilacakes.com (categoría Cookies). En las demás no cambia nada mientras no se use el campo.

## 2.15.0 · 26/10/2026 · PR #37 (Claude)

- **Nuevo `POST /term`** (Gestión de la web, `includes/terminos.php`): cambia el nombre, la descripción y el SEO (título, descripción y frase clave, en Rank Math o Yoast) de una categoría de productos o de otro término público, elegido por `slug` o `id`. Por defecto solo previsualiza; guarda con `apply: true`. No toca el slug. La descripción admite HTML de entradas (h2, h3, listas, enlaces).
- Webs: nilacakes.com (texto y SEO de la categoría Cookies). El resto no cambia: es un endpoint nuevo.

## 2.14.0 · 24/10/2026 · PR #36 (Claude)

- FAQ (Blog): la primera vez que una web recibe `faqs` en `/publish`, queda activado por defecto (opción `eg_pub_faq_auto`). Desde entonces, los posts que llegan sin el parámetro, como los del escenario de Make de Notion (9927615), también convierten su sección de preguntas frecuentes. `faqs_default` (`true`/`false`) lo enciende o apaga a mano.
- Webs: taxi-calella.com y taxi-santasusanna.com. Las webs que nunca han usado `faqs` no cambian.

## 2.13.3 · 24/10/2026 · PR #35 (Claude)

- FAQ (Blog): el estilo por defecto ya no usa el color `accent` de Elementor, que en taxi-calella.com es blanco casi transparente y dejaba el «+» invisible. El icono toma el color de la pregunta y el borde abierto es neutro. Para los colores de la marca, `faq_css`.
- Webs: taxi-calella.com y taxi-santasusanna.com.

## 2.13.2 · 24/10/2026 · PR #34 (Claude)

- `faqs: "auto"` (Blog): el texto que va después de la última pregunta, como la llamada final a reservar, ya no se mete en la última respuesta. En HTML suelto, la respuesta acaba en la primera línea en blanco; con bloques de Gutenberg, en su primer bloque.
- Webs: taxi-calella.com y taxi-santasusanna.com.

## 2.13.1 · 24/10/2026 · PR #33 (Claude)

- `/publish` (Blog): al actualizar un post sin `content_image_url` ni `content_image_base64`, el marcador `<!-- eg:imagen-contenido -->` vuelve a poner la imagen de contenido que el post ya tenía (antes se quedaba sin imagen). Las traducciones siguen usando la del original si no tienen una propia.
- Webs: todas las de tipología Blog; afecta solo a actualizaciones de posts.

## 2.13.0 · 24/10/2026 · PR #32 (Claude)

- `/publish` (Blog) admite `faqs`: con `"auto"` convierte la sección «Preguntas frecuentes» (H2 y preguntas en H3, en es, ca, en, fr o de) en desplegables nativos de WordPress (bloque Detalles) con estilo propio, y añade los datos estructurados `FAQPage` al grafo de Yoast (sin Yoast, JSON-LD propio). También una lista `[{q, a}]`, `faq_title` y `false`. `faq_css` guarda un CSS propio para la web. Nuevo `includes/faq.php`; la respuesta trae `faqs` (número de preguntas).
- Webs: taxi-calella.com y taxi-santasusanna.com (FAQ de los posts). El resto no cambia: sin `faqs`, `/publish` funciona igual que antes.

## 2.12.0 · 24/10/2026 · PR #31 (Claude)

- `/template` (Elementor) admite `id` + `patch` para editar una plantilla o página que ya existe sin rehacerla: `patch` = `{"<id de elemento>": {ajustes}}` y esos ajustes sustituyen a los del elemento en su JSON de Elementor (p. ej. la lista de enlaces de una columna del pie). Solo toca `_elementor_data`; devuelve `patched` y `missing`.
- Webs: taxi-calella.com (enlace «Blog» en el pie, plantilla Main Footer). El resto no cambia: sin `id` y `patch`, `/template` funciona igual que antes.

## 2.11.0 · 23/10/2026 · PR #28 (Claude)

- `/template` (Elementor) admite `conditions`: condiciones de visualización del Theme Builder de Elementor Pro (p. ej. `["include/singular/post"]`, `["include/archive/category", "include/archive/post_tag"]`; `[]` las quita). Guarda `_elementor_conditions` y rehace la caché de condiciones de Elementor Pro (si su API no está, la escribe a mano). Se ponen solo en la plantilla original; las traducciones se enlazan con `translation_of`.
- `/template` admite también `status` (`publish` por defecto, `draft`, `private`) y `settings` (ajustes de la plantilla, `_elementor_page_settings`, p. ej. la entrada de vista previa). Con `type: "single-post"` o `"archive"` crea plantillas de entrada o de archivo del blog.
- Webs: taxi-calella.com (plantillas del blog). El resto no cambia: sin esos parámetros `/template` funciona igual que antes.

## 2.10.0 · 23/10/2026 · PR #27 (Claude)

- `/landing` (Elementor) admite `elements`: JSON de Elementor propio para la página nueva, en lugar del de la maestra. De la maestra solo se copian la plantilla de página y sus ajustes, así una página existente sirve de base para rehacerla en borrador sin tocar la publicada. Los marcadores, `images` y `widgets` se aplican también sobre ese JSON.
- `dry_run: true` con `data: true` devuelve además el JSON de Elementor completo de la maestra (solo lectura), para usarlo de base.
- El resto no cambia: sin `elements` ni `data`, `/landing` funciona igual que antes. Esta entrada se añadió después de fusionar el PR.

## 2.9.6 · 22/10/2026 · PR #23, #24 y #25 (ChatGPT y Claude)

- **Nuevo `POST /post-media`** (Blog, `includes/post-media.php`): asigna como imagen destacada una imagen que ya está en la biblioteca (`post_id`, `attachment_id`, `dry_run`). Solo llama a `set_post_thumbnail`: no re-guarda el contenido ni toca los trabajos del editor de traducción de WPML. Con `dry_run: true` devuelve la imagen actual en `previous_attachment_id` sin cambiar nada (PR #25, ChatGPT).
- **IndexNow opcional** (`includes/indexnow.php`, PR #23, ChatGPT): avisa a IndexNow de las entradas publicadas por EG Publicación (también las traducciones), sin duplicar avisos. Viene **apagado** (opción `eg_pub_indexnow_enabled`); se enciende en Ajustes → EG IndexNow. Antes de activarlo en una web, comprobar que ningún otro plugin (SEO, caché o CDN) ya envía IndexNow.
- `CHANGELOG.md` y la sección «Cómo trabajamos en este repositorio» del README (PR #24, Claude).
- Webs: desire-vips.com (imagen 57310 de los posts 57301/57303). El escenario de Make de Desire Vips (10022329) aún no ofrece la ruta `post-media` y solo devuelve el código HTTP. Esta entrada se añadió después de la release.

## 2.9.5 · 22/10/2026 · PR #21 y #22 (ChatGPT)

- **Nuevo `POST /seo`** (Gestión de la web): revisa y edita título SEO, descripción, frase clave y canonical de entradas, páginas y tipos de contenido públicos (también Elementor y WooCommerce), por `ids` o `paths`, con sobrescrituras por idioma WPML en `langs`. Por defecto solo previsualiza; guarda con `apply: true`.
- Guarda en los metadatos de Yoast SEO o de Rank Math, según el que esté activo. `/publish` y `/landing` usan ese mismo guardado; `/text` busca y sustituye también en metadatos de Yoast; `/product` admite claves de Yoast.
- Webs: pensado para desire-vips.com (Yoast). El resto con Rank Math no cambia de comportamiento.
- Pendiente según el PR: validar en staging con Yoast, WPML y CPT antes de actualizar Desire Vips.

## 2.9.4 · 22/10/2026 · PR #19 y #20 (ChatGPT)

- `/publish` (Blog) admite `status`: `draft`, `pending`, `private` o `publish`. Sin `status` publica como antes (inmediata o programada con `date`); una fecha futura con `draft` sigue en borrador.
- Si Yoast SEO está activo, `seo_title`, `seo_description` y `focus_keyword` se guardan también en `_yoast_wpseo_*`. Rank Math se sigue escribiendo.
- Webs: desire-vips.com (estaba fijada en la 2.9.3; hay que quitar «Mantener esta web en la versión» para instalarla). El escenario de Make de Desire Vips sigue inactivo hasta tener esta versión.

## 2.9.3 · 22/10/2026 · PR #18 (Claude)

- `/lang-links` guarda también el enlace de cada idioma en las traducciones de cadenas de WPML cuyo original es la URL de `from` (p. ej. un campo de opciones traducido como «admin text»). La respuesta las lista en `strings`.
- Webs: campingelfar.com (botón Reservar de la cabecera, campo `[general-options]url-motres`).

## 2.9.2 · 21/10/2026 · PR #17 (Claude)

- `/lang-links` cambia también los elementos de menú con enlace personalizado (`_menu_item_url`) y devuelve `elsewhere`: dónde más aparece el dominio sin cambiarlo.
- Webs: campingelfar.com (enlace de Witbooking).

## 2.9.1 · 21/10/2026 · PR #16 (Claude)

- `/lang-links` escribe una sola vez el enlace de cada idioma en el JSON de Elementor y el contenido de cada traducción, en lugar de cambiarlo al servir la página. Si se desactiva el plugin, los enlaces siguen bien. Añade `translate_templates` y `dry_run`.
- Se elimina el buffer de salida y la opción `eg_pub_lang_links` de la 2.9.0 (no se llegó a usar en ninguna web).

## 2.9.0 · 21/10/2026 · PR #15 (Claude)

- Nuevo módulo `enlaces` (Gestión de la web, `includes/enlaces.php`) con `POST /lang-links`: enlace por idioma (p. ej. motor de reservas). Sustituido por el enfoque de la 2.9.1.
- Webs: campingelfar.com.

## 2.8.0 · 21/10/2026 · PR #14 (Claude)

- Los ajustes pasan de una casilla por endpoint a cuatro tipologías: **Blog** (`/publish`), **Elementor** (`/landing`, `/template`, `/append`), **WooCommerce** (`/product`) y **Gestión de la web** (`/text`, `/menu`, `/redirect`, `/status`). Opción nueva `eg_pub_types`, deducida de la antigua al actualizar (las webs no cambian de comportamiento).
- Productos pasa de `includes/clientes/miriamtirado.php` a `includes/woocommerce.php`. Desde aquí, lo nuevo va como módulo de su tipología, no como módulo de cliente.
- Incluye el PR #13 (`.claude/settings.json`, sin efecto en el plugin).

## 2.7.2 · 21/10/2026 · PR #12 (Claude)

- Las actualizaciones se instalan en la carpeta actual del plugin (`EG_PUB_BASENAME`) en vez de crear siempre `eg-publicacion/`, para no dejar dos copias.
- Webs: miriamtirado.com (tenía el plugin en `mcp_wpplugin-main`; hubo que dejarla bien a mano una vez).

## 2.7.1 · 21/10/2026 · PR #11 (Claude)

- Enlace «Ajustes» en la fila del plugin, en el listado de plugins.

## 2.7.0 · 21/10/2026 · PR #10 (Claude)

- Módulo de cliente «Productos» con `POST /product`: edita productos de WooCommerce en todos sus idiomas (textos, quitar bloques, sustituir texto, campos de JetEngine, SEO de Rank Math, categorías), con `dry_run`. Guarda sin `wp_update_post` para no relanzar la traducción de WPML.
- Webs: miriamtirado.com (sacar Rita Bumbum 4 de la preventa).

## 2.6.2 · 21/10/2026 · PR #9 (Claude)

- `/redirect` conserva el prefijo de idioma (`/ca/`) en los destinos relativos (usa `get_option( 'home' )` en lugar de `home_url()`).
- Webs: adorna.es (15 redirecciones en catalán).

## 2.6.1 · 21/10/2026 · PR #8 (Claude)

- Módulo opcional «Contenido» con `POST /status`: cambia el estado de entradas por ruta, ID o categoría, con traducciones de WPML y `dry_run`, sin `wp_update_post`.
- Webs: adorna.es.

## 2.6.0 · 20/10/2026 · PR #7 (Claude)

- Interruptor por módulo (opción `eg_pub_modules`); las webs con el interruptor antiguo encendido conservan todos los módulos generales.
- Casilla «Mantener esta web en la versión» o `EG_PUB_HOLD_VERSION` en `wp-config.php`.
- Con WordPress 6.9: 9 abilities `eg-publicacion/*` para el MCP Adapter oficial.

## 2.5.5 · 20/10/2026 · PR #6 (Claude)

- `POST /template` y `POST /append`: plantillas guardadas de Elementor y sección al pie de páginas. Solo tocan `_elementor_data`.
- Webs: adorna.es.

## 2.5.4 · 20/10/2026 · PR #5 (Claude)

- `POST /text`: busca y sustituye textos visibles en toda la web (títulos, contenido, Elementor, menús, Rank Math, algunas opciones) y vacía cachés.
- Webs: adorna.es («reformas» → «carpintería»).

## 2.5.3 · 20/10/2026 · PR #4 (Claude)

- `/menu` coloca las páginas en el orden enviado.
- Webs: adorna.es.

## 2.5.2 · 20/10/2026 · PR #3 (Claude)

- `POST /menu`: añade páginas a un menú (por idioma con WPML), sin duplicar, con `remove_titles` y `dry_run`.
- Webs: adorna.es.

## 2.5.1 · 20/10/2026 · PR #2 (Claude)

- `/landing` con `"layout": "widgets"`: reparte el cuerpo en widgets de título, texto e imagen de Elementor.
- Webs: adorna.es.

## 2.5.0 · 20/10/2026 · PR #1 (Claude)

- Módulo opcional «Landings de Elementor» (desactivado por defecto): `POST /landing` (clona una página maestra con marcadores `{{clave}}`, imágenes, Rank Math y WPML) y `POST /redirect` (Rank Math).
- El aviso de «otra copia cargada» indica la ruta real.
- Webs: adorna.es (landings locales).

## 2.4.0 · 14/10/2026 (Claude)

- `/publish` crea la categoría si no existe, con `category_name`; con WPML la asigna al idioma y la enlaza con la del original.

## 2.3.0 · 14/10/2026 (Claude)

- Primera versión en este repositorio: plugin normal (antes mu-plugin `eg-studio-rest-publisher.php`, v2.2.0) con `POST /publish` para el escenario de Make «Blogs clientes: Notion → WordPress», y actualizaciones automáticas desde las releases de GitHub.
- Release automática: al subir a `main` una versión nueva, la Action crea la release `vX.Y.Z` con `eg-publicacion.zip`.
- Webs: blogs de hotelmiamicalella.com, campingelfar.com, taxi-santasusanna.com y taxi-calella.com.
