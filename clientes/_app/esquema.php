<?php
/** Crea las tablas si no existen. Nada se borra de verdad: los documentos se archivan. */
declare(strict_types=1);
if (!defined('PORTAL')) { http_response_code(403); exit; }

function crear_esquema(PDO $db): void {
    $db->exec(<<<SQL
CREATE TABLE IF NOT EXISTS clientes (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  dni TEXT NOT NULL UNIQUE,
  nombres TEXT NOT NULL,
  celular TEXT NOT NULL,
  email TEXT,
  activo INTEGER NOT NULL DEFAULT 1,
  creado TEXT NOT NULL,
  actualizado TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS tramites (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  codigo TEXT NOT NULL UNIQUE,
  cliente_id INTEGER NOT NULL REFERENCES clientes(id),
  tipo TEXT NOT NULL,
  estado TEXT NOT NULL,
  categoria TEXT,
  marca TEXT,
  vehiculo TEXT,
  serie TEXT,
  motor TEXT,
  placa TEXT,
  nota TEXT,
  archivado INTEGER NOT NULL DEFAULT 0,
  creado TEXT NOT NULL,
  actualizado TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_tramites_cliente ON tramites(cliente_id);
CREATE TABLE IF NOT EXISTS tramite_historial (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  tramite_id INTEGER NOT NULL REFERENCES tramites(id),
  estado TEXT NOT NULL,
  nota TEXT,
  usuario_id INTEGER,
  fecha TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_hist_tramite ON tramite_historial(tramite_id);
CREATE TABLE IF NOT EXISTS documentos (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  tramite_id INTEGER NOT NULL REFERENCES tramites(id),
  cliente_id INTEGER NOT NULL REFERENCES clientes(id),
  tipo TEXT NOT NULL,
  nombre TEXT NOT NULL,
  archivo TEXT NOT NULL UNIQUE,
  sha256 TEXT NOT NULL,
  bytes INTEGER NOT NULL,
  version INTEGER NOT NULL DEFAULT 1,
  vigente INTEGER NOT NULL DEFAULT 1,
  subido_por INTEGER,
  fecha TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_docs_cliente ON documentos(cliente_id);
CREATE TABLE IF NOT EXISTS otp (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  cliente_id INTEGER NOT NULL REFERENCES clientes(id),
  hash TEXT NOT NULL,
  expira INTEGER NOT NULL,
  intentos INTEGER NOT NULL DEFAULT 0,
  usado INTEGER NOT NULL DEFAULT 0,
  ip TEXT,
  creado INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_otp_cliente ON otp(cliente_id);
CREATE TABLE IF NOT EXISTS limites (clave TEXT NOT NULL, ts INTEGER NOT NULL);
CREATE INDEX IF NOT EXISTS ix_limites ON limites(clave, ts);
CREATE TABLE IF NOT EXISTS usuarios (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  usuario TEXT NOT NULL UNIQUE,
  nombre TEXT NOT NULL,
  hash TEXT NOT NULL,
  totp_secreto TEXT NOT NULL,
  totp_activo INTEGER NOT NULL DEFAULT 0,
  totp_ultimo INTEGER NOT NULL DEFAULT 0,
  rol TEXT NOT NULL DEFAULT 'operador',
  activo INTEGER NOT NULL DEFAULT 1,
  fallos INTEGER NOT NULL DEFAULT 0,
  bloqueado_hasta INTEGER NOT NULL DEFAULT 0,
  creado TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS auditoria (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  fecha TEXT NOT NULL,
  actor TEXT NOT NULL,
  accion TEXT NOT NULL,
  detalle TEXT,
  ip TEXT,
  agente TEXT
);
CREATE INDEX IF NOT EXISTS ix_aud_fecha ON auditoria(fecha);
-- La auditoría no se puede editar ni borrar desde la aplicación
CREATE TRIGGER IF NOT EXISTS auditoria_sin_update BEFORE UPDATE ON auditoria BEGIN SELECT RAISE(ABORT, 'auditoria inmutable'); END;
CREATE TRIGGER IF NOT EXISTS auditoria_sin_delete BEFORE DELETE ON auditoria BEGIN SELECT RAISE(ABORT, 'auditoria inmutable'); END;
-- Los documentos nunca se borran: solo se archivan (vigente = 0)
CREATE TRIGGER IF NOT EXISTS documentos_sin_delete BEFORE DELETE ON documentos BEGIN SELECT RAISE(ABORT, 'documentos no se borran'); END;
SQL);
}
