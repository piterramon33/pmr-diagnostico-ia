<?php
/**
 * Plantilla de configuración.
 *
 * 1. Copiá este archivo como config/config.php
 * 2. Completá los valores reales.
 * 3. config/config.php NUNCA va al repo ni dentro de public_html.
 *
 * Config template. Copy to config/config.php and fill in real values.
 * config/config.php must never be committed nor placed inside public_html.
 */

return [
    'app' => [
        // 'production' | 'development'. En production el modo mock del LLM está prohibido.
        'env'             => 'production',
        'base_url'        => 'https://tu-dominio.com',
        // Sal para el hash de las IP (no se guarda la IP en claro). Cadena larga y aleatoria.
        'ip_salt'         => 'CAMBIAR-por-una-cadena-aleatoria-de-al-menos-32-caracteres',
        // Versión del texto de consentimiento que se muestra en el formulario (se guarda con cada lead).
        'consent_version' => '2026-12-01',
        // Link del botón "Agendar reunión" (Calendly, Google Calendar, WhatsApp, etc.).
        'booking_url'     => 'https://calendly.com/tu-usuario/diagnostico',
        // Días durante los que se puede volver a descargar el PDF con su enlace.
        'pdf_ttl_days'    => 30,
        // Tamaño máximo del cuerpo del POST, en bytes.
        'max_body_bytes'  => 16384,
        // true SOLO si el sitio está detrás del proxy de Cloudflare (usa CF-Connecting-IP para el límite por IP).
        'trust_cf_connecting_ip' => false,
    ],

    'llm' => [
        // 'anthropic' | 'mock' ('mock' solo se permite con env = development).
        'provider'        => 'anthropic',
        'api_key'         => '',
        'model'           => 'claude-haiku-5-5',
        // Timeout de la llamada al modelo. Dejar margen bajo el max_execution_time del hosting (suele ser 30 s).
        'timeout_seconds' => 20,
        'max_tokens'      => 8000,
        // Esfuerzo de razonamiento: 'low' es rápido y alcanza para este JSON. Subir a 'medium' si la calidad no convence.
        'effort'          => 'low',
        // Reintentos si la respuesta no cumple el esquema (no se reintenta ante timeout).
        'schema_retries'  => 1,
    ],

    'db' => [
        // MySQL (recomendado). Alternativa sin servidor de base: 'dsn' => 'sqlite'
        // (archivo storage/diagnostico.sqlite, fuera de public_html). Las tablas se crean solas.
        'dsn'      => 'mysql:host=localhost;dbname=NOMBRE_BASE;charset=utf8mb4',
        'user'     => '',
        'password' => '',
    ],

    'turnstile' => [
        'site_key'        => '',
        'secret_key'      => '',
        'timeout_seconds' => 5,
    ],

    'rate_limit' => [
        'per_hour' => 5,
        'per_day'  => 20,
        // Envíos sin captcha, solo para cuando Turnstile no carga en el navegador del visitante.
        // Topes por día: por IP y para todo el sitio. unverified_per_day = 0 exige siempre el captcha.
        'unverified_per_ip'  => 2,
        'unverified_per_day' => 20,
    ],

    'mail' => [
        'enabled'         => true,
        'host'            => 'smtp.hostinger.com',
        'port'            => 465,
        'encryption'      => 'ssl', // 'ssl' (465) | 'tls' (587)
        'username'        => '',
        'password'        => '',
        'from_email'      => '',
        'from_name'       => 'PMR-Studio · Diagnóstico IA',
        // Casilla que recibe el aviso de cada lead nuevo.
        'notify_to'       => '',
        'timeout_seconds' => 10,
    ],

    'brand' => [
        'name'          => 'PMR-Studio',
        'tagline'       => 'Software a medida para pymes',
        'primary'       => '#1F3A5F',
        'accent'        => '#E8833A',
        // Ruta absoluta a un PNG/JPG local para el PDF (opcional). Vacío = logo de texto.
        'logo_path'     => '',
        'website'       => 'https://tu-dominio.com',
        'contact_email' => '',
    ],
];
