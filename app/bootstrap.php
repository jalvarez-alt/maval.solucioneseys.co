<?php
/**
 * MAVAL - núcleo de la aplicación: configuración, base de datos, sesión, seguridad y utilidades.
 */
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('APP_DIR', __DIR__);
define('UPLOAD_DIR', APP_ROOT . '/uploads');
define('APP_VERSION', '1.26.1');
define('DB_VERSION', 20);
/** Versión de un archivo estático según su fecha de modificación: obliga al navegador a recargarlo cuando cambia. */
function asset(string $path): string { $f = APP_ROOT . '/' . $path; return $path . '?v=' . (is_file($f) ? filemtime($f) : APP_VERSION); }

if (!is_file(APP_DIR . '/config.php')) {
    header('Location: instalar.php');
    exit;
}
$CONFIG = require APP_DIR . '/config.php';

date_default_timezone_set($CONFIG['timezone'] ?? 'America/Bogota');
error_reporting(E_ALL);
ini_set('display_errors', !empty($CONFIG['debug']) ? '1' : '0');
ini_set('log_errors', '1');

// ---------- Sesión segura ----------
if (session_status() !== PHP_SESSION_ACTIVE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') == 443);
    session_name('MAVALSESS');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
header('Content-Security-Policy: default-src \'self\'; script-src \'self\' \'unsafe-inline\' https://cdn.jsdelivr.net; style-src \'self\' \'unsafe-inline\' https://cdn.jsdelivr.net https://fonts.googleapis.com; '
    . 'font-src \'self\' data: https://cdn.jsdelivr.net https://fonts.gstatic.com; img-src \'self\' data: blob:; connect-src \'self\'; object-src \'none\'; base-uri \'self\'; form-action \'self\'; frame-ancestors \'self\'');
if ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') == 443)) header('Strict-Transport-Security: max-age=31536000');   // el sitio solo se usa por HTTPS
header_remove('X-Powered-By');
// ---------- Base de datos ----------
function db(): PDO
{
    static $pdo = null;
    global $CONFIG;
    if ($pdo) return $pdo;
    $opts = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    if (($CONFIG['db']['driver'] ?? 'mysql') === 'sqlite') {
        // Solo para pruebas locales.
        $pdo = new PDO('sqlite:' . $CONFIG['db']['path'], null, null, $opts);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->sqliteCreateFunction('YEAR', fn($d) => $d ? (int)substr((string)$d, 0, 4) : null, 1);
        $pdo->sqliteCreateFunction('MONTH', fn($d) => $d ? (int)substr((string)$d, 5, 2) : null, 1);
        $pdo->sqliteCreateFunction('DATEDIFF', fn($a, $b) => ($a && $b) ? (int)round((strtotime(substr((string)$a, 0, 10)) - strtotime(substr((string)$b, 0, 10))) / 86400) : null, 2);
        $pdo->sqliteCreateFunction('GREATEST', fn($a, $b) => max($a, $b), 2);
        return $pdo;
    }
    $c = $CONFIG['db'];
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], (int)($c['port'] ?? 3306), $c['name']);
    $pdo = new PDO($dsn, $c['user'], $c['pass'], $opts);
    $pdo->exec("SET time_zone = '" . date('P') . "'");
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $i = 0;
    foreach (array_values($params) as $v) {
        $i++;
        $type = is_int($v) ? PDO::PARAM_INT : (is_bool($v) ? PDO::PARAM_BOOL : ($v === null ? PDO::PARAM_NULL : PDO::PARAM_STR));
        $st->bindValue($i, is_float($v) ? (string)$v : $v, $type);
    }
    $st->execute();
    return $st;
}
function all(string $sql, array $params = []): array { return q($sql, $params)->fetchAll(); }
function one(string $sql, array $params = []): ?array { $r = q($sql, $params)->fetch(); return $r ?: null; }
function val(string $sql, array $params = []) { $r = q($sql, $params)->fetchColumn(); return $r === false ? null : $r; }

function insert(string $table, array $data): int
{
    $cols = array_keys($data);
    $sql = "INSERT INTO $table (" . implode(',', $cols) . ") VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ")";
    q($sql, array_values($data));
    return (int)db()->lastInsertId();
}
function update(string $table, array $data, int $id): void
{
    $set = implode(',', array_map(fn($c) => "$c = ?", array_keys($data)));
    q("UPDATE $table SET $set WHERE id = ?", array_merge(array_values($data), [$id]));
}

/** Convierte el esquema MySQL a SQLite (solo pruebas locales). */
function sql_sqlite(string $sql): string
{
    $sql = preg_replace('/INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY/', 'INTEGER PRIMARY KEY AUTOINCREMENT', $sql);
    $sql = preg_replace('/\)\s*ENGINE=[^;]+(;|$)/', ')$1', $sql);
    return preg_replace('/UNIQUE KEY \w+ \(/', 'UNIQUE (', $sql);
}

/** Actualiza la base de datos de instalaciones anteriores sin perder información. */
function migrar(): void
{
    global $CONFIG;
    $sqlite = ($CONFIG['db']['driver'] ?? 'mysql') === 'sqlite';
    try { $v = (int)val("SELECT valor FROM app_meta WHERE clave = 'db_version'"); } catch (Throwable $e) { $v = 1; }
    if ($v >= DB_VERSION) return;
    $run = function (string $sql, bool $tolerar = false) use ($sqlite) {
        try { db()->exec($sqlite ? sql_sqlite($sql) : $sql); } catch (Throwable $e) { if (!$tolerar) throw $e; }
    };
    $eng = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    if ($v < 2) {
        $run('CREATE TABLE IF NOT EXISTS app_meta (clave VARCHAR(40) NOT NULL PRIMARY KEY, valor VARCHAR(255) NULL)' . $eng);
        foreach (['cargo VARCHAR(100) NULL', 'correos VARCHAR(500) NULL', 'procesador VARCHAR(120) NULL', 'ram VARCHAR(40) NULL', 'disco VARCHAR(80) NULL', 'renovacion VARCHAR(10) NULL'] as $col) {
            $run('ALTER TABLE equipos ADD COLUMN ' . $col, true); // ya existe: se ignora
        }
        $run('CREATE TABLE IF NOT EXISTS equipo_software (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, equipo_id INT UNSIGNED NOT NULL, categoria VARCHAR(12) NOT NULL,
            nombre VARCHAR(150) NOT NULL, version VARCHAR(60) NULL, tipo_licencia VARCHAR(40) NULL, licencia VARCHAR(10) NOT NULL DEFAULT \'Legal\',
            vence DATE NULL, FOREIGN KEY (equipo_id) REFERENCES equipos(id) ON DELETE CASCADE)' . $eng);
        $run("UPDATE equipos SET tipo = 'Escritorio' WHERE tipo = 'Computador de escritorio'");
    }
    if ($v < 3) migrar_v3($run, $eng);
    if ($v < 4) migrar_v4($run, $eng);
    if ($v < 5) migrar_v5($run);
    if ($v < 6) $run('ALTER TABLE cotizaciones ADD COLUMN sumar_ofertas TINYINT NOT NULL DEFAULT 0', true); // v6: sumar las dos ofertas en un total combinado
    if ($v < 8) $run('ALTER TABLE cotizaciones ADD COLUMN texto_final TEXT NULL', true);   // v8: texto al final de la cotización con ítems
    if ($v < 7) { $run('ALTER TABLE cotizaciones ADD COLUMN sumar1 TINYINT NOT NULL DEFAULT 1', true); $run('ALTER TABLE cotizaciones ADD COLUMN sumar2 TINYINT NOT NULL DEFAULT 1', true); } // v7: el usuario decide si cada oferta suma sus ítems y muestra el total
    if ($v < 9) migrar_v9($run, $eng);
    if ($v < 10) migrar_v10($run, $eng);
    if ($v < 11) migrar_v11($run, $eng);
    if ($v < 12) migrar_v12($run, $eng);
    if ($v < 13) $run('ALTER TABLE tickets ADD COLUMN subcategoria VARCHAR(60) NULL', true); // v13: subcategoría de «Mantenimiento y arreglos locativos»
    if ($v < 14) foreach (['tk_desde VARCHAR(150) NULL', 'tk_desde_nombre VARCHAR(120) NULL', 'tk_responder VARCHAR(150) NULL', 'tk_host VARCHAR(150) NULL', 'tk_puerto INT NULL', 'tk_seguridad VARCHAR(5) NULL', 'tk_usuario VARCHAR(150) NULL', 'tk_clave VARCHAR(500) NULL'] as $col) $run('ALTER TABLE empresas ADD COLUMN ' . $col, true); // v14: cuenta de correo propia de la empresa para sus tickets
    if ($v < 15) $run('ALTER TABLE empresas ADD COLUMN notificar_correos VARCHAR(1000) NULL', true); // v15: correos libres a notificar de los tickets de la empresa
    if ($v < 16) migrar_v16($run, $eng);
    if ($v < 17) migrar_v17($run);
    if ($v < 18) migrar_v18($run, $eng);
    if ($v < 19) $run("ALTER TABLE cotizacion_items ADD COLUMN moneda VARCHAR(3) NOT NULL DEFAULT 'COP'", true); // v19: moneda de cada ítem (COP, USD, EUR)
    if ($v < 20) migrar_v20($run, $eng);
    $run("DELETE FROM app_meta WHERE clave = 'db_version'");
    $run("INSERT INTO app_meta (clave, valor) VALUES ('db_version', '" . DB_VERSION . "')");
}

/** v20: informes de mantenimiento publicados para el cliente; los roles con alcance «empresa» pueden verlos. */
function migrar_v20(callable $run, string $eng): void
{
    $run('CREATE TABLE IF NOT EXISTS mant_publicados (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  consecutivo INT UNSIGNED NOT NULL,
  empresa_id INT UNSIGNED NOT NULL,
  empresa_nombre VARCHAR(150) NOT NULL,
  desde DATE NOT NULL,
  hasta DATE NOT NULL,
  equipos INT NOT NULL DEFAULT 0,
  archivo VARCHAR(60) NOT NULL,
  publicado_por INT UNSIGNED NULL,
  publicado DATETIME NOT NULL,
  anulado DATETIME NULL,
  anulado_por INT UNSIGNED NULL,
  descargado DATETIME NULL,
  recibido DATETIME NULL,
  recibido_por INT UNSIGNED NULL,
  recibido_nombre VARCHAR(120) NULL,
  UNIQUE KEY uq_mant_pub (consecutivo)
)' . $eng);
    foreach (all("SELECT id FROM roles WHERE alcance = 'empresa'") as $rol) {
        if (!val("SELECT id FROM rol_permisos WHERE rol_id = ? AND modulo = 'infmant' AND accion = 'ver'", [$rol['id']])) insert('rol_permisos', ['rol_id' => $rol['id'], 'modulo' => 'infmant', 'accion' => 'ver']);
    }
}

/** v18: bóvedas de claves de los clientes (una por cliente; los secretos van cifrados; ver app/boveda.php). */
function migrar_v18(callable $run, string $eng): void
{
    $run('CREATE TABLE IF NOT EXISTS bovedas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(150) NOT NULL,
  empresa_id INT UNSIGNED NULL,
  sal_frase VARCHAR(40) NULL,
  dek_frase VARCHAR(200) NULL,
  sal_rec VARCHAR(40) NULL,
  dek_rec VARCHAR(200) NULL,
  creado_por INT UNSIGNED NULL,
  creado DATETIME NULL,
  UNIQUE KEY uq_boveda_empresa (empresa_id),
  FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE SET NULL,
  FOREIGN KEY (creado_por) REFERENCES usuarios(id) ON DELETE SET NULL
)' . $eng);
    $run('CREATE TABLE IF NOT EXISTS boveda (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  boveda_id INT UNSIGNED NOT NULL,
  titulo VARCHAR(150) NOT NULL,
  tipo VARCHAR(30) NOT NULL DEFAULT \'Otro\',
  host VARCHAR(255) NULL,
  usuario_enc TEXT NULL,
  clave_enc TEXT NULL,
  notas_enc TEXT NULL,
  clave_cambiada DATETIME NULL,
  creado_por INT UNSIGNED NULL,
  creado DATETIME NULL,
  actualizado_por INT UNSIGNED NULL,
  actualizado DATETIME NULL,
  FOREIGN KEY (boveda_id) REFERENCES bovedas(id) ON DELETE CASCADE,
  FOREIGN KEY (creado_por) REFERENCES usuarios(id) ON DELETE SET NULL,
  FOREIGN KEY (actualizado_por) REFERENCES usuarios(id) ON DELETE SET NULL
)' . $eng);
    $run('CREATE TABLE IF NOT EXISTS boveda_acceso (
  boveda_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (boveda_id, usuario_id),
  FOREIGN KEY (boveda_id) REFERENCES bovedas(id) ON DELETE CASCADE,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
)' . $eng);
    $run('CREATE TABLE IF NOT EXISTS boveda_log (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  fecha DATETIME NOT NULL,
  usuario_id INT UNSIGNED NULL,
  usuario_nombre VARCHAR(120) NULL,
  accion VARCHAR(20) NOT NULL,
  boveda_id INT UNSIGNED NULL,
  boveda_nombre VARCHAR(150) NULL,
  entrada_id INT UNSIGNED NULL,
  detalle VARCHAR(200) NULL,
  ip VARCHAR(45) NULL,
  KEY ix_boveda_log_fecha (fecha)
)' . $eng);
}

/** v17: los tickets quedan en dos categorías (Sistemas y Locativas) con «tipo de mantenimiento y arreglo»; las categorías antiguas de sistemas pasan a ser subcategoría. */
function migrar_v17(callable $run): void
{
    $run('ALTER TABLE tickets MODIFY subcategoria VARCHAR(120) NULL', true);
    foreach (['Hardware', 'Software', 'Red e internet', 'Impresión', 'Correo', 'Accesos y contraseñas', 'Cámaras y seguridad'] as $c) {
        $run("UPDATE tickets SET subcategoria = categoria, categoria = 'Sistemas' WHERE categoria = " . db()->quote($c), true);
    }
    $run("UPDATE tickets SET categoria = 'Locativas' WHERE categoria = 'Mantenimiento y arreglos locativos'", true);
}

/** v16: órdenes de servicio (orden de trabajo del técnico con materiales, horas y fotos). */
function migrar_v16(callable $run, string $eng): void
{
    $run('CREATE TABLE IF NOT EXISTS ordenes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  consecutivo INT UNSIGNED NOT NULL,
  estado VARCHAR(12) NOT NULL DEFAULT \'Pendiente\',
  tipo VARCHAR(40) NOT NULL,
  prioridad VARCHAR(10) NOT NULL DEFAULT \'Normal\',
  empresa_id INT UNSIGNED NULL,
  cliente_nombre VARCHAR(150) NOT NULL,
  cliente_nit VARCHAR(30) NULL,
  contacto VARCHAR(150) NULL,
  telefono VARCHAR(40) NULL,
  cliente_email VARCHAR(150) NULL,
  sede VARCHAR(200) NULL,
  tecnico_id INT UNSIGNED NULL,
  tecnico_nombre VARCHAR(120) NULL,
  ticket_id INT UNSIGNED NULL,
  cotizacion_id INT UNSIGNED NULL,
  informe_id INT UNSIGNED NULL,
  referencia VARCHAR(80) NULL,
  fecha_programada DATE NULL,
  hora_programada VARCHAR(5) NULL,
  fecha_inicio DATETIME NULL,
  fecha_fin DATETIME NULL,
  descripcion TEXT NULL,
  trabajo_realizado TEXT NULL,
  observaciones TEXT NULL,
  firma_nombre VARCHAR(120) NULL,
  firma_cargo VARCHAR(100) NULL,
  enviado DATETIME NULL,
  enviado_a VARCHAR(500) NULL,
  creado_por INT UNSIGNED NULL,
  creado DATETIME NULL,
  actualizado DATETIME NULL,
  UNIQUE KEY uq_orden_consecutivo (consecutivo),
  FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE SET NULL,
  FOREIGN KEY (tecnico_id) REFERENCES usuarios(id) ON DELETE SET NULL,
  FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE SET NULL,
  FOREIGN KEY (cotizacion_id) REFERENCES cotizaciones(id) ON DELETE SET NULL,
  FOREIGN KEY (informe_id) REFERENCES informes(id) ON DELETE SET NULL
)' . $eng);
    $run('CREATE TABLE IF NOT EXISTS orden_filas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  orden_id INT UNSIGNED NOT NULL,
  seccion VARCHAR(12) NOT NULL,
  orden INT NOT NULL DEFAULT 0,
  c1 VARCHAR(250) NULL, c2 VARCHAR(250) NULL, c3 VARCHAR(250) NULL, c4 VARCHAR(250) NULL,
  FOREIGN KEY (orden_id) REFERENCES ordenes(id) ON DELETE CASCADE
)' . $eng);
}

/** v12: informes de servicio (instalación de cámaras, redes inalámbricas y software). */
function migrar_v12(callable $run, string $eng): void
{
    $run('CREATE TABLE IF NOT EXISTS informes (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, consecutivo INT UNSIGNED NOT NULL, tipo VARCHAR(12) NOT NULL, estado VARCHAR(12) NOT NULL DEFAULT \'Borrador\',
        empresa_id INT UNSIGNED NULL, cliente_nombre VARCHAR(150) NOT NULL, cliente_nit VARCHAR(30) NULL, contacto VARCHAR(150) NULL, cliente_email VARCHAR(150) NULL, sede VARCHAR(200) NULL,
        tecnico_id INT UNSIGNED NULL, tecnico_nombre VARCHAR(120) NULL, cotizacion_id INT UNSIGNED NULL, referencia VARCHAR(80) NULL, fecha_inicio DATE NOT NULL, fecha_fin DATE NULL,
        resumen TEXT NULL, actividades TEXT NULL, datos TEXT NULL, recomendaciones TEXT NULL, firma_nombre VARCHAR(120) NULL, firma_cargo VARCHAR(100) NULL,
        enviado DATETIME NULL, enviado_a VARCHAR(500) NULL, creado_por INT UNSIGNED NULL, creado DATETIME NULL, actualizado DATETIME NULL, UNIQUE KEY uq_informe_consecutivo (consecutivo),
        FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE SET NULL, FOREIGN KEY (tecnico_id) REFERENCES usuarios(id) ON DELETE SET NULL,
        FOREIGN KEY (cotizacion_id) REFERENCES cotizaciones(id) ON DELETE SET NULL)' . $eng);
    $run('CREATE TABLE IF NOT EXISTS informe_filas (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, informe_id INT UNSIGNED NOT NULL, seccion VARCHAR(12) NOT NULL, orden INT NOT NULL DEFAULT 0,
        c1 VARCHAR(250) NULL, c2 VARCHAR(250) NULL, c3 VARCHAR(250) NULL, c4 VARCHAR(250) NULL, c5 VARCHAR(250) NULL, c6 VARCHAR(250) NULL,
        FOREIGN KEY (informe_id) REFERENCES informes(id) ON DELETE CASCADE)' . $eng);
}
/** v11: usuarios que reciben aviso por correo cuando se crea un ticket de una empresa. */
function migrar_v11(callable $run, string $eng): void
{
    $run('CREATE TABLE IF NOT EXISTS empresa_notificar (
        empresa_id INT UNSIGNED NOT NULL, usuario_id INT UNSIGNED NOT NULL, PRIMARY KEY (empresa_id, usuario_id),
        FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE CASCADE, FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE)' . $eng);
}

/** v10: pendientes por facturar (trabajos y servicios realizados que aún no tienen factura). */
function migrar_v10(callable $run, string $eng): void
{
    $run('CREATE TABLE IF NOT EXISTS por_facturar (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, fecha DATE NOT NULL, empresa_id INT UNSIGNED NULL, cliente_nombre VARCHAR(150) NOT NULL, cliente_nit VARCHAR(30) NULL,
        concepto VARCHAR(255) NOT NULL, detalle TEXT NULL, valor DECIMAL(15,2) NOT NULL DEFAULT 0, referencia VARCHAR(80) NULL, cotizacion_id INT UNSIGNED NULL,
        fecha_prevista DATE NULL, estado VARCHAR(12) NOT NULL DEFAULT \'Pendiente\', factura_id INT UNSIGNED NULL, factura_numero VARCHAR(40) NULL,
        creado_por INT UNSIGNED NULL, creado DATETIME NULL, actualizado DATETIME NULL,
        FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE SET NULL, FOREIGN KEY (cotizacion_id) REFERENCES cotizaciones(id) ON DELETE SET NULL,
        FOREIGN KEY (factura_id) REFERENCES facturas(id) ON DELETE SET NULL)' . $eng);
    $run('CREATE INDEX idx_por_facturar_estado ON por_facturar (estado, fecha_prevista)', true);
}

/** v9: registro de estados de cuenta enviados a los clientes (gestiones de cobro). */
function migrar_v9(callable $run, string $eng): void
{
    $run('CREATE TABLE IF NOT EXISTS cartera_envios (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, fecha DATETIME NOT NULL, cliente_clave VARCHAR(160) NOT NULL, cliente_nombre VARCHAR(150) NOT NULL,
        cliente_nit VARCHAR(30) NULL, empresa_id INT UNSIGNED NULL, destinatarios VARCHAR(500) NOT NULL, asunto VARCHAR(255) NOT NULL, mensaje TEXT NULL,
        facturas TEXT NULL, n_facturas INT NOT NULL DEFAULT 0, total_saldo DECIMAL(15,2) NOT NULL DEFAULT 0, ok TINYINT NOT NULL DEFAULT 0,
        error VARCHAR(500) NULL, usuario_id INT UNSIGNED NULL)' . $eng);
    $run('CREATE INDEX idx_car_envios_cliente ON cartera_envios (cliente_clave, fecha)', true);
}

/** v5: segunda oferta comercial en las propuestas. */
function migrar_v5(callable $run): void
{
    $run('ALTER TABLE cotizacion_items ADD COLUMN oferta TINYINT NOT NULL DEFAULT 1', true);
    foreach (['titulo1 VARCHAR(100) NULL', 'titulo2 VARCHAR(100) NULL', 'mano_obra2 DECIMAL(15,2) NOT NULL DEFAULT 0', 'subtotal2 DECIMAL(15,2) NOT NULL DEFAULT 0', 'iva2 DECIMAL(15,2) NOT NULL DEFAULT 0', 'total2 DECIMAL(15,2) NOT NULL DEFAULT 0'] as $col) {
        $run('ALTER TABLE cotizaciones ADD COLUMN ' . $col, true);
    }
}

/** v4: módulo de cotizaciones (encabezado e ítems). */
function migrar_v4(callable $run, string $eng): void
{
    $run('CREATE TABLE IF NOT EXISTS cotizaciones (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, consecutivo INT UNSIGNED NOT NULL, formato VARCHAR(10) NOT NULL DEFAULT \'items\',
        fecha DATE NOT NULL, ciudad VARCHAR(80) NULL, empresa_id INT UNSIGNED NULL, cliente_nombre VARCHAR(150) NOT NULL, cliente_nit VARCHAR(30) NULL,
        cliente_direccion VARCHAR(200) NULL, cliente_telefono VARCHAR(40) NULL, cliente_email VARCHAR(150) NULL, atencion VARCHAR(120) NULL,
        descripcion TEXT NULL, alcances TEXT NULL, subtotal DECIMAL(15,2) NOT NULL DEFAULT 0, mano_obra DECIMAL(15,2) NOT NULL DEFAULT 0,
        iva_pct DECIMAL(5,2) NOT NULL DEFAULT 0, iva DECIMAL(15,2) NOT NULL DEFAULT 0, total DECIMAL(15,2) NOT NULL DEFAULT 0,
        validez VARCHAR(100) NULL, tiempo_entrega VARCHAR(100) NULL, forma_pago VARCHAR(150) NULL, notas TEXT NULL,
        estado VARCHAR(10) NOT NULL DEFAULT \'Borrador\', enviada DATETIME NULL, enviada_a VARCHAR(500) NULL,
        creado_por INT UNSIGNED NULL, creado DATETIME NULL, actualizado DATETIME NULL, UNIQUE KEY uq_cot_consecutivo (consecutivo),
        FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE SET NULL)' . $eng);
    $run('CREATE TABLE IF NOT EXISTS cotizacion_items (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, cotizacion_id INT UNSIGNED NOT NULL, orden SMALLINT NOT NULL DEFAULT 0,
        referencia VARCHAR(60) NULL, descripcion VARCHAR(500) NOT NULL, marca VARCHAR(60) NULL, unidad VARCHAR(20) NULL,
        cantidad DECIMAL(12,2) NOT NULL DEFAULT 1, valor_unitario DECIMAL(15,2) NOT NULL DEFAULT 0, valor_total DECIMAL(15,2) NOT NULL DEFAULT 0,
        FOREIGN KEY (cotizacion_id) REFERENCES cotizaciones(id) ON DELETE CASCADE)' . $eng);
}

/** v3: roles y permisos, ajustes y registro de correo, planeador de mantenimiento y datos de aires acondicionados. */
function migrar_v3(callable $run, string $eng): void
{
    // Aires acondicionados (campos propios en equipos)
    foreach (['btu INT NULL', 'tipo_aire VARCHAR(30) NULL', 'tecnologia VARCHAR(12) NULL', 'refrigerante VARCHAR(12) NULL', 'voltaje VARCHAR(20) NULL', 'serial_exterior VARCHAR(120) NULL'] as $col) {
        $run('ALTER TABLE equipos ADD COLUMN ' . $col, true);
    }
    // Roles y permisos
    $run('CREATE TABLE IF NOT EXISTS roles (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, codigo VARCHAR(10) NULL, nombre VARCHAR(60) NOT NULL, descripcion VARCHAR(255) NULL,
        alcance VARCHAR(10) NOT NULL DEFAULT \'propios\', sistema TINYINT NOT NULL DEFAULT 0, creado DATETIME NULL, UNIQUE KEY uq_roles_nombre (nombre))' . $eng);
    $run('CREATE TABLE IF NOT EXISTS rol_permisos (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, rol_id INT UNSIGNED NOT NULL, modulo VARCHAR(30) NOT NULL, accion VARCHAR(15) NOT NULL,
        UNIQUE KEY uq_rol_permiso (rol_id, modulo, accion), FOREIGN KEY (rol_id) REFERENCES roles(id) ON DELETE CASCADE)' . $eng);
    $run('ALTER TABLE usuarios ADD COLUMN rol_id INT UNSIGNED NULL', true);
    if (!(int)val('SELECT COUNT(*) FROM roles')) {
        $base = [
            'admin'   => ['Administrador', 'Acceso total a la aplicación.', 'todos'],
            'usuario' => ['Usuario', 'Crea y sigue sus propios tickets y consulta los equipos que tiene asignados.', 'propios'],
            'empresa' => ['Empresa', 'Ve y crea tickets de toda su empresa y consulta el inventario y los mantenimientos de su empresa.', 'empresa'],
        ];
        foreach ($base as $cod => [$nom, $desc, $alc]) {
            $rid = insert('roles', ['codigo' => $cod, 'nombre' => $nom, 'descripcion' => $desc, 'alcance' => $alc, 'sistema' => 1, 'creado' => now()]);
            if ($cod !== 'admin') {
                foreach ([['tickets', 'ver'], ['tickets', 'crear'], ['computo', 'ver'], ['inventario', 'ver'], ['mantenimiento', 'ver']] as [$m, $a]) {
                    insert('rol_permisos', ['rol_id' => $rid, 'modulo' => $m, 'accion' => $a]);
                }
            }
            $run("UPDATE usuarios SET rol_id = $rid WHERE rol = '$cod'");
        }
    }
    $run("UPDATE usuarios SET rol_id = (SELECT id FROM roles WHERE codigo = 'usuario') WHERE rol_id IS NULL");
    // Ajustes (correo, notificaciones) y registro de envíos
    $run('CREATE TABLE IF NOT EXISTS ajustes (clave VARCHAR(40) NOT NULL PRIMARY KEY, valor TEXT NULL)' . $eng);
    $run('CREATE TABLE IF NOT EXISTS correo_log (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, fecha DATETIME NOT NULL, destinatarios VARCHAR(500) NOT NULL, asunto VARCHAR(255) NOT NULL,
        ok TINYINT NOT NULL DEFAULT 0, error VARCHAR(500) NULL, motivo VARCHAR(30) NULL)' . $eng);
    // Planeador de mantenimiento
    $run('CREATE TABLE IF NOT EXISTS mantenimientos (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, equipo_id INT UNSIGNED NOT NULL, fecha_programada DATE NOT NULL,
        estado VARCHAR(12) NOT NULL DEFAULT \'Programado\', periodicidad_meses SMALLINT NOT NULL DEFAULT 0, aviso_dias SMALLINT NOT NULL DEFAULT 7,
        tecnico_id INT UNSIGNED NULL, actividades VARCHAR(500) NULL, observaciones TEXT NULL, fecha_realizada DATE NULL,
        programacion_enviada DATETIME NULL, aviso_enviado DATETIME NULL, pendiente_enviado DATETIME NULL,
        creado_por INT UNSIGNED NULL, creado DATETIME NULL, actualizado DATETIME NULL,
        FOREIGN KEY (equipo_id) REFERENCES equipos(id) ON DELETE CASCADE)' . $eng);
    $run('CREATE INDEX idx_mant_fecha ON mantenimientos (estado, fecha_programada)', true);
}
migrar();

// ---------- Utilidades ----------
function e($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function now(): string { return date('Y-m-d H:i:s'); }
function today(): string { return date('Y-m-d'); }
const MONEDAS = ['COP' => ['Peso colombiano (COP)', '$ ', 0], 'USD' => ['Dólar estadounidense (USD)', 'US$ ', 2], 'EUR' => ['Euro (EUR)', '€ ', 2]];
function money($v, string $moneda = 'COP'): string { $m = MONEDAS[$moneda] ?? MONEDAS['COP']; return $m[1] . number_format((float)$v, $m[2], ',', '.'); }
/** Imagen de la firma de un usuario (se sube en «Mi perfil»; uploads/ no es público), o null. */
function usuario_firma(int $uid): ?string { return (glob(UPLOAD_DIR . '/firma_' . $uid . '.{png,jpg}', GLOB_BRACE) ?: [])[0] ?? null; }
function num($v, int $d = 0): string { return number_format((float)$v, $d, ',', '.'); }
function fdate(?string $d, bool $time = false): string
{
    if (!$d) return '—';
    $ts = strtotime($d);
    return $time ? date('d/m/Y H:i', $ts) : date('d/m/Y', $ts);
}
function get(string $k, $def = null) { return isset($_GET[$k]) && $_GET[$k] !== '' ? trim((string)$_GET[$k]) : $def; }
function post(string $k, $def = null) { return isset($_POST[$k]) && $_POST[$k] !== '' ? (is_array($_POST[$k]) ? $_POST[$k] : trim((string)$_POST[$k])) : $def; }
/** Convierte "1.250.000,50" o "1250000.50" o "1,250,000" en float. */
function parse_money($v): float
{
    $v = preg_replace('/[^\d,.\-]/', '', (string)$v);
    if ($v === '' || $v === '-') return 0.0;
    $lastComma = strrpos($v, ',');
    $lastDot = strrpos($v, '.');
    if ($lastComma !== false && ($lastDot === false || $lastComma > $lastDot)) {
        // coma decimal (formato colombiano)
        $v = str_replace('.', '', $v);
        $v = str_replace(',', '.', $v);
    } else {
        $v = str_replace(',', '', $v);
        // varios puntos = separadores de miles
        if (substr_count($v, '.') > 1) $v = str_replace('.', '', $v);
        elseif ($lastDot !== false && strlen($v) - $lastDot - 1 === 3 && $lastComma === false) $v = str_replace('.', '', $v);
    }
    return round((float)$v, 2);
}
function valid_date(?string $d): ?string
{
    if (!$d) return null;
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return ($dt && $dt->format('Y-m-d') === $d) ? $d : null;
}
function url(string $page, array $params = []): string
{
    $params = array_merge(['p' => $page], $params);
    return 'index.php?' . http_build_query($params);
}
function redirect(string $to): void { header('Location: ' . $to); exit; }
function flash(?string $msg = null, string $type = 'success')
{
    if ($msg !== null) { $_SESSION['flash'][] = [$type, $msg]; return null; }
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}
function client_ip(): string { return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45); }

const MESES = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
const MESES_CORTOS = [1 => 'Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
const ROLES = ['admin' => 'Administrador', 'usuario' => 'Usuario', 'empresa' => 'Empresa'];

// ---------- CSRF ----------
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . csrf_token() . '">'; }
function csrf_check(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $t = $_POST['_csrf'] ?? '';
        if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
            http_response_code(419);
            exit('La sesión expiró o la solicitud no es válida. Vuelva atrás y recargue la página.');
        }
    }
}

// ---------- Autenticación y roles ----------
function user(): ?array
{
    static $u = false;
    if ($u !== false) return $u;
    $id = $_SESSION['uid'] ?? null;
    $u = $id ? one('SELECT u.*, e.nombre AS empresa_nombre, r.nombre AS rol_nombre, r.codigo AS rol_codigo, r.alcance AS rol_alcance
        FROM usuarios u LEFT JOIN empresas e ON e.id = u.empresa_id LEFT JOIN roles r ON r.id = u.rol_id
        WHERE u.id = ? AND u.activo = 1', [$id]) : null;
    return $u;
}
/** El rol «Administrador» (de sistema) tiene todos los permisos y no se puede restringir. */
function is_admin(): bool { $u = user(); return $u && ($u['rol_codigo'] ?? $u['rol']) === 'admin'; }
/** Alcance de los datos del usuario: todos, los de su empresa o solo los propios. */
function alcance(): string
{
    $u = user();
    if (!$u) return 'propios';
    if (is_admin()) return 'todos';
    $a = $u['rol_alcance'] ?? ($u['rol'] === 'empresa' ? 'empresa' : 'propios');
    return $a === 'empresa' && !$u['empresa_id'] ? 'propios' : $a;
}
/** Permisos del usuario como conjunto "modulo.accion"; null = todos (administrador). */
function permisos(): ?array
{
    static $p = false;
    if ($p !== false) return $p;
    $u = user();
    if (!$u) return $p = [];
    if (is_admin()) return $p = null;
    $p = [];
    foreach (all('SELECT modulo, accion FROM rol_permisos WHERE rol_id = ?', [(int)$u['rol_id']]) as $r) $p[$r['modulo'] . '.' . $r['accion']] = true;
    return $p;
}
function can(string $modulo, string $accion = 'ver'): bool
{
    $p = permisos();
    return $p === null || isset($p[$modulo . '.' . $accion]);
}
function can_any(string $modulo): bool
{
    $p = permisos();
    if ($p === null) return true;
    foreach ($p as $k => $_) if (str_starts_with($k, $modulo . '.')) return true;
    return false;
}
function require_perm(string $modulo, string $accion = 'ver'): void
{
    if (!can($modulo, $accion)) {
        http_response_code(403);
        render_error('No tiene permiso para acceder a esta sección o realizar esta acción.');
    }
}
function nombre_rol(?array $u = null): string { $u ??= user(); return $u['rol_nombre'] ?? (ROLES[$u['rol'] ?? ''] ?? ''); }
function require_login(): void
{
    if (!user()) { $_SESSION = []; redirect('login.php'); }
    // Expira tras 4 horas de inactividad
    if (isset($_SESSION['last']) && time() - $_SESSION['last'] > 14400) {
        session_destroy();
        redirect('login.php?expirada=1');
    }
    $_SESSION['last'] = time();
}
function render_error(string $msg): void
{
    $title = 'Acceso denegado';
    require APP_DIR . '/layout_top.php';
    echo '<div class="empty-state"><i class="bi bi-shield-lock"></i><h2>' . e($msg) . '</h2><a class="btn btn-primary mt-3" href="index.php">Volver al inicio</a></div>';
    require APP_DIR . '/layout_bottom.php';
    exit;
}
function not_found(): void { http_response_code(404); render_error('El registro solicitado no existe o no tiene acceso a él.'); }

// ---------- Adjuntos ----------
const ADJ_EXT = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'zip'];
const ADJ_MAX = 10 * 1024 * 1024;

/** Guarda los archivos subidos en el campo $field (múltiple). Devuelve número de archivos guardados. */
function save_uploads(string $field, string $entidad, int $entidadId): int
{
    if (empty($_FILES[$field]) || !is_array($_FILES[$field]['name'])) return 0;
    $n = 0;
    foreach ($_FILES[$field]['name'] as $i => $name) {
        if (($_FILES[$field]['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;
        $size = (int)$_FILES[$field]['size'][$i];
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($size > ADJ_MAX || !in_array($ext, ADJ_EXT, true)) {
            flash('El archivo "' . $name . '" no se adjuntó (máx. 10 MB; tipos: ' . implode(', ', ADJ_EXT) . ').', 'warning');
            continue;
        }
        $file = bin2hex(random_bytes(16)) . '.' . $ext;
        if (!move_uploaded_file($_FILES[$field]['tmp_name'][$i], UPLOAD_DIR . '/' . $file)) continue;
        insert('adjuntos', [
            'entidad' => $entidad, 'entidad_id' => $entidadId,
            'nombre_original' => mb_substr(basename($name), 0, 250), 'archivo' => $file,
            'tamano' => $size, 'subido_por' => user()['id'] ?? null, 'creado' => now(),
        ]);
        $n++;
    }
    return $n;
}
function adjuntos(string $entidad, int $id): array
{
    return all('SELECT * FROM adjuntos WHERE entidad = ? AND entidad_id = ? ORDER BY id', [$entidad, $id]);
}
function render_adjuntos(array $list): string
{
    if (!$list) return '';
    $h = '<div class="adjuntos">';
    foreach ($list as $a) {
        $h .= '<a class="adj" href="archivo.php?id=' . (int)$a['id'] . '" target="_blank"><i class="bi bi-paperclip"></i> ' . e($a['nombre_original']) . ' <small>(' . num($a['tamano'] / 1024) . ' KB)</small></a>';
    }
    return $h . '</div>';
}

// ---------- Componentes de vista ----------
function badge(string $text, string $kind = ''): string
{
    $map = [
        'Abierto' => 'info', 'En proceso' => 'primary', 'En espera' => 'warning', 'Resuelto' => 'success', 'Cerrado' => 'secondary',
        'Baja' => 'secondary', 'Media' => 'info', 'Alta' => 'warning', 'Crítica' => 'danger',
        'Activo' => 'success', 'En reparación' => 'warning', 'Bodega' => 'info', 'Dado de baja' => 'secondary',
        'Pagada' => 'success', 'Parcial' => 'info', 'Pendiente' => 'warning', 'Vencida' => 'danger', 'Anulada' => 'secondary',
        'admin' => 'danger', 'usuario' => 'primary', 'empresa' => 'success',
        'Legal' => 'success', 'No legal' => 'danger', 'Libre' => 'secondary', 'Sin registrar' => 'secondary',
        'Bajo' => 'success', 'Medio' => 'warning', 'Alto' => 'danger',
        'Facturado' => 'success', 'Descartado' => 'secondary', 'Finalizado' => 'success',
        'Borrador' => 'secondary', 'Enviada' => 'info', 'Aceptada' => 'success', 'Rechazada' => 'danger',
    ];
    $k = $kind ?: ($map[$text] ?? 'secondary');
    return '<span class="badge-s badge-' . $k . '">' . e(ROLES[$text] ?? $text) . '</span>';
}
function options(array $items, $selected, bool $assoc = true): string
{
    $h = '';
    foreach ($items as $k => $v) {
        $value = $assoc ? $k : $v;
        $h .= '<option value="' . e($value) . '"' . ((string)$value === (string)$selected ? ' selected' : '') . '>' . e($v) . '</option>';
    }
    return $h;
}
function pagination(int $total, int $per, int $page, array $params): string
{
    $pages = (int)ceil($total / $per);
    if ($pages <= 1) return '';
    $h = '<nav class="pager">';
    for ($i = 1; $i <= $pages; $i++) {
        if ($pages > 12 && $i > 2 && $i < $pages - 1 && abs($i - $page) > 2) {
            if (!str_ends_with($h, '…</span>')) $h .= '<span class="dots">…</span>';
            continue;
        }
        $params['pg'] = $i;
        $h .= '<a class="' . ($i === $page ? 'on' : '') . '" href="index.php?' . e(http_build_query($params)) . '">' . $i . '</a>';
    }
    return $h . '</nav>';
}

// ---------- Cartera: estado calculado de factura ----------
function factura_estado(array $f): string
{
    if (!empty($f['anulada'])) return 'Anulada';
    $saldo = (float)$f['total'] - (float)($f['pagado'] ?? 0);
    if ($saldo <= 0.5) return 'Pagada';
    if ($f['fecha_vencimiento'] < today()) return 'Vencida';
    if ((float)($f['pagado'] ?? 0) > 0) return 'Parcial';
    return 'Pendiente';
}

// ---------- Catálogos ----------
const TICKET_CATEGORIAS = ['Sistemas', 'Locativas'];
/** Tipo de mantenimiento y arreglo de cada categoría (la subcategoría es obligatoria al crear o editar un ticket). */
const TICKET_SUBCATEGORIAS = [
    'Sistemas' => ['Hardware', 'Software', 'Red e internet', 'Impresión', 'Correo', 'Accesos y contraseñas', 'Cámaras y seguridad'],
    'Locativas' => [
        'Estibas', 'Escaleras producción', 'Módulo de sopleteo', 'Nomenclatura',
        'Baños y sanitarios (incluyendo gabinete baño, lavamanos)', 'Canal', 'Colectores aguas negras / trampa de grasa', 'Estructura (vigas, columnas)',
        'Invernadero (estructura - malla - tuberías)', 'Paredes', 'Parqueadero (demarcaciones)', 'Piso',
        'Puertas y ventanas (incluyendo casino puertas y ventanas)', 'Tanque séptico', 'Techo (incluyendo techo icopor)', 'Interruptor encendido (solo cambio de tapa o embellecedor externo)',
        'Llave de agua', 'Rejilla', 'Toma corriente (solo inspección visual o reporte, sin intervenir circuitos)', 'Archivador',
        'Cerradura', 'Escritorio', 'Estantería', 'Gabinete baño maría tipo barra',
        'Silla', 'Mantenimiento techos, paredes, columnas bodega 1 y 2 bodegas', 'Mantenimiento techos, paredes, pisos, lámparas, cielo raso área administrativa', 'Mantenimiento techos, paredes, pisos, lámparas, cielo raso área producción',
    ],
];


const TICKET_PRIORIDADES = ['Baja', 'Media', 'Alta', 'Crítica'];
const TICKET_ESTADOS = ['Abierto', 'En proceso', 'En espera', 'Resuelto', 'Cerrado'];
const TICKET_ACTIVOS = ['Abierto', 'En proceso', 'En espera'];
const COMPUTO_TIPOS = ['Servidor', 'Escritorio', 'Portátil', 'Todo en uno'];
const OTROS_TIPOS = ['Monitor', 'Celular', 'Tablet', 'Impresora', 'Escáner', 'Cámara', 'DVR / NVR', 'Router / Switch', 'Access point', 'UPS', 'Teléfono IP', 'Aire acondicionado', 'Otro'];
const AIRE_TIPOS = ['Aire acondicionado'];
const AIRE_TIPO_EQUIPO = ['Split pared (mini split)', 'Split piso techo', 'Cassette', 'Ventana', 'Portátil', 'Multi split', 'Central / chiller', 'Otro'];
const AIRE_TECNOLOGIA = ['Inverter', 'On/Off'];
const AIRE_REFRIGERANTE = ['R410A', 'R32', 'R22', 'R134a', 'R407C', 'R290', 'Otro'];
const AIRE_VOLTAJE = ['110 V', '208-230 V', '220 V', '220 V trifásico', '380-440 V trifásico', 'Otro'];

// ---------- Mantenimiento preventivo ----------
const MANT_ESTADOS = ['Programado', 'Realizado', 'Cancelado'];
const MANT_PERIODOS = [0 => 'Una sola vez', 1 => 'Cada mes', 2 => 'Cada 2 meses', 3 => 'Cada 3 meses (trimestral)', 4 => 'Cada 4 meses', 6 => 'Cada 6 meses (semestral)', 12 => 'Cada año'];
/** Actividades sugeridas al programar, según el tipo de equipo. */
function mant_actividades_base(?string $tipo): string
{
    return match (true) {
        $tipo === 'Aire acondicionado' => 'Limpieza de filtros y serpentines, revisión de presión de gas, drenaje, estado eléctrico y funcionamiento general.',
        es_computo($tipo) => 'Limpieza interna y externa, revisión de discos y temperatura, actualizaciones del sistema, revisión de antivirus y respaldo de información.',
        $tipo === 'Impresora' || $tipo === 'Escáner' => 'Limpieza de rodillos y cabezales, revisión de consumibles y prueba de impresión.',
        $tipo === 'UPS' => 'Revisión de baterías, carga y transferencia, limpieza y prueba de autonomía.',
        default => 'Limpieza, revisión de funcionamiento y estado general del equipo.',
    };
}

// ---------- Módulos y permisos ----------
const ACCIONES = ['ver' => 'Consultar', 'crear' => 'Crear', 'editar' => 'Editar', 'eliminar' => 'Eliminar', 'aprobar' => 'Aprobar', 'administrar' => 'Administrar'];
/** módulo => [nombre, icono, acciones aplicables => descripción de lo que autoriza]. */
const MODULOS = [
    'tickets' => ['Mesa de ayuda', 'life-preserver', [
        'ver' => 'Ver tickets (según el alcance del rol)', 'crear' => 'Crear tickets', 'editar' => 'Editar los datos de un ticket',
        'eliminar' => 'Eliminar tickets', 'aprobar' => 'Marcar tickets como resueltos o cerrarlos', 'administrar' => 'Atender: cambiar estado, asignar, notas internas y recibir avisos del equipo']],
    'computo' => ['Inventario de cómputo', 'pc-display', [
        'ver' => 'Consultar equipos de cómputo', 'crear' => 'Registrar equipos', 'editar' => 'Editar equipos y su hoja de vida', 'eliminar' => 'Eliminar equipos', 'administrar' => 'Importar, exportar y acciones masivas']],
    'inventario' => ['Otros equipos', 'phone', [
        'ver' => 'Consultar otros equipos (incluye aires acondicionados)', 'crear' => 'Registrar equipos', 'editar' => 'Editar equipos y su hoja de vida', 'eliminar' => 'Eliminar equipos', 'administrar' => 'Importar, exportar y acciones masivas']],
    'mantenimiento' => ['Planeador de mantenimiento', 'calendar-check', [
        'ver' => 'Consultar la programación', 'crear' => 'Programar mantenimientos', 'editar' => 'Reprogramar y editar', 'eliminar' => 'Eliminar programaciones',
        'aprobar' => 'Registrar mantenimientos como realizados o cancelarlos', 'administrar' => 'Enviar recordatorios manuales y exportar']],
    'infmant' => ['Informes de mantenimiento publicados', 'file-earmark-check', [
        'ver' => 'Descargar los informes publicados de su empresa y confirmar el recibido (los publica quien aprueba mantenimientos)']],
    'cotizaciones' => ['Cotizaciones', 'file-earmark-text', [
        'ver' => 'Consultar cotizaciones y descargar el PDF', 'crear' => 'Crear y duplicar cotizaciones', 'editar' => 'Editar cotizaciones', 'eliminar' => 'Eliminar cotizaciones',
        'aprobar' => 'Enviar por correo y cambiar el estado (aceptada, rechazada, anulada)', 'administrar' => 'Configurar la cuenta de correo, los datos de la empresa, el logo y el consecutivo']],
    'informes' => ['Informes de servicio', 'clipboard-check', [
        'ver' => 'Consultar informes y descargar el PDF', 'crear' => 'Crear informes', 'editar' => 'Editar informes en borrador', 'eliminar' => 'Eliminar informes',
        'aprobar' => 'Finalizar, reabrir y enviar por correo']],
    'ordenes' => ['Órdenes de servicio', 'tools', [
        'ver' => 'Consultar órdenes y descargar el PDF', 'crear' => 'Crear órdenes de servicio', 'editar' => 'Editar órdenes y registrar el trabajo realizado', 'eliminar' => 'Eliminar órdenes',
        'aprobar' => 'Completar, cancelar, reabrir y enviar por correo']],
    'boveda' => ['Bóveda de claves', 'shield-lock', [
        'ver' => 'Ver las bóvedas a las que tiene acceso y su listado de claves (sin usuarios ni contraseñas); desbloquearlas', 'crear' => 'Guardar claves nuevas', 'editar' => 'Editar claves',
        'eliminar' => 'Eliminar claves', 'aprobar' => 'Ver y copiar usuarios, contraseñas y notas',
        'administrar' => 'Ver todas las bóvedas, crearlas y eliminarlas, dar acceso a los usuarios, cambiar la frase y el código de recuperación y ver el registro de accesos']],
    'porfacturar' => ['Por facturar', 'receipt-cutoff', [
        'ver' => 'Consultar lo pendiente por facturar', 'crear' => 'Registrar pendientes', 'editar' => 'Editar pendientes', 'eliminar' => 'Eliminar pendientes',
        'aprobar' => 'Marcar como facturado, descartar o reabrir']],
    'gastos' => ['Gastos', 'wallet2', ['ver' => 'Consultar gastos', 'crear' => 'Registrar gastos', 'editar' => 'Editar gastos', 'eliminar' => 'Eliminar gastos']],
    'estadisticas' => ['Estadísticas y presupuesto', 'bar-chart-line', ['ver' => 'Consultar estadísticas y presupuesto', 'editar' => 'Definir el presupuesto']],
    'cartera' => ['Cartera', 'receipt', ['ver' => 'Consultar facturas y abonos', 'crear' => 'Crear facturas y registrar abonos', 'editar' => 'Editar facturas', 'eliminar' => 'Eliminar facturas y abonos', 'aprobar' => 'Anular o reactivar facturas', 'administrar' => 'Enviar estados de cuenta por correo a los clientes']],
    'ingresos' => ['Entradas de dinero', 'cash-coin', ['ver' => 'Consultar entradas de dinero']],
    'empresas' => ['Empresas', 'buildings', ['ver' => 'Consultar empresas', 'crear' => 'Crear empresas', 'editar' => 'Editar empresas']],
    'categorias' => ['Categorías de gasto', 'tags', ['ver' => 'Consultar categorías', 'crear' => 'Crear categorías', 'editar' => 'Renombrar y activar', 'eliminar' => 'Eliminar categorías']],
    'usuarios' => ['Usuarios', 'people', ['ver' => 'Consultar usuarios', 'crear' => 'Crear usuarios', 'editar' => 'Editar usuarios y activarlos o desactivarlos']],
    'roles' => ['Roles y permisos', 'shield-check', ['ver' => 'Consultar roles', 'crear' => 'Crear roles', 'editar' => 'Editar permisos de los roles', 'eliminar' => 'Eliminar roles']],
    'config' => ['Correo y notificaciones', 'envelope-at', ['ver' => 'Consultar la configuración', 'administrar' => 'Cambiar la configuración y enviar pruebas']],
];
// ---------- Cotizaciones ----------
const COT_FORMATOS = ['items' => 'Cotización con ítems', 'propuesta' => 'Propuesta (descripción, alcances, oferta y condiciones)'];
const PF_ESTADOS = ['Pendiente', 'Facturado', 'Descartado'];
const COT_ESTADOS = ['Borrador', 'Enviada', 'Aceptada', 'Rechazada', 'Anulada'];
const COT_UNIDADES = ['UND', 'M', 'ML', 'M2', 'KG', 'GLB', 'HORA', 'DIA', 'MES', 'SERV', 'PAQ', 'CAJA', 'ROLLO'];
/** Siguiente número de cotización (único para todos los formatos). */
function cot_siguiente(): int
{
    return max((int)val('SELECT COALESCE(MAX(consecutivo), 0) + 1 FROM cotizaciones'), (int)ajuste('cot_inicio', 1));
}
/** Fecha larga en español: «diciembre 21 de 2022». */
function fecha_larga(string $f): string
{
    $t = strtotime($f);
    return mb_strtolower(MESES[(int)date('n', $t)]) . ' ' . date('j', $t) . ' de ' . date('Y', $t);
}

const ALCANCES =['todos' => 'Todos los registros', 'empresa' => 'Solo los de su empresa', 'propios' => 'Solo los propios (sus tickets y equipos asignados)'];
const EQUIPO_TIPOS = [...COMPUTO_TIPOS, ...OTROS_TIPOS];
const RENOVACION = ['Bajo', 'Medio', 'Alto'];
const LICENCIAS = ['Legal', 'No legal', 'Libre'];
const SOFT_BASE = ['so' => 'Sistema operativo', 'ofimatica' => 'Ofimática', 'antivirus' => 'Antivirus'];
const TIPOS_LICENCIA = ['OEM', 'Retail / caja', 'Volumen', 'Suscripción', 'Gratuita', 'Sin licencia', 'Otra'];
const EQUIPO_ESTADOS = ['Activo', 'En reparación', 'Bodega', 'Dado de baja'];
const METODOS_PAGO = ['Transferencia', 'Efectivo', 'Tarjeta', 'Consignación', 'Cheque', 'Débito automático', 'Otro'];

/** Condición SQL + parámetros para limitar tickets según el rol del usuario actual. */
function ticket_scope(string $alias = 't'): array
{
    $u = user();
    return match (alcance()) {
        'todos' => ['1=1', []],
        'empresa' => ["$alias.empresa_id = ?", [(int)$u['empresa_id']]],
        default => ["$alias.solicitante_id = ?", [(int)$u['id']]],
    };
}
/** Condición SQL + parámetros para limitar equipos según el rol del usuario actual. */
function equipo_scope(string $alias = 'eq'): array
{
    $u = user();
    return match (alcance()) {
        'todos' => ['1=1', []],
        'empresa' => ["$alias.empresa_id = ?", [(int)$u['empresa_id']]],
        default => ["$alias.usuario_id = ?", [(int)$u['id']]],
    };
}
function empresas_list(?string $tipo = null): array
{
    $rows = $tipo ? all('SELECT id, nombre FROM empresas WHERE tipo = ? AND activo = 1 ORDER BY nombre', [$tipo])
                  : all('SELECT id, nombre FROM empresas WHERE activo = 1 ORDER BY tipo DESC, nombre');
    return array_column($rows, 'nombre', 'id');
}

const PREFIJOS = ['Servidor' => 'SRV', 'Escritorio' => 'PC', 'Portátil' => 'LAP', 'Todo en uno' => 'AIO', 'Monitor' => 'MON', 'Celular' => 'CEL', 'Tablet' => 'TAB',
    'Impresora' => 'IMP', 'Escáner' => 'ESC', 'Cámara' => 'CAM', 'DVR / NVR' => 'DVR', 'Router / Switch' => 'RED', 'Access point' => 'AP', 'UPS' => 'UPS', 'Teléfono IP' => 'TEL', 'Aire acondicionado' => 'AAC', 'Otro' => 'EQ'];

function siguiente_codigo(string $tipo): string
{
    $pre = PREFIJOS[$tipo] ?? 'EQ';
    $n = (int)val('SELECT COUNT(*) FROM equipos WHERE codigo LIKE ?', [$pre . '-%']) + 1;
    do { $c = $pre . '-' . str_pad((string)$n++, 4, '0', STR_PAD_LEFT); } while (val('SELECT id FROM equipos WHERE codigo = ?', [$c]));
    return $c;
}
function es_computo(?string $tipo): bool { return in_array($tipo, COMPUTO_TIPOS, true); }

require_once APP_DIR . "/mail.php";
require_once APP_DIR . "/notificaciones.php";

/** Roles disponibles (para listas y formularios). */
function roles_todos(): array
{
    return all('SELECT r.*, (SELECT COUNT(*) FROM usuarios u WHERE u.rol_id = r.id AND u.activo = 1) AS n_usuarios FROM roles r ORDER BY r.sistema DESC, r.id');
}
/** Valor de la columna heredada usuarios.rol según el rol asignado (admin / empresa / usuario). */
function rol_legacy(array $rol): string
{
    return $rol['codigo'] === 'admin' ? 'admin' : ($rol['alcance'] === 'empresa' ? 'empresa' : 'usuario');
}
