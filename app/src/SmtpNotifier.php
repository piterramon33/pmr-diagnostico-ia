<?php

declare(strict_types=1);

namespace Pmr\Diagnostico;

use PHPMailer\PHPMailer\PHPMailer;

/**
 * Aviso de lead nuevo por SMTP (PHPMailer). Email en texto plano: no hay HTML
 * que escapar ni contenido del modelo interpretado por el cliente de correo.
 */
final class SmtpNotifier implements Notifier
{
    /** @param array<string, mixed> $mail sección 'mail' de la config */
    public function __construct(private array $mail, private string $baseUrl)
    {
    }

    public function notifyNewLead(int $leadId, array $lead, array $diagnosis): void
    {
        $m = new PHPMailer(true);
        $m->isSMTP();
        $m->Host       = (string) $this->mail['host'];
        $m->Port       = (int) $this->mail['port'];
        $m->SMTPAuth   = true;
        $m->Username   = (string) $this->mail['username'];
        $m->Password   = (string) $this->mail['password'];
        $m->SMTPSecure = ($this->mail['encryption'] ?? 'ssl') === 'tls' ? PHPMailer::ENCRYPTION_STARTTLS : PHPMailer::ENCRYPTION_SMTPS;
        $m->Timeout    = (int) ($this->mail['timeout_seconds'] ?? 10);
        $m->CharSet    = PHPMailer::CHARSET_UTF8;

        $m->setFrom((string) $this->mail['from_email'], (string) $this->mail['from_name']);
        $m->addAddress((string) $this->mail['notify_to']);
        $m->addReplyTo((string) $lead['email'], (string) $lead['nombre']);

        $m->isHTML(false);
        $m->Subject = self::subject($lead);
        $m->Body = self::body($leadId, $lead, $diagnosis);
        $m->send();
    }

    /** @param array<string, mixed> $lead */
    public static function subject(array $lead): string
    {
        return (!empty($lead['sin_verificar']) ? '[SIN VERIFICAR] ' : '')
            . 'Nuevo lead – Diagnóstico IA: ' . ($lead['empresa'] ?: $lead['nombre']);
    }

    /**
     * @param array<string, mixed> $lead
     * @param array<string, mixed> $diagnosis
     */
    public static function body(int $leadId, array $lead, array $diagnosis): string
    {
        $herr = implode(', ', array_map(fn ($t) => Questions::label('herramientas', $t), $lead['herramientas']));
        $rubro = Questions::label('rubro', $lead['rubro']) . ($lead['rubro_otro'] ? ' (' . $lead['rubro_otro'] . ')' : '');
        $l = [];
        foreach (['canal_contacto', 'empleados', 'horas_perdidas', 'objetivo', 'presupuesto'] as $f) {
            $l[$f] = Questions::label($f, (string) $lead[$f]);
        }
        $ops = implode("\n", array_map(
            fn ($o) => '  - ' . $o['titulo'] . ' [impacto ' . $o['impacto'] . ', esfuerzo ' . $o['esfuerzo'] . ', ' . $o['delegacion'] . ']',
            $diagnosis['oportunidades']
        ));

        $verif = !empty($lead['sin_verificar'])
            ? 'NO completada (no cargó en el navegador). Puede ser un cliente real o un bot: revisá los datos.'
            : 'completada';

        return <<<TXT
Lead #{$leadId}
Verificación anti-spam: {$verif}

CONTACTO
Nombre:   {$lead['nombre']}
Empresa:  {$lead['empresa']}
Email:    {$lead['email']}
Teléfono: {$lead['whatsapp']}
Canal preferido: {$l['canal_contacto']}
Consentimiento datos y contacto: sí

EMPRESA
Rubro:        {$rubro}
Personas:     {$l['empleados']}
Herramientas: {$herr}
Proceso repetitivo: {$lead['proceso_repetitivo']}
Horas/semana: {$l['horas_perdidas']}
Objetivo:     {$l['objetivo']}
Presupuesto:  {$l['presupuesto']}

DIAGNÓSTICO PRELIMINAR
Nivel: {$diagnosis['nivel_madurez']['nivel']} – {$diagnosis['nivel_madurez']['etiqueta']}
Oportunidades:
{$ops}
Próximo paso: {$diagnosis['proximo_paso']['titulo']}

TXT;
    }
}
