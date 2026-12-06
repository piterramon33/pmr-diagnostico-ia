<?php

declare(strict_types=1);

namespace Pmr\Diagnostico;

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * PDF del diagnóstico con branding de PMR-Studio (Dompdf).
 * - Sin recursos remotos ni PHP/JS embebido: solo la plantilla local y, opcional, un logo local.
 * - Todo texto del modelo se escapa con htmlspecialchars en la plantilla.
 */
final class PdfRenderer
{
    /** @param array<string, mixed> $brand sección 'brand' de la config */
    public function __construct(private array $brand, private string $bookingUrl, private string $storageDir)
    {
    }

    /**
     * @param array<string, mixed> $diagnosis diagnóstico validado
     * @param array{nombre: string, empresa: ?string, created_at: string} $meta
     */
    public function html(array $diagnosis, array $meta): string
    {
        $e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $brand = $this->brand + ['name' => 'PMR-Studio', 'tagline' => '', 'primary' => '#1F3A5F', 'accent' => '#E8833A', 'website' => '', 'contact_email' => ''];
        $primary = self::color((string) $brand['primary'], '#1F3A5F');
        $accent = self::color((string) $brand['accent'], '#E8833A');
        $logo = $this->logoDataUri();
        $bookingUrl = '';
        $bookingEmail = '';
        if (filter_var($this->bookingUrl, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $this->bookingUrl)) {
            $bookingUrl = $this->bookingUrl;
        } elseif (preg_match('#^mailto:([^?]+)#i', $this->bookingUrl, $m) && filter_var($m[1], FILTER_VALIDATE_EMAIL)) {
            $bookingUrl = $this->bookingUrl;
            $bookingEmail = $m[1];
        }
        $d = $diagnosis;
        $avisoFijo = DiagnosisService::AVISO_FIJO;

        ob_start();
        require dirname(__DIR__) . '/templates/pdf.php';
        return (string) ob_get_clean();
    }

    /**
     * @param array<string, mixed> $diagnosis
     * @param array{nombre: string, empresa: ?string, created_at: string} $meta
     */
    public function render(array $diagnosis, array $meta): string
    {
        $tmp = $this->storageDir . '/dompdf';
        if (!is_dir($tmp)) {
            @mkdir($tmp, 0775, true);
        }
        $options = new Options([
            'isRemoteEnabled'     => false,
            'isPhpEnabled'        => false,
            'isJavascriptEnabled' => false,
            'chroot'              => [dirname(__DIR__) . '/templates'],
            'tempDir'             => $tmp,
            'fontCache'           => $tmp,
            'defaultFont'         => 'DejaVu Sans',
            'defaultPaperSize'    => 'a4',
        ]);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($this->html($diagnosis, $meta), 'UTF-8');
        $dompdf->render();
        return (string) $dompdf->output();
    }

    private function logoDataUri(): string
    {
        $path = (string) ($this->brand['logo_path'] ?? '');
        if ($path === '') {
            // Logo por defecto de PMR-Studio, junto a la plantilla.
            $path = dirname(__DIR__) . '/templates/logo.png';
        }
        if (!is_file($path) || filesize($path) > 512000) {
            return '';
        }
        $mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            default => '',
        };
        return $mime === '' ? '' : 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($path));
    }

    private static function color(string $c, string $fallback): string
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? $c : $fallback;
    }
}
