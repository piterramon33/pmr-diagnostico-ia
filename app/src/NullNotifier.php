<?php

declare(strict_types=1);

namespace Pmr\Diagnostico;

/** Notificador que no envía nada (mail.enabled = false o tests). Registra las llamadas. */
final class NullNotifier implements Notifier
{
    /** @var list<int> */
    public array $sent = [];
    /** @var list<array<string, mixed>> */
    public array $leads = [];

    public function notifyNewLead(int $leadId, array $lead, array $diagnosis): void
    {
        $this->sent[] = $leadId;
        $this->leads[] = $lead;
    }
}
