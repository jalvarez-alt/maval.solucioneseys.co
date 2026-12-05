-- MAVAL - Esquema de base de datos (MySQL 5.7+ / MariaDB 10.3+)

CREATE TABLE IF NOT EXISTS empresas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(150) NOT NULL,
  nit VARCHAR(30) NULL,
  tipo VARCHAR(10) NOT NULL DEFAULT 'cliente',
  telefono VARCHAR(40) NULL,
  email VARCHAR(150) NULL,
  direccion VARCHAR(200) NULL,
  contacto VARCHAR(120) NULL,
  tk_desde VARCHAR(150) NULL,
  tk_desde_nombre VARCHAR(120) NULL,
  tk_responder VARCHAR(150) NULL,
  tk_host VARCHAR(150) NULL,
  tk_puerto INT NULL,
  tk_seguridad VARCHAR(5) NULL,
  tk_usuario VARCHAR(150) NULL,
  tk_clave VARCHAR(500) NULL,
  notificar_correos VARCHAR(1000) NULL,
  activo TINYINT NOT NULL DEFAULT 1,
  creado DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS usuarios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(120) NOT NULL,
  email VARCHAR(150) NOT NULL,
  password VARCHAR(255) NOT NULL,
  rol VARCHAR(10) NOT NULL DEFAULT 'usuario',
  rol_id INT UNSIGNED NULL,
  empresa_id INT UNSIGNED NULL,
  cargo VARCHAR(100) NULL,
  telefono VARCHAR(40) NULL,
  activo TINYINT NOT NULL DEFAULT 1,
  ultimo_acceso DATETIME NULL,
  creado DATETIME NULL,
  UNIQUE KEY uq_usuarios_email (email),
  FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_intentos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(150) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  fecha DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS equipos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(40) NOT NULL,
  tipo VARCHAR(40) NOT NULL,
  marca VARCHAR(80) NULL,
  modelo VARCHAR(120) NULL,
  serial VARCHAR(120) NULL,
  empresa_id INT UNSIGNED NULL,
  usuario_id INT UNSIGNED NULL,
  responsable VARCHAR(120) NULL,
  cargo VARCHAR(100) NULL,
  correos VARCHAR(500) NULL,
  ubicacion VARCHAR(120) NULL,
  estado VARCHAR(20) NOT NULL DEFAULT 'Activo',
  fecha_compra DATE NULL,
  valor DECIMAL(15,2) NULL,
  garantia_hasta DATE NULL,
  imei VARCHAR(40) NULL,
  linea VARCHAR(40) NULL,
  ip VARCHAR(45) NULL,
  procesador VARCHAR(120) NULL,
  ram VARCHAR(40) NULL,
  disco VARCHAR(80) NULL,
  renovacion VARCHAR(10) NULL,
  btu INT NULL,
  tipo_aire VARCHAR(30) NULL,
  tecnologia VARCHAR(12) NULL,
  refrigerante VARCHAR(12) NULL,
  voltaje VARCHAR(20) NULL,
  serial_exterior VARCHAR(120) NULL,
  especificaciones TEXT NULL,
  notas TEXT NULL,
  creado DATETIME NULL,
  actualizado DATETIME NULL,
  UNIQUE KEY uq_equipos_codigo (codigo),
  FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE SET NULL,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS equipo_software (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  equipo_id INT UNSIGNED NOT NULL,
  categoria VARCHAR(12) NOT NULL,
  nombre VARCHAR(150) NOT NULL,
  version VARCHAR(60) NULL,
  tipo_licencia VARCHAR(40) NULL,
  licencia VARCHAR(10) NOT NULL DEFAULT 'Legal',
  vence DATE NULL,
  FOREIGN KEY (equipo_id) REFERENCES equipos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS equipo_movimientos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  equipo_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NULL,
  descripcion VARCHAR(500) NOT NULL,
  fecha DATETIME NOT NULL,
  FOREIGN KEY (equipo_id) REFERENCES equipos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tickets (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(20) NULL,
  asunto VARCHAR(200) NOT NULL,
  descripcion TEXT NOT NULL,
  categoria VARCHAR(40) NOT NULL,
  subcategoria VARCHAR(60) NULL,
  prioridad VARCHAR(10) NOT NULL DEFAULT 'Media',
  estado VARCHAR(20) NOT NULL DEFAULT 'Abierto',
  solicitante_id INT UNSIGNED NULL,
  empresa_id INT UNSIGNED NULL,
  equipo_id INT UNSIGNED NULL,
  asignado_id INT UNSIGNED NULL,
  creado DATETIME NOT NULL,
  actualizado DATETIME NULL,
  cerrado DATETIME NULL,
  FOREIGN KEY (solicitante_id) REFERENCES usuarios(id) ON DELETE SET NULL,
  FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE SET NULL,
  FOREIGN KEY (equipo_id) REFERENCES equipos(id) ON DELETE SET NULL,
  FOREIGN KEY (asignado_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ticket_comentarios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ticket_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NULL,
  mensaje TEXT NOT NULL,
  interno TINYINT NOT NULL DEFAULT 0,
  creado DATETIME NOT NULL,
  FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS adjuntos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  entidad VARCHAR(20) NOT NULL,
  entidad_id INT UNSIGNED NOT NULL,
  nombre_original VARCHAR(255) NOT NULL,
  archivo VARCHAR(100) NOT NULL,
  tamano INT UNSIGNED NOT NULL DEFAULT 0,
  subido_por INT UNSIGNED NULL,
  creado DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gasto_categorias (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(80) NOT NULL,
  activo TINYINT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gastos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  fecha DATE NOT NULL,
  empresa_id INT UNSIGNED NULL,
  categoria_id INT UNSIGNED NOT NULL,
  proveedor VARCHAR(150) NULL,
  concepto VARCHAR(255) NOT NULL,
  valor DECIMAL(15,2) NOT NULL,
  metodo_pago VARCHAR(40) NULL,
  referencia VARCHAR(80) NULL,
  notas TEXT NULL,
  creado_por INT UNSIGNED NULL,
  creado DATETIME NULL,
  FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE SET NULL,
  FOREIGN KEY (categoria_id) REFERENCES gasto_categorias(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS presupuestos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  anio SMALLINT NOT NULL,
  mes TINYINT NOT NULL,
  categoria_id INT UNSIGNED NOT NULL,
  valor DECIMAL(15,2) NOT NULL DEFAULT 0,
  UNIQUE KEY uq_presupuesto (anio, mes, categoria_id),
  FOREIGN KEY (categoria_id) REFERENCES gasto_categorias(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS facturas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT UNSIGNED NOT NULL,
  numero VARCHAR(40) NOT NULL,
  cliente_nombre VARCHAR(150) NOT NULL,
  cliente_nit VARCHAR(30) NULL,
  fecha_emision DATE NOT NULL,
  fecha_vencimiento DATE NOT NULL,
  concepto VARCHAR(255) NULL,
  subtotal DECIMAL(15,2) NOT NULL DEFAULT 0,
  iva DECIMAL(15,2) NOT NULL DEFAULT 0,
  retenciones DECIMAL(15,2) NOT NULL DEFAULT 0,
  total DECIMAL(15,2) NOT NULL DEFAULT 0,
  anulada TINYINT NOT NULL DEFAULT 0,
  notas TEXT NULL,
  creado_por INT UNSIGNED NULL,
  creado DATETIME NULL,
  UNIQUE KEY uq_factura_numero (empresa_id, numero),
  FOREIGN KEY (empresa_id) REFERENCES empresas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pagos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  factura_id INT UNSIGNED NOT NULL,
  fecha DATE NOT NULL,
  valor DECIMAL(15,2) NOT NULL,
  metodo VARCHAR(40) NULL,
  referencia VARCHAR(80) NULL,
  notas VARCHAR(255) NULL,
  creado_por INT UNSIGNED NULL,
  creado DATETIME NULL,
  FOREIGN KEY (factura_id) REFERENCES facturas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS app_meta (
  clave VARCHAR(40) NOT NULL PRIMARY KEY,
  valor VARCHAR(255) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- v3: roles y permisos (los roles Administrador, Usuario y Empresa los crea la aplicación al iniciar)
CREATE TABLE IF NOT EXISTS roles (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  codigo VARCHAR(10) NULL,
  nombre VARCHAR(60) NOT NULL,
  descripcion VARCHAR(255) NULL,
  alcance VARCHAR(10) NOT NULL DEFAULT 'propios',
  sistema TINYINT NOT NULL DEFAULT 0,
  creado DATETIME NULL,
  UNIQUE KEY uq_roles_nombre (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rol_permisos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  rol_id INT UNSIGNED NOT NULL,
  modulo VARCHAR(30) NOT NULL,
  accion VARCHAR(15) NOT NULL,
  UNIQUE KEY uq_rol_permiso (rol_id, modulo, accion),
  FOREIGN KEY (rol_id) REFERENCES roles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- v3: ajustes (correo, notificaciones) y registro de correos enviados
CREATE TABLE IF NOT EXISTS ajustes (
  clave VARCHAR(40) NOT NULL PRIMARY KEY,
  valor TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS correo_log (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  fecha DATETIME NOT NULL,
  destinatarios VARCHAR(500) NOT NULL,
  asunto VARCHAR(255) NOT NULL,
  ok TINYINT NOT NULL DEFAULT 0,
  error VARCHAR(500) NULL,
  motivo VARCHAR(30) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- v3: planeador de mantenimiento preventivo
CREATE TABLE IF NOT EXISTS mantenimientos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  equipo_id INT UNSIGNED NOT NULL,
  fecha_programada DATE NOT NULL,
  estado VARCHAR(12) NOT NULL DEFAULT 'Programado',
  periodicidad_meses SMALLINT NOT NULL DEFAULT 0,
  aviso_dias SMALLINT NOT NULL DEFAULT 7,
  tecnico_id INT UNSIGNED NULL,
  actividades VARCHAR(500) NULL,
  observaciones TEXT NULL,
  fecha_realizada DATE NULL,
  programacion_enviada DATETIME NULL,
  aviso_enviado DATETIME NULL,
  pendiente_enviado DATETIME NULL,
  creado_por INT UNSIGNED NULL,
  creado DATETIME NULL,
  actualizado DATETIME NULL,
  FOREIGN KEY (equipo_id) REFERENCES equipos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- v4: cotizaciones
CREATE TABLE IF NOT EXISTS cotizaciones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  consecutivo INT UNSIGNED NOT NULL,
  formato VARCHAR(10) NOT NULL DEFAULT 'items',
  fecha DATE NOT NULL,
  ciudad VARCHAR(80) NULL,
  empresa_id INT UNSIGNED NULL,
  cliente_nombre VARCHAR(150) NOT NULL,
  cliente_nit VARCHAR(30) NULL,
  cliente_direccion VARCHAR(200) NULL,
  cliente_telefono VARCHAR(40) NULL,
  cliente_email VARCHAR(150) NULL,
  atencion VARCHAR(120) NULL,
  descripcion TEXT NULL,
  alcances TEXT NULL,
  subtotal DECIMAL(15,2) NOT NULL DEFAULT 0,
  mano_obra DECIMAL(15,2) NOT NULL DEFAULT 0,
  iva_pct DECIMAL(5,2) NOT NULL DEFAULT 0,
  iva DECIMAL(15,2) NOT NULL DEFAULT 0,
  total DECIMAL(15,2) NOT NULL DEFAULT 0,
  sumar_ofertas TINYINT NOT NULL DEFAULT 0,
  texto_final TEXT NULL,
  sumar1 TINYINT NOT NULL DEFAULT 1,
  sumar2 TINYINT NOT NULL DEFAULT 1,
  titulo1 VARCHAR(100) NULL,
  titulo2 VARCHAR(100) NULL,
  mano_obra2 DECIMAL(15,2) NOT NULL DEFAULT 0,
  subtotal2 DECIMAL(15,2) NOT NULL DEFAULT 0,
  iva2 DECIMAL(15,2) NOT NULL DEFAULT 0,
  total2 DECIMAL(15,2) NOT NULL DEFAULT 0,
  validez VARCHAR(100) NULL,
  tiempo_entrega VARCHAR(100) NULL,
  forma_pago VARCHAR(150) NULL,
  notas TEXT NULL,
  estado VARCHAR(10) NOT NULL DEFAULT 'Borrador',
  enviada DATETIME NULL,
  enviada_a VARCHAR(500) NULL,
  creado_por INT UNSIGNED NULL,
  creado DATETIME NULL,
  actualizado DATETIME NULL,
  UNIQUE KEY uq_cot_consecutivo (consecutivo),
  FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cotizacion_items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  cotizacion_id INT UNSIGNED NOT NULL,
  orden SMALLINT NOT NULL DEFAULT 0,
  oferta TINYINT NOT NULL DEFAULT 1,
  referencia VARCHAR(60) NULL,
  descripcion VARCHAR(500) NOT NULL,
  marca VARCHAR(60) NULL,
  unidad VARCHAR(20) NULL,
  cantidad DECIMAL(12,2) NOT NULL DEFAULT 1,
  valor_unitario DECIMAL(15,2) NOT NULL DEFAULT 0,
  valor_total DECIMAL(15,2) NOT NULL DEFAULT 0,
  moneda VARCHAR(3) NOT NULL DEFAULT 'COP',
  FOREIGN KEY (cotizacion_id) REFERENCES cotizaciones(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- v10: pendientes por facturar
CREATE TABLE IF NOT EXISTS por_facturar (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  fecha DATE NOT NULL,
  empresa_id INT UNSIGNED NULL,
  cliente_nombre VARCHAR(150) NOT NULL,
  cliente_nit VARCHAR(30) NULL,
  concepto VARCHAR(255) NOT NULL,
  detalle TEXT NULL,
  valor DECIMAL(15,2) NOT NULL DEFAULT 0,
  referencia VARCHAR(80) NULL,
  cotizacion_id INT UNSIGNED NULL,
  fecha_prevista DATE NULL,
  estado VARCHAR(12) NOT NULL DEFAULT 'Pendiente',
  factura_id INT UNSIGNED NULL,
  factura_numero VARCHAR(40) NULL,
  creado_por INT UNSIGNED NULL,
  creado DATETIME NULL,
  actualizado DATETIME NULL,
  FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE SET NULL,
  FOREIGN KEY (cotizacion_id) REFERENCES cotizaciones(id) ON DELETE SET NULL,
  FOREIGN KEY (factura_id) REFERENCES facturas(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- v9: estados de cuenta enviados a los clientes (gestiones de cobro)
CREATE TABLE IF NOT EXISTS cartera_envios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  fecha DATETIME NOT NULL,
  cliente_clave VARCHAR(160) NOT NULL,
  cliente_nombre VARCHAR(150) NOT NULL,
  cliente_nit VARCHAR(30) NULL,
  empresa_id INT UNSIGNED NULL,
  destinatarios VARCHAR(500) NOT NULL,
  asunto VARCHAR(255) NOT NULL,
  mensaje TEXT NULL,
  facturas TEXT NULL,
  n_facturas INT NOT NULL DEFAULT 0,
  total_saldo DECIMAL(15,2) NOT NULL DEFAULT 0,
  ok TINYINT NOT NULL DEFAULT 0,
  error VARCHAR(500) NULL,
  usuario_id INT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- v11: usuarios que reciben aviso por correo cuando se crea un ticket de la empresa
CREATE TABLE IF NOT EXISTS empresa_notificar (
  empresa_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (empresa_id, usuario_id),
  FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE CASCADE,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- v12: informes de servicio (instalación de cámaras, redes inalámbricas y software)
CREATE TABLE IF NOT EXISTS informes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  consecutivo INT UNSIGNED NOT NULL,
  tipo VARCHAR(12) NOT NULL,
  estado VARCHAR(12) NOT NULL DEFAULT 'Borrador',
  empresa_id INT UNSIGNED NULL,
  cliente_nombre VARCHAR(150) NOT NULL,
  cliente_nit VARCHAR(30) NULL,
  contacto VARCHAR(150) NULL,
  cliente_email VARCHAR(150) NULL,
  sede VARCHAR(200) NULL,
  tecnico_id INT UNSIGNED NULL,
  tecnico_nombre VARCHAR(120) NULL,
  cotizacion_id INT UNSIGNED NULL,
  referencia VARCHAR(80) NULL,
  fecha_inicio DATE NOT NULL,
  fecha_fin DATE NULL,
  resumen TEXT NULL,
  actividades TEXT NULL,
  datos TEXT NULL,
  recomendaciones TEXT NULL,
  firma_nombre VARCHAR(120) NULL,
  firma_cargo VARCHAR(100) NULL,
  enviado DATETIME NULL,
  enviado_a VARCHAR(500) NULL,
  creado_por INT UNSIGNED NULL,
  creado DATETIME NULL,
  actualizado DATETIME NULL,
  UNIQUE KEY uq_informe_consecutivo (consecutivo),
  FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE SET NULL,
  FOREIGN KEY (tecnico_id) REFERENCES usuarios(id) ON DELETE SET NULL,
  FOREIGN KEY (cotizacion_id) REFERENCES cotizaciones(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS informe_filas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  informe_id INT UNSIGNED NOT NULL,
  seccion VARCHAR(12) NOT NULL,
  orden INT NOT NULL DEFAULT 0,
  c1 VARCHAR(250) NULL, c2 VARCHAR(250) NULL, c3 VARCHAR(250) NULL, c4 VARCHAR(250) NULL, c5 VARCHAR(250) NULL, c6 VARCHAR(250) NULL,
  FOREIGN KEY (informe_id) REFERENCES informes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ordenes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  consecutivo INT UNSIGNED NOT NULL,
  estado VARCHAR(12) NOT NULL DEFAULT 'Pendiente',
  tipo VARCHAR(40) NOT NULL,
  prioridad VARCHAR(10) NOT NULL DEFAULT 'Normal',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orden_filas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  orden_id INT UNSIGNED NOT NULL,
  seccion VARCHAR(12) NOT NULL,
  orden INT NOT NULL DEFAULT 0,
  c1 VARCHAR(250) NULL, c2 VARCHAR(250) NULL, c3 VARCHAR(250) NULL, c4 VARCHAR(250) NULL,
  FOREIGN KEY (orden_id) REFERENCES ordenes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bovedas (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS boveda (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  boveda_id INT UNSIGNED NOT NULL,
  titulo VARCHAR(150) NOT NULL,
  tipo VARCHAR(30) NOT NULL DEFAULT 'Otro',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS boveda_acceso (
  boveda_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (boveda_id, usuario_id),
  FOREIGN KEY (boveda_id) REFERENCES bovedas(id) ON DELETE CASCADE,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS boveda_log (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--- v20: informes de mantenimiento publicados
CREATE TABLE IF NOT EXISTS mant_publicados (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
