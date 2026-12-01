<?php

declare(strict_types=1);

namespace Pmr\Diagnostico;

/**
 * Catálogo único de las 8 preguntas del formulario.
 * Lo usan el validador del servidor, el prompt y el frontend (vía api/preguntas.php).
 * No se piden datos sensibles ni financieros de la empresa: solo rangos.
 */
final class Questions
{
    /** @return array<string, array{label: string, type: string, options?: array<string, string>, help?: string}> */
    public static function all(): array
    {
        return [
            'rubro' => [
                'label'   => '¿A qué rubro se dedica la empresa?',
                'type'    => 'select',
                'options' => [
                    'comercio'       => 'Comercio / venta minorista',
                    'gastronomia'    => 'Gastronomía',
                    'alimentos'      => 'Producción de alimentos',
                    'servicios_prof' => 'Servicios profesionales (estudio contable, jurídico, consultoría)',
                    'salud'          => 'Salud y bienestar',
                    'construccion'   => 'Construcción e inmobiliaria',
                    'industria'      => 'Industria / manufactura',
                    'logistica'      => 'Logística y transporte',
                    'educacion'      => 'Educación y capacitación',
                    'tecnologia'     => 'Tecnología',
                    'agro'           => 'Agro',
                    'otro'           => 'Otro',
                ],
            ],
            'empleados' => [
                'label'   => '¿Cuántas personas trabajan en la empresa?',
                'type'    => 'select',
                'options' => [
                    '1_5'     => '1 a 5',
                    '6_20'    => '6 a 20',
                    '21_50'   => '21 a 50',
                    '51_200'  => '51 a 200',
                    'mas_200' => 'Más de 200',
                ],
            ],
            'herramientas' => [
                'label'   => '¿Qué herramientas usan hoy? (podés marcar varias)',
                'type'    => 'multi',
                'options' => [
                    'papel'       => 'Papel / cuaderno',
                    'excel'       => 'Excel o planillas',
                    'whatsapp'    => 'WhatsApp',
                    'email'       => 'Email',
                    'google'      => 'Google Workspace / Drive',
                    'facturacion' => 'Sistema de facturación',
                    'erp'         => 'ERP / sistema de gestión',
                    'crm'         => 'CRM',
                    'tienda'      => 'Tienda online / e-commerce',
                    'ninguna'     => 'Ninguna herramienta digital',
                ],
            ],
            'proceso_repetitivo' => [
                'label' => '¿Cuál es el proceso más repetitivo del día a día?',
                'type'  => 'text',
                'help'  => 'Contalo en una o dos frases. No incluyas datos de clientes, montos ni información confidencial.',
            ],
            'horas_perdidas' => [
                'label'   => '¿Cuántas horas por semana se van en tareas repetitivas?',
                'type'    => 'select',
                'options' => [
                    '0_5'    => 'Menos de 5 horas',
                    '6_10'   => '6 a 10 horas',
                    '11_20'  => '11 a 20 horas',
                    '21_40'  => '21 a 40 horas',
                    'mas_40' => 'Más de 40 horas',
                ],
            ],
            'objetivo' => [
                'label'   => '¿Cuál es el objetivo principal?',
                'type'    => 'select',
                'options' => [
                    'ahorrar_tiempo'   => 'Ahorrar tiempo en tareas manuales',
                    'mejorar_atencion' => 'Responder mejor y más rápido a los clientes',
                    'ordenar_info'     => 'Ordenar la información del negocio',
                    'vender_mas'       => 'Vender más',
                    'reducir_errores'  => 'Reducir errores',
                    'decidir_mejor'    => 'Tomar decisiones con datos',
                ],
            ],
            'presupuesto' => [
                'label'   => '¿Qué presupuesto aproximado tienen para una primera solución? (USD)',
                'type'    => 'select',
                'options' => [
                    'menos_500'   => 'Menos de USD 500',
                    '500_1500'    => 'USD 500 a 1.500',
                    '1500_5000'   => 'USD 1.500 a 5.000',
                    'mas_5000'    => 'Más de USD 5.000',
                    'no_definido' => 'Todavía no lo definimos',
                ],
            ],
            'canal_contacto' => [
                'label'   => '¿Por qué canal preferís que te contactemos?',
                'type'    => 'select',
                'options' => [
                    'email'        => 'Email',
                    'whatsapp'     => 'WhatsApp',
                    'llamada'      => 'Llamada telefónica',
                    'videollamada' => 'Videollamada',
                ],
            ],
        ];
    }

    /** @return string[] */
    public static function optionKeys(string $field): array
    {
        return array_map('strval', array_keys(self::all()[$field]['options'] ?? []));
    }

    public static function label(string $field, string $value): string
    {
        return self::all()[$field]['options'][$value] ?? $value;
    }
}
