<?php

declare(strict_types=1);

namespace Pmr\Diagnostico;

/** Aviso de lead nuevo. Una falla acá nunca debe romper la respuesta al usuario. */
interface Notifier
{
    /**
     * @param array<string, mixed> $lead datos limpios del formulario
     * @param array<string, mixed> $diagnosis diagnóstico validado
     */
    public function notifyNewLead(int $leadId, array $lead, array $diagnosis): void;
}
