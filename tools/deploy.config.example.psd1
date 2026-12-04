# Copiá este archivo como tools/deploy.config.psd1 (gitignored) y completá con los datos
# de hPanel → Avanzado → Acceso SSH. No va ninguna contraseña: se usa una clave SSH.
@{
    Host         = '123.45.67.89'
    Port         = 65002
    User         = 'u000000000'
    Key          = '%USERPROFILE%\.ssh\pmr_hostinger'
    Domain       = 'tu-dominio.com'
    # Subcarpeta dentro de public_html donde vive la herramienta ('' = raíz del dominio).
    PublicSubdir = 'diagnostico'
}
