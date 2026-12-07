# MAVAL — contexto del proyecto

Documento para retomar el trabajo en un chat nuevo. Última actualización: 2026-12-06 (producción en **v1.26.3, BD v20**, igual al último commit).

## Qué es
Aplicación web **PHP 8.1+ / MySQL (PDO)**, sin Composer ni Node. Mesa de ayuda (tickets) con avisos por correo, inventario de cómputo y otros equipos (incluye aires acondicionados), planeador de mantenimiento con informes para el cliente, órdenes e informes de servicio, bóvedas de claves, roles y permisos, cotizaciones con PDF y envío por correo, gastos, presupuesto, cartera (facturas y abonos) y entradas de dinero. Producción: https://maval.solucioneseys.co (Namecheap, hosting compartido con cPanel).

## Ubicación local
- Proyecto: `C:\xampp\htdocs\maval.solucioneseys.co` (repositorio git: https://github.com/jalvarez-alt/maval.solucioneseys.co, rama `main`).
- URL local con Apache de XAMPP: `http://localhost/maval.solucioneseys.co/`
- BD local: MySQL de XAMPP, base `maval`, usuario `root`, sin contraseña, host `127.0.0.1`.
- `app/config.php` apunta a la BD **local**. La config de producción está en `app/config.remote.php.bak` (si existe en esta copia; contiene credenciales).
- **No subir `app/config.php` local al servidor.** Para producción usar el `.bak`.
- `D:\ProyectoX\maval\` contiene la primera descarga (copia vieja; la vigente es la de htdocs).

## Servidor (SFTP)
- Config en `.vscode/sftp.json` (extensión SFTP de VS Code). **Riesgo vigente:** tiene `uploadOnSave: true`, así que guardar un archivo en VS Code puede subirlo a producción sin respaldo ni commit; conviene ponerlo en `false`.
- Despliegue por línea de comandos: `WinSCP.com /ini=nul /script=...` con `open sftp://USER:PASS@host:21098/ -hostkey=*` y `put` por archivo (rutas locales con `\`). Los scripts con la contraseña se borran al terminar.
- Procedimiento de cada despliegue: commit y push; respaldar los archivos que se reemplazan y comprobar que coinciden con el commit anterior (en el pasado hubo cambios hechos directo en el servidor); si la versión cambia la BD, respaldarla antes (PHP temporal con nombre aleatorio, solo lectura, que se borra enseguida); subir primero las librerías y páginas nuevas; descargar lo subido y compararlo; verificar login (200), cabeceras CSP y, si hubo migración, versión de BD y conteos. Solo se despliega cuando el usuario lo pide.
- Host `199.188.201.4`, puerto `21098`, usuario `aqreqjec`, `remotePath` = `/home/aqreqjec/maval.solucioneseys.co`.
- La cuenta **no tiene shell SSH** (solo SFTP) y el MySQL remoto **no acepta conexiones externas**.
- Para exportar la BD de producción se usó un PHP temporal con token subido por SFTP, ejecutado por HTTPS y borrado de inmediato. Repetir el mismo método si hace falta una copia nueva.
- Base de producción: `aqreqjec_maval` (credenciales en el `.bak`).
- En el servidor hay otras carpetas no relacionadas (`decidex`, `decidex.solucioneseys.co`, etc.); no tocarlas.
- `.vscode/sftp.json` tiene contraseña en texto plano: no subirlo a ningún repositorio.

## Estructura
- `index.php`: enrutador. `?p=<pagina>` carga `app/pages/<pagina>.php` (lista blanca en el propio `index.php`), exige login y valida CSRF.
- `login.php`, `logout.php`, `instalar.php` (instalador; en producción ya se eliminó la ejecución, aquí queda `instalar.php.old`), `archivo.php` (entrega de adjuntos con permiso).
- `app/bootstrap.php`: núcleo (config, PDO, sesión, CSRF, auth, permisos `can()`/`require_perm()`, migraciones, catálogos, `MONEDAS`, `usuario_firma()`). `APP_VERSION` 1.26.3, `DB_VERSION` 20. Función `q()` para consultas preparadas, `db()` para el PDO.
- `app/pages/`: una página por módulo (tickets, inventario, computo*, importar, mantenimiento*, mant_publicados, cotizacion*, informe*, orden*, boveda*, usuarios, roles, rol_form, empresas*, config_correo, gastos, estadisticas, presupuesto, categorias, cartera*, factura*, ingresos, por_facturar*, perfil, inicio). La lista blanca está en `index.php`.
- `app/computo.php`, `app/importar.php`, `app/masivo.php`: lógica de inventario de cómputo, importación masiva Excel/CSV y acciones masivas.
- `app/mail.php` (SMTP propio sin dependencias, ajustes en tabla `ajustes`, plantilla HTML, `despues()` envía tras responder), `app/notificaciones.php` (avisos de tickets y recordatorios de mantenimiento), `app/mantenimiento.php` (lógica del planeador), `app/cotizaciones.php` (totales, datos del emisor y PDF de cotizaciones en 2 formatos), `cron.php` (tarea diaria de recordatorios).
- `app/lib/`: `xlsx.php` (genera), `xlsx_read.php` (lee), `pdf.php` — librerías propias, sin dependencias.
- `app/layout_top.php` / `layout_bottom.php`: plantilla.
- `sql/schema.sql`: esquema para instalaciones nuevas. `migrar()` (en `bootstrap.php`) aplica las migraciones pendientes hasta `DB_VERSION` en la primera petición tras subir una versión nueva.
- `assets/`: CSS/JS (se versionan por `filemtime`); `assets/img/banner_cotizacion.png` es el encabezado por defecto de las cotizaciones. `uploads/`: adjuntos (protegidos por `.htaccess`).
- `maval.zip`: paquete de despliegue anterior. `error_log`: log de PHP del servidor.

## Base de datos (tablas)
empresas, usuarios, login_intentos, equipos, equipo_software, equipo_movimientos, tickets, ticket_comentarios, adjuntos, gasto_categorias, gastos, presupuestos, facturas, pagos, **roles, rol_permisos, ajustes, correo_log, mantenimientos, mant_publicados, cotizaciones, cotizacion_items, cartera_envios, por_facturar, empresa_notificar, informes, informe_filas, ordenes, orden_filas, bovedas, boveda, boveda_acceso, boveda_log** (+ `app_meta`, usada para versionado del esquema).

## Registrar mantenimientos realizados en bloque (v1.25.0)
- Planeador → «Registrar realizado» (`?p=mantenimiento_form&modo=realizado`, permisos *crear* y *aprobar*): varios equipos, fecha pasada o de hoy, técnico, actividades (vacío = sugeridas por tipo), observaciones y repetición opcional. Cierra la programación pendiente de esa fecha o anterior (no duplica), omite equipos ya registrados ese día y usa `mant_realizar()` (hoja de vida y siguiente programación). Sin cambios de BD.

## Informe de mantenimientos para el cliente (v1.25.0)
- Planeador → «Informe para cliente» (`?p=mantenimiento_informe`, permiso *ver*, respeta el alcance del usuario): empresa, rango de fechas y observaciones generales; vista previa y PDF (`mant_informe_pdf()` en `app/mantenimiento.php`) con resumen por tipo, tabla de equipos, actividades y firmas. No se guarda ni se envía por correo.

## Firma del técnico (v1.26.0)
- Mi perfil → «Mi firma» (usuarios con `mantenimiento.aprobar`): se guarda en `uploads/firma_{id}.png|jpg`. El informe de mantenimiento la imprime sobre «Realizado por» solo si todas las filas son del mismo técnico y quien genera el PDF es ese técnico o un administrador; si ninguna fila tiene técnico (v1.26.2), firma quien lo genera (alcance *todos* con `mantenimiento.aprobar`). Sin cambios de BD.

## Informes de mantenimiento publicados (v1.26.0, BD v20)
- En «Informe para cliente» (solo alcance *todos*) quien tiene `mantenimiento.aprobar` pulsa **Aprobar y publicar**: se genera `IM-0001`, el PDF se guarda inmutable en `uploads/informes_mant/` (nombre aleatorio) y se avisa con enlace a los usuarios de la empresa con permiso `infmant.ver`. Menú Soporte → Informes de mantenimiento (`app/mant_publicados.php`, tabla `mant_publicados`): el cliente (alcance empresa/propios) ve solo los de su empresa, descarga y marca «Recibido a satisfacción»; el equipo ve todos, si fue descargado, y puede anular. Desde v1.26.1 el administrador puede **eliminar** los anulados (registro y PDF; `ajustes.mant_pub_ultimo` evita reutilizar el número). La migración v20 da `infmant.ver` a los roles con alcance *empresa*.

## Roles y permisos (v1.4.0)
- Cada usuario tiene un **rol** (`usuarios.rol_id`). Roles del sistema: Administrador (acceso total, no editable), Usuario y Empresa (permisos editables). Se pueden crear roles propios en *Roles y permisos*.
- Un rol define el **alcance** de los datos (todos / solo su empresa / solo los propios) y una matriz **módulo × acción** (consultar, crear, editar, eliminar, aprobar, administrar) guardada en `rol_permisos`. Módulos y acciones válidas: constante `MODULOS` en `bootstrap.php`.
- En código: `can('modulo', 'accion')`, `require_perm()`, `alcance()`. `is_admin()` solo identifica al rol Administrador. La columna heredada `usuarios.rol` se mantiene sincronizada (admin/usuario/empresa).
- Mesa de ayuda: *administrar* = atender (estado, asignar, notas internas, recibe avisos del equipo); *aprobar* = marcar resuelto/cerrado.

## Cotizaciones (v1.4.0)
- Módulo `cotizaciones` (menú *Comercial*). Dos formatos: **items** (réplica de Prueba.pdf: encabezado del cliente, tabla Ítem/Referencia/Descripción/Marca/Unidad/Cant/Valor, totales, cuadros «Cordial saludo» y «Condiciones Comerciales») y **propuesta** (réplica de Prueba2.pdf: carta con Descripción, Alcances, Oferta comercial con mano de obra y Condiciones). Consecutivo único para ambos (`cot_siguiente()`, inicia en `ajustes.cot_inicio`). **Propuesta con hasta dos ofertas comerciales** (v5): `cotizacion_items.oferta` (1 o 2) y, en `cotizaciones`, `titulo1/titulo2`, `mano_obra2`, `subtotal2`, `iva2`, `total2` (los campos sin sufijo son la oferta 1). El PDF muestra «3. OFERTAS COMERCIALES» con «Oferta N: título» y un total por oferta; listados y correos muestran «$ a / $ b» (`cot_total_texto()`). Diseño del PDF con los colores del logo (azul `#0e2f56`, coral `#ff304f`; constantes `COT_*`): banner centrado con línea de acento, tablas con encabezado azul y filas alternas, títulos con cuadro coral, texto de Descripción y Alcances **justificado** (`SimplePdf::textJ`), y pie de página (franja azul con `assets/img/logo_cotizacion.png` y los datos de contacto centrados: dirección + teléfonos, correo y web; teléfonos por defecto `Cel - 3113082084`, editables). Cada oferta (y la cotización con ítems) tiene la casilla «Sumar los ítems y mostrar el total» (`cotizaciones.sumar1/sumar2`, por defecto marcada): si se desmarca, el PDF y el detalle muestran solo los valores por ítem, sin subtotal ni total. El campo «Mano de obra» ya no se ofrece; solo se conserva en cotizaciones antiguas que lo traían. Con dos ofertas, la casilla «Sumar las dos ofertas» (`cotizaciones.sumar_ofertas`) agrega «TOTAL OFERTA 1 + OFERTA 2» en el PDF y el detalle.
- **Moneda por ítem (v1.24.0, BD v19)**: `cotizacion_items.moneda` (COP por defecto, USD, EUR; constante `MONEDAS` en bootstrap y `money($v, $moneda)`). Cada ítem tiene su selector de moneda en el formulario. Los totales se calculan por moneda (`cot_sumas()`, `cot_sumas_txt()`): el PDF, el detalle, la lista y los correos muestran un total por cada moneda usada (p. ej. «US$ 301,00 + $ 500.000»). `cotizaciones.subtotal/total` guardan solo lo cotizado en pesos (KPI de la lista y «Por facturar»; este último avisa si hay ítems en otra moneda). La importación/exportación de Excel no maneja la moneda (los ítems importados quedan en pesos).
- PDF generado con `app/lib/pdf.php`, que ahora soporta imágenes (JPG y PNG 8 bits, con o sin alfa) y `wrap()`. Encabezado por defecto: `assets/img/banner_cotizacion.png`; se puede reemplazar desde *Configurar cotizaciones* (se guarda en `uploads/cot_banner.*`).
- Se envían por correo con el PDF adjunto desde una **cuenta SMTP propia** (claves `cot_*` en `ajustes`, `correo_config('cot')`), independiente de la de la mesa de ayuda. Permisos: *aprobar* = enviar y cambiar estado; *administrar* = configuración.

## Informes de servicio (v1.18.0)
- Módulo `informes` (menú *Comercial → Informes de servicio*; permisos ver, crear, editar, eliminar y *aprobar* = finalizar, reabrir y enviar por correo). Acta que se entrega al cliente al terminar una instalación; tres tipos definidos en `INF_TIPOS` (`app/informes.php`): **cámaras**, **conectividad y cableado estructurado** (clave `wifi`: Wi-Fi, rack, UPS, multitomas e internet) y **software**. Cada tipo trae sus columnas de la tabla de equipos, sus datos técnicos propios y pruebas sugeridas; para agregar un tipo basta añadir una entrada a `INF_TIPOS`.
- Módulo `ordenes` (v1.22.0, BD v16; menú *Comercial → Órdenes de servicio*; permisos ver, crear, editar, eliminar y *aprobar* = completar, cancelar, reabrir y enviar por correo). Orden de trabajo para el técnico (`app/ordenes.php`, `app/pages/ordenes.php`, `orden.php`, `orden_form.php`): cliente, tipo de servicio (`ORD_TIPOS`, incluye «Revisión técnica»), prioridad, fecha/hora programada, técnico (recibe correo al asignarlo), trabajo a realizar; luego trabajo realizado, materiales, horas, fotos antes/después (adjuntos `orden_antes` / `orden_despues`) y quien recibe. Estados Pendiente/Programada/En curso/Completada/Cancelada. Se crea desde un ticket (panel «Órdenes de servicio» del detalle; al completarla deja una nota interna en el ticket) o desde una cotización aceptada; de una orden completada se crea el informe de servicio (`informe_form?orden=ID`, precarga datos y materiales y enlaza `ordenes.informe_id`). PDF `ord_pdf()` y envío por correo con la cuenta de cotizaciones. Tablas `ordenes` y `orden_filas`. `inf_tabla_form()` (tabla editable) vive ahora en `app/informes.php` y la comparten ambos módulos.
- Módulo `boveda` (v1.23.0, BD v18; menú *Soporte → Bóvedas de claves*): **una bóveda por cliente** para guardar usuarios y contraseñas de los clientes (`app/boveda.php`, `app/pages/boveda.php`, `boveda_form.php`). Permisos: ver (lista sin secretos), crear, editar, eliminar, *aprobar* = ver/copiar usuarios, contraseñas y notas, *administrar* = crear/eliminar bóvedas, dar acceso, cambiar frase y código de recuperación, ver el registro. Además cada bóveda solo la ven los administradores y los usuarios marcados en `boveda_acceso` (para los demás da 404). Seguridad: usuario, contraseña y notas cifrados con AES-256-GCM con una DEK aleatoria por bóveda (aad = registro y campo); la DEK va envuelta con la FRASE MAESTRA (PBKDF2-SHA256, 600 000 iteraciones, sal propia) y con un CÓDIGO DE RECUPERACIÓN de 120 bits; ninguno se guarda. Al desbloquear, la DEK pasa a la sesión cifrada con una clave que solo viaja en la cookie `MAVALBOV` (HttpOnly, SameSite=Strict); bloqueo automático a los 10 min (`BOV_INACTIVIDAD`) y al cerrar sesión; 5 fallos en 15 min bloquean el desbloqueo. Las contraseñas no van en el HTML: se piden por POST (`accion=revelar`) y quedan en `boveda_log` (registro de accesos). Sin frase ni código no hay recuperación posible; el título y la dirección/URL se guardan sin cifrar para poder buscar. No hay exportación; los respaldos de BD solo contienen texto cifrado.
- Tablas (BD v12): `informes` (consecutivo `IS-0001`, tipo, estado Borrador/Finalizado, cliente, sede, técnico, cotización opcional, fechas, resumen, actividades, `datos` en JSON, recomendaciones, quién recibe, envío) e `informe_filas` (secciones `equipos` con hasta 6 columnas `c1..c6`, `materiales` y `pruebas`). Las fotos usan `adjuntos` con entidad `informe`.
- Páginas: `informes` (lista y filtros), `informe_form` (crear/editar; `?tipo=` y `?cotizacion=` para precargar), `informe` (vista, PDF con `?pdf=ver|bajar`, finalizar/reabrir, envío por correo con la cuenta de cotizaciones). El PDF (`inf_pdf()`) reutiliza banner, colores y pie de las cotizaciones e incluye las fotos JPG/PNG (se reducen si el servidor tiene GD). Un informe finalizado solo se edita reabriéndolo.
- Integración: la cotización *Aceptada* tiene «Crear informe»; el informe finalizado tiene «Pasar a por facturar» (`por_facturar_form?informe=ID`, toma la cotización y su valor si la hay).

## Usuarios a notificar por empresa (v1.16.0, reemplazado en v1.21.0)
- Hoy el formulario de empresa usa «Correos a notificar» (ver «Correo y notificaciones»). La tabla `empresa_notificar` (BD v11) sigue leyéndose en `notificar_ticket()` pero ya no se edita.

## Condiciones comerciales ajustadas al cuadro (v1.17.1)
- En el PDF de la cotización con ítems (`cot_pdf_items()`), cada condición (validez, tiempo de entrega, forma de pago) se parte en renglones con `SimplePdf::wrap()` para no salirse del cuadro; los dos cuadros inferiores crecen por igual si hace falta. «Forma de pago» ahora lleva «:» como las demás y las condiciones vacías no se muestran.

## Correos adicionales al responder un ticket (v1.17.0)
- En la respuesta del técnico (`ticket.php`) hay un campo «Notificar también a» con uno o varios correos (separados por coma, punto y coma o espacio). Esos correos reciben el mismo aviso (respuesta o cambio de estado, con el texto público) además del solicitante, soporte y usuarios de la empresa, sin duplicados. Solo lo ven los técnicos; no se guarda, aplica a ese envío. Las notas internas no envían correo. Se pasa como `ctx['extra']` a `notificar_ticket()`.

## Lista de equipos en el formulario de ticket (v1.16.3)
- El selector «Equipo» de `ticket_form.php` muestra `código · tipo marca — usuario — empresa` (sin modelo). El usuario es el responsable del equipo o, si no hay, la cuenta de usuario asignada.

## Búsqueda de tickets (v1.16.1)
- En `tickets.php` la búsqueda tiene botón *Buscar* y *Limpiar*, y busca por código, asunto, descripción, solicitante, empresa y equipo. Al buscar se incluyen también los tickets cerrados (el filtro «Sin cerrar» se cambia a «Todos los estados»).

## Por facturar (v1.15.0)
- Módulo `porfacturar` (menú *Finanzas → Por facturar*, con contador de pendientes): lista de trabajos/servicios realizados que aún no tienen factura. Tabla `por_facturar` (BD v10): fecha, cliente y NIT, concepto, detalle, valor, referencia, empresa que factura, fecha prevista de facturación, estado (Pendiente / Facturado / Descartado), enlace a la factura (`factura_id`) o número manual (`factura_numero`) y a la cotización (`cotizacion_id`). Páginas `por_facturar` (indicadores, filtros, Excel, pendiente por cliente) y `por_facturar_form`.
- **Facturar**: el botón abre `factura_form?pendiente=ID` ya precargado (empresa, cliente, NIT, concepto, subtotal = valor); al guardar la factura el pendiente pasa a *Facturado* y queda enlazado. También se puede marcar *ya facturado por fuera* (con número opcional), descartar y reabrir.
- Una cotización **Aceptada** muestra «Pasar a por facturar» (precarga cliente, valor total y referencia) y luego «Ya está en Por facturar». El inicio muestra el total pendiente y cuántos tienen fecha vencida.
- Permisos del módulo: ver / crear / editar / eliminar / *aprobar* (facturar, marcar facturado, descartar, reabrir). Facturar además exige `cartera.crear`.

## Categorías desde el presupuesto (v1.14.0)
- En *Estadísticas y presupuesto → Presupuesto* las categorías (Agua y alcantarillado, Arriendo…) se pueden **renombrar** (lápiz), **agregar** («Agregar categoría») y **quitar** (papelera) sin salir de la página y sin perder lo digitado en la tabla: las acciones `cat_crear`, `cat_renombrar` y `cat_quitar` responden JSON (en `presupuesto.php`). Permisos del módulo *categorias* (crear / editar / eliminar). Quitar: si la categoría no tiene gastos se elimina (su presupuesto se borra en cascada); si tiene gastos solo se desactiva. Son las mismas categorías de *Categorías de gasto* y de Gastos. Sin cambios de BD.

## Cartera por cliente y estados de cuenta (v1.13.0, traída de producción)
- Página `?p=cartera_cliente` (`app/pages/cartera_cliente.php`, lógica en `app/cartera_estado.php`): agrupa por cliente las facturas pendientes (el cliente se identifica por su nombre normalizado, `car_cli_clave()`, y se unen nombres con el mismo NIT) y arma el **estado de cuenta** que se envía por correo; cada envío queda en la tabla `cartera_envios` (BD v9: fecha, cliente, destinatarios, asunto, mensaje, facturas, saldo, resultado). Permiso nuevo `cartera.administrar` = enviar estados de cuenta. `enviar_correo()` acepta `desde_nombre` y `correo_plantilla()` un pie personalizado; el registro `correo_log` ya no se purga a los 90 días. Cartera muestra «Por cliente» y los clientes con mayor saldo enlazan a esa página.

## Texto final de la cotización con ítems (v1.12.0)
- Campo `cotizaciones.texto_final` (HTML normalizado, mismo editor con formato que «Alcances»: `cot_editor_rt()` en `cotizacion_form.php`, reutilizable). Se imprime justificado después de los totales y **antes** de los cuadros «Cordial saludo / Condiciones Comerciales» (pasa de página si hace falta; los cuadros no se parten) y se ve en el detalle. Valor por defecto para cotizaciones nuevas: *Configurar cotizaciones → Texto al final* (`ajustes.cot_texto_final`); las cotizaciones existentes quedan sin texto.

## Cartera por Excel (v1.11.0)
- En *Cartera*: **Excel** ahora exporta un .xlsx real (Empresa, Factura, Cliente, NIT, Emisión, Vencimiento, Concepto, Subtotal, IVA, Retenciones, Total, Abonado, Saldo, Días vencida, Estado) y **Importar Excel** (permiso *crear*): `?p=cartera_importar`, mismo flujo que empresas (subir → vista previa → confirmar). Columnas de la plantilla: Empresa, Factura, Cliente, NIT, Emisión, Vencimiento, Concepto, Subtotal, IVA, Retenciones, Total, Abonado, Saldo, Fecha abono, Notas. La empresa que factura (propia) viene de la columna o de un selector al subir. Total = Subtotal + IVA − Retenciones (si solo trae Total, el subtotal se calcula); «Abonado» (o «Saldo») registra un abono (método Otro, nota «Importado desde Excel»). Factura existente = misma empresa + número: se actualiza solo con lo que venga con valor y los abonos solo se agregan (nunca se borran ni reducen). Lógica en `app/cartera_importar.php`.

## Empresas por Excel (v1.10.0)
- En *Empresas*: botón **Excel** (exporta el listado, respeta el filtro Propias/Clientes) y **Importar Excel** (permiso *crear*): `?p=empresas_importar`, flujo subir → vista previa (nuevas / actualizar / omitir / error, descarga de filas con error) → confirmar, igual que la importación de equipos. Columnas: Razón social, NIT, Tipo (Cliente/Propia), Contacto, Teléfono, Correo, Dirección, Estado (Activa/Inactiva). Reconoce las existentes por NIT (ignora puntos y dígito de verificación) o por nombre; al actualizar, las celdas vacías no borran datos; una propia con facturas no puede pasar a cliente. Lógica en `app/empresas_importar.php`. Sin permiso *editar* las existentes solo se omiten.

## Descargar ítems en Excel (v1.9.2)
- Mientras la cotización está en **Borrador**, el detalle muestra «Ítems en Excel» (`?p=cotizacion&id=N&xlsx=1`): descarga Referencia, Descripción, Marca, Unidad, Cant, Valor unitario y Valor total (con columna Oferta si la propuesta tiene dos). El archivo se puede volver a importar tal cual. Si la cotización ya no es borrador la descarga se rechaza. Sin la extensión zip de PHP (XAMPP local) baja como CSV.

## Reordenar ítems (v1.9.1)
- En la tabla de ítems de cada oferta hay una casilla con la posición (escribir un número mueve el ítem allí), flechas subir/bajar y una agarradera para arrastrar. El orden de las filas es el orden que se guarda (`cotizacion_items.orden`) y el que sale en el PDF. Los ítems no pasan de una oferta a otra.

## Importar ítems desde archivo (v1.9.0)
- En el formulario de cotización (ambos formatos y cada oferta) el botón «Importar ítems desde archivo» sube un .xlsx o .csv con Referencia, Descripción, Marca, Unidad, Cant y Valor unitario. El endpoint JSON está en `cotizacion_form.php` (`accion=importar_items`) y la lectura en `cot_importar_items()` (reconoce encabezados en cualquier orden; sin encabezados usa el orden de la plantilla; máx. 500 filas; avisa de filas omitidas). Modo «agregar al final» o «reemplazar». Plantilla: `?p=cotizacion_form&plantilla=1`. Leer .xlsx requiere la extensión zip de PHP (en el XAMPP local no está: allí solo funciona CSV). En la propuesta, marca y referencia se imprimen en una línea gris bajo la descripción.

## Texto con formato (v1.8.0)
- «2. Alcances de la propuesta» usa un editor `contenteditable` (barra: tipo de letra Arial/Times/Courier, tamaño, negrilla, viñetas, numeración, quitar formato). `app/richtext.php` reduce el HTML del navegador a un subconjunto seguro (`cot_rich_normalizar`, se guarda en `cotizaciones.alcances`; el texto plano antiguo sigue funcionando), lo muestra (`cot_rich_html`) y lo dibuja en el PDF justificado (`cot_rich_pdf`). `SimplePdf` ahora incluye Times y Courier (`textF`, `widthF`; las medidas de Times son tablas AFM aproximadas).
- Para dar formato a otro campo (p. ej. Descripción) basta repetir el bloque del editor y usar `cot_rich_pdf` en el PDF.

## Correo y notificaciones
- Configuración en *Correo y notificaciones* (SMTP o `mail()`); la contraseña se guarda cifrada con una clave derivada de la config de la BD (si cambia la clave de la BD hay que reescribirla).
- Tickets: aviso al solicitante al crear, en cada cambio de estado y en cada respuesta pública; aviso al equipo de soporte. Las notas internas no se envían.
- Tickets (v1.22.0, BD v17): solo dos categorías, **Sistemas** y **Locativas** (`TICKET_CATEGORIAS`), cada una con «tipo de mantenimiento y arreglo» obligatorio (`TICKET_SUBCATEGORIAS`, columna `tickets.subcategoria` VARCHAR(120)). Sistemas: Hardware, Software, Red e internet, Impresión, Correo, Accesos y contraseñas, Cámaras y seguridad; Locativas: 28 tipos (estibas, paredes, piso, techos, puertas y ventanas, etc.). La migración v17 pasó las categorías antiguas de sistemas a subcategoría y «Mantenimiento y arreglos locativos» a Locativas; «Telefonía / celular», «Climatización» y «Otro» quedan como estaban (el filtro de la lista las incluye mientras haya tickets). Se muestra en el detalle, la lista y el correo.
- Empresas: cuenta de correo propia para los tickets de la empresa (columnas `empresas.tk_*`, BD v14; formulario de empresa con botón «Usar Microsoft 365»: smtp.office365.com, 587, STARTTLS). `correo_config_empresa()` (mail.php) y `enviar_correo(... 'config' => $cfg)`; `notificar_ticket()` envía todo con esa cuenta y, si falla, reintenta con la cuenta general. Contraseña cifrada con `secreto_cifrar`. Microsoft retira la autenticación básica de SMTP: si el inquilino la bloquea haría falta OAuth2 (no implementado).
- Empresas: «Correos a notificar» (`empresas.notificar_correos`, BD v15): direcciones libres (una por línea o separadas por coma) que reciben copia de los tickets de la empresa (creación, respuestas, estado). Reemplazó las casillas de usuarios del formulario; la tabla `empresa_notificar` sigue leyéndose en `notificar_ticket()` pero ya no se edita (estaba vacía en producción).
- Mantenimiento: aviso al programar, recordatorio N días antes y recordatorios cada N días mientras esté vencido. Una vez al día se dispara con la primera visita; para puntualidad configurar en cPanel un cron diario: `php /home/USUARIO/maval.solucioneseys.co/cron.php` (o la URL con token que muestra la pantalla de configuración).

## Pruebas útiles (local)
- Verificar PDF visualmente: generar el PDF desde PHP y renderizarlo con pdf.js en Edge headless (`msedge --headless=new --allow-file-access-from-files --screenshot` sobre un HTML que incrusta el PDF en base64 y usa `pdf.min.js` + `pdf.worker.min.js` locales); no hay `pdftoppm` instalado.
- Probar correos sin buzón real con un servidor SMTP falso en PHP (`stream_socket_server` en 127.0.0.1:2525) y configurar el SMTP de la app hacia él.
- Para probar permisos crear usuarios y roles de prueba y borrarlos al terminar.

## Entorno local y estado al 2026-12-05
- Apache y MySQL de XAMPP se encienden a mano. En la BD local quedan 14 mantenimientos **de prueba** de FENOCOL (23/11/2026) y la firma de prueba del administrador en `uploads/`.
- Imágenes de firma generadas para el administrador: `C:\Users\jalvarez\Documents\firmas\` (se usa la opción 1; no van al repositorio).
- Producción: los 14 mantenimientos del 23/11/2026 de SERVICIOS TRANSPORTE Y LOGISTICA S.A.S. quedaron registrados **sin técnico**, con repetición semestral (siguiente 24/05/2027).
- Pendiente del usuario: reemplazar el informe publicado `IM-0002` (salió sin firma) publicando uno nuevo, y comprobar la firma en producción. El aviso por correo al publicar no se ha probado.
- v1.26.3 (2026-12-06): *Cartera* se puede ordenar haciendo clic en los encabezados Factura (por la parte numérica), Cliente, Emisión, Vence, Total y Saldo (`orden` y `dir` en la URL; también aplica al Excel). Por defecto, vencimiento más próximo primero.
- **Agente de inventario (en pausa por el usuario, 2026-12-06), sin commit ni producción:** en el árbol de trabajo local hay archivos nuevos (`agente.php`, `app/agentes.php`, `app/pages/agentes.php`) y cambios en `bootstrap.php` (v1.27.0, BD v21), `index.php`, `layout_top.php`, `equipo.php` y `sql/schema.sql`. El agente de Windows y su instalador `.exe` están fuera del repositorio en la carpeta `maval-agente` del perfil del usuario. Al retomarlo: el `bootstrap.php` local trae esos cambios, así que no se debe desplegar tal cual sin querer subir también el agente (BD de producción pasaría a v21: respaldar antes).
- Pruebas en local: usar usuarios y registros de prueba identificables y borrar **solo** esos (una limpieza general borró un informe local que no era de la prueba).
- **Piloto en Rust (suspendido por el usuario el 2026-12-04):** `C:\Users\jalvarez\maval-rust` (fuera del repositorio, solo lectura, 127.0.0.1:8765, sin inicio de sesión: no publicar). Rust 1.100.1 GNU instalado en el perfil. El hosting compartido de Namecheap prohíbe procesos permanentes; migrar exigiría un VPS. No hacer nada más sin que el usuario lo pida.

## Seguridad existente
bcrypt, CSRF en formularios, bloqueo tras 8 intentos fallidos (15 min), cierre de sesión por inactividad (4 h), adjuntos servidos solo con permiso, `app/`, `sql/` y `uploads/` bloqueadas por `.htaccess`. Límite de adjuntos 10 MB (`.user.ini`).

## Flujo de trabajo acordado
1. Trabajar y probar en local (XAMPP).
2. Antes de desplegar: confirmar que `app/config.php` **no** se sube (ni `uploads/` local si se quiere conservar los adjuntos de producción).
3. Subir cambios por SFTP (extensión de VS Code), solo los archivos modificados.
4. Hacer copia de la BD y de `uploads/` antes de cambios de esquema.

## Pendientes / notas
- `.gitignore` ya excluye `app/config.php`, `config.remote.php.bak`, `.vscode/`, `uploads/*`, `error_log`, zips.
- **Sincronizado el 2026-10-25:** producción estaba en v1.13.0 (cambios hechos fuera de este equipo y sin pasar por git); se trajeron al proyecto local los 9 archivos que diferían (todos adiciones sobre la v1.12.1). Local y producción son idénticos salvo `app/config.php`.
- **Pendiente tras el despliegue v1.4.0 (hacerlo como administrador en producción):** configurar la cuenta de correo de la mesa de ayuda (*Correo y notificaciones*), la de cotizaciones, los datos de la empresa y el consecutivo inicial (*Configurar cotizaciones*), y crear en cPanel el Cron Job diario `php /home/aqreqjec/maval.solucioneseys.co/cron.php`.
- Al desplegar una versión nueva: subir los archivos modificados (nunca `app/config.php`), entrar como administrador (la BD se migra sola) y hacer antes copia de la BD.
- Ideas pendientes: permisos por usuario (hoy son por rol), restringir el acceso por IP, reportes de cotizaciones por cliente.
- `INSTALACION.md` tiene la guía de instalación en cPanel (el archivo tiene problemas de codificación al leerlo desde PowerShell; está en UTF-8).
- La contraseña SFTP y la de la BD de producción fueron manejadas en esta sesión; considerar rotarlas.

## Revisión de seguridad de producción (2026-11-16)
- **Bien:** HTTPS forzado (301); cookie de sesión `Secure; HttpOnly; SameSite=Lax`; CSRF en todos los POST; consultas preparadas (sin interpolación de datos del usuario); salida escapada con `e()`; contraseñas con bcrypt y mínimo 8 caracteres; límite de 8 intentos fallidos por correo/IP en 15 minutos; `app/`, `sql/` y `uploads/` bloqueados (403); adjuntos solo vía `archivo.php` con permiso; extensiones de adjuntos restringidas con nombre aleatorio; `cron.php` exige token; `debug` apagado; un solo administrador y los roles no administradores sin permisos sensibles.
- **Hallazgos de esa revisión (resueltos en v1.18.1):** se quitaron del servidor los archivos sobrantes (`maval.zip`, `instalar.php`, `instalar.php.old`, carpeta `maval/`) y se agregaron HSTS y CSP. Comparación del 2026-12-04: el código de producción coincidía con el repositorio; solo hay de más `.user.ini` y `error_log`.
- **Endurecimiento desplegado en v1.18.1:** cabeceras HSTS, CSP (jsdelivr y Google Fonts permitidos), Permissions-Policy y sin `X-Powered-By` (`app/bootstrap.php`); el login ya no revela si un correo existe o está inactivo ni por mensaje ni por tiempo (`login.php`); `archivo.php` permite ver las fotos de informes con el permiso `informes.ver` (antes solo el administrador).
- Otros puntos menores: la clave que cifra la contraseña SMTP se deriva de las credenciales de la BD (AES-CBC sin HMAC); la contraseña SFTP/BD pasó por sesiones de trabajo (rotarlas); el 2026-11-14 hubo un error de conexión a MySQL en producción (transitorio, quedó en `error_log`).
