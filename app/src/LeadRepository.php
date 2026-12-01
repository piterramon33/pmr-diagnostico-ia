<?php

declare(strict_types=1);

namespace Pmr\Diagnostico;

/**
 * Guarda los leads con su consentimiento y el diagnóstico validado.
 * El PDF se pide con un token aleatorio; en la base solo se guarda su hash.
 */
final class LeadRepository
{
    public function __construct(private \PDO $pdo)
    {
    }

    /**
     * @param array<string, mixed> $data datos limpios de InputValidator (con consentimientos en true)
     * @param array<string, mixed> $diagnosis diagnóstico ya validado
     */
    public function save(array $data, array $diagnosis, string $model, string $ipHash, string $consentVersion, string $tokenHash): int
    {
        if (($data['consentimiento_datos'] ?? false) !== true || ($data['consentimiento_contacto'] ?? false) !== true) {
            throw new \LogicException('No se guarda un lead sin consentimiento explícito.');
        }
        $now = date('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare('INSERT INTO leads (
                created_at, nombre, email, whatsapp, empresa,
                rubro, rubro_otro, empleados, herramientas, proceso_repetitivo,
                horas_perdidas, objetivo, presupuesto, canal_contacto,
                consentimiento_datos, consentimiento_contacto, consentimiento_version, consentimiento_at,
                ip_hash, diagnostico_json, modelo, pdf_token_hash, estado
            ) VALUES (
                :created_at, :nombre, :email, :whatsapp, :empresa,
                :rubro, :rubro_otro, :empleados, :herramientas, :proceso,
                :horas, :objetivo, :presupuesto, :canal,
                1, 1, :cversion, :cat,
                :ip, :diag, :modelo, :token, \'nuevo\'
            )');
        $stmt->execute([
            ':created_at'  => $now,
            ':nombre'      => $data['nombre'],
            ':email'       => $data['email'],
            ':whatsapp'    => $data['whatsapp'],
            ':empresa'     => $data['empresa'],
            ':rubro'       => $data['rubro'],
            ':rubro_otro'  => $data['rubro_otro'],
            ':empleados'   => $data['empleados'],
            ':herramientas' => implode(',', $data['herramientas']),
            ':proceso'     => $data['proceso_repetitivo'],
            ':horas'       => $data['horas_perdidas'],
            ':objetivo'    => $data['objetivo'],
            ':presupuesto' => $data['presupuesto'],
            ':canal'       => $data['canal_contacto'],
            ':cversion'    => $consentVersion,
            ':cat'         => $now,
            ':ip'          => $ipHash,
            ':diag'        => json_encode($diagnosis, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ':modelo'      => $model,
            ':token'       => $tokenHash,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return null|array{nombre: string, empresa: ?string, created_at: string, diagnostico: array<string, mixed>} */
    public function findByTokenHash(string $tokenHash, int $ttlDays): ?array
    {
        $stmt = $this->pdo->prepare('SELECT nombre, empresa, created_at, diagnostico_json
            FROM leads WHERE pdf_token_hash = :t AND created_at >= :min LIMIT 1');
        $stmt->execute([':t' => $tokenHash, ':min' => date('Y-m-d H:i:s', time() - $ttlDays * 86400)]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        return [
            'nombre'      => (string) $row['nombre'],
            'empresa'     => $row['empresa'] !== null ? (string) $row['empresa'] : null,
            'created_at'  => (string) $row['created_at'],
            'diagnostico' => json_decode((string) $row['diagnostico_json'], true, 12, JSON_THROW_ON_ERROR),
        ];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }
}
