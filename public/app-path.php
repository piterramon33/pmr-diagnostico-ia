<?php
/**
 * Ruta a la carpeta app/ (que vive FUERA de public_html).
 * Path to the app/ folder (which lives OUTSIDE public_html).
 *
 * En el repo:      public/ y app/ son hermanas  → __DIR__ . '/../app'
 * En Hostinger:    public_html/ y pmr-diagnostico/app → __DIR__ . '/../pmr-diagnostico/app'
 * Ajustá esta línea al subir (ver docs/deploy-hostinger.es.md).
 */
return __DIR__ . '/../app';
