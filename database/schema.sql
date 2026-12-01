-- Esquema MySQL / MariaDB (Hostinger). Ejecutar una vez desde phpMyAdmin.
-- MySQL / MariaDB schema. Run once (e.g. from phpMyAdmin).

CREATE TABLE IF NOT EXISTS leads (
    id                      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    created_at              DATETIME     NOT NULL,
    -- Contacto
    nombre                  VARCHAR(80)  NOT NULL,
    email                   VARCHAR(160) NOT NULL,
    whatsapp                VARCHAR(20)  NULL,
    empresa                 VARCHAR(100) NULL,
    -- Respuestas del formulario (solo rangos y opciones; sin datos financieros)
    rubro                   VARCHAR(30)  NOT NULL,
    rubro_otro              VARCHAR(60)  NULL,
    empleados               VARCHAR(10)  NOT NULL,
    herramientas            VARCHAR(200) NOT NULL,
    proceso_repetitivo      VARCHAR(400) NOT NULL,
    horas_perdidas          VARCHAR(10)  NOT NULL,
    objetivo                VARCHAR(30)  NOT NULL,
    presupuesto             VARCHAR(20)  NOT NULL,
    canal_contacto          VARCHAR(20)  NOT NULL,
    -- Consentimiento (Ley 25.326)
    consentimiento_datos    TINYINT(1)   NOT NULL,
    consentimiento_contacto TINYINT(1)   NOT NULL,
    consentimiento_version  VARCHAR(20)  NOT NULL,
    consentimiento_at       DATETIME     NOT NULL,
    -- Técnicos
    ip_hash                 CHAR(64)     NOT NULL,
    diagnostico_json        MEDIUMTEXT   NOT NULL,
    modelo                  VARCHAR(60)  NOT NULL,
    pdf_token_hash          CHAR(64)     NOT NULL,
    estado                  VARCHAR(20)  NOT NULL DEFAULT 'nuevo',
    PRIMARY KEY (id),
    UNIQUE KEY uq_leads_pdf_token (pdf_token_hash),
    KEY idx_leads_created (created_at),
    KEY idx_leads_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rate_limits (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ip_hash    CHAR(64)        NOT NULL,
    created_at INT UNSIGNED    NOT NULL,
    PRIMARY KEY (id),
    KEY idx_rate_ip_time (ip_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
