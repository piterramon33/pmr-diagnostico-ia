-- Equivalente SQLite de database/schema.sql. Lo usan los tests y, como alternativa a MySQL, producción.
CREATE TABLE IF NOT EXISTS leads (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    created_at TEXT NOT NULL,
    nombre TEXT NOT NULL,
    email TEXT NOT NULL,
    whatsapp TEXT NULL,
    empresa TEXT NULL,
    rubro TEXT NOT NULL,
    rubro_otro TEXT NULL,
    empleados TEXT NOT NULL,
    herramientas TEXT NOT NULL,
    proceso_repetitivo TEXT NOT NULL,
    horas_perdidas TEXT NOT NULL,
    objetivo TEXT NOT NULL,
    presupuesto TEXT NOT NULL,
    canal_contacto TEXT NOT NULL,
    consentimiento_datos INTEGER NOT NULL,
    consentimiento_contacto INTEGER NOT NULL,
    consentimiento_version TEXT NOT NULL,
    consentimiento_at TEXT NOT NULL,
    ip_hash TEXT NOT NULL,
    diagnostico_json TEXT NOT NULL,
    modelo TEXT NOT NULL,
    pdf_token_hash TEXT NOT NULL UNIQUE,
    estado TEXT NOT NULL DEFAULT 'nuevo'
);
CREATE TABLE IF NOT EXISTS rate_limits (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    ip_hash TEXT NOT NULL,
    created_at INTEGER NOT NULL
);
