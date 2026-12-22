<?php

declare(strict_types=1);

/**
 * FASE 1 - Calendario interno de Registro de Servicios.
 *
 * Este modulo es completamente aislado del resto del Portal.
 * No modifica Solicitud de Venta, Reportes, Dashboard ni Power Automate.
 *
 * Requiere en /home/juanpab1/portal-config/config.php:
 *
 * 'registro_servicios_calendar_enabled' => true,
 * 'registro_servicios_calendar_mailbox' => 'sistemas@juanpablo.com.mx',
 * 'registro_servicios_calendar_id' => 'AAMk...Eventos Capillas...',
 *
 * Y una app DEDICADA en registro_servicios_* con permiso
 * Microsoft Graph > Calendars.ReadWrite > Application.
 */

function rs_calendar_private_config(): array
{
    $configPath = '/home/juanpab1/portal-config/config.php';
    if (!is_file($configPath)) {
        throw new RuntimeException('No se encontro la configuracion privada del Portal.');
    }

    $raw = require $configPath;
    if (!is_array($raw)) {
        throw new RuntimeException('La configuracion privada del Portal no es valida.');
    }

    return [
        // El calendario es parte obligatoria del registro operativo. Si la llave
        // no existe en config.php, se considera habilitado en vez de omitirlo
        // silenciosamente.
        'enabled' => (bool)($raw['registro_servicios_calendar_enabled'] ?? true),
        'mailbox' => trim((string)($raw['registro_servicios_calendar_mailbox'] ?? 'sistemas@juanpablo.com.mx')),
        'calendarId' => trim((string)($raw['registro_servicios_calendar_id'] ?? '')),
        'calendarName' => trim((string)($raw['registro_servicios_calendar_name'] ?? 'Eventos Capillas')),
    ];
}

function rs_calendar_parse_local(string $value): DateTimeImmutable
{
    $value = trim($value);
    if ($value === '') {
        throw new RuntimeException('Falta una fecha/hora requerida para crear el evento.');
    }

    foreach (['Y-m-d\\TH:i:s', 'Y-m-d\\TH:i', 'd/m/Y H:i'] as $format) {
        $dt = DateTimeImmutable::createFromFormat(
            $format,
            $value,
            new DateTimeZone('America/Monterrey')
        );
        if ($dt instanceof DateTimeImmutable) {
            return $dt;
        }
    }

    throw new RuntimeException('Fecha/hora no valida para calendario: ' . $value);
}

function rs_calendar_local_graph_value(string $value): string
{
    return rs_calendar_parse_local($value)->format('Y-m-d\\TH:i:s');
}

function rs_calendar_to_utc(string $value): string
{
    return rs_calendar_parse_local($value)
        ->setTimezone(new DateTimeZone('UTC'))
        ->format('Y-m-d\\TH:i:s');
}

function rs_calendar_date_display(string $value): string
{
    $value = trim($value);
    if ($value === '') return '';

    foreach (['Y-m-d\\TH:i:s', 'Y-m-d\\TH:i', 'd/m/Y H:i', 'Y-m-d'] as $format) {
        $dt = DateTimeImmutable::createFromFormat(
            $format,
            $value,
            new DateTimeZone('America/Monterrey')
        );
        if ($dt instanceof DateTimeImmutable) {
            return $dt->format(str_contains($format, 'H:i') ? 'd-m-Y H:i' : 'd-m-Y');
        }
    }
    return $value;
}

function rs_calendar_escape(string $value): string
{
    return htmlspecialchars(trim($value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** @return array{status:int,json:array<string,mixed>,body:string} */
function rs_calendar_norm(string $value): string
{
    $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', trim($value));
    if (is_string($ascii) && $ascii !== '') $value = $ascii;
    $value = strtolower($value);
    return preg_replace('/[^a-z0-9]+/', '', $value) ?? '';
}

/** @return array{status:int,json:array<string,mixed>,body:string} */
function rs_graph_request(string $method, string $url, string $token, ?array $jsonBody = null): array
{
    $lastError = '';

    for ($attempt = 1; $attempt <= 2; $attempt++) {
        $curl = curl_init($url);
        if ($curl === false) {
            throw new RuntimeException('No fue posible inicializar la conexion con Microsoft Graph.');
        }

        $headers = [
            'Authorization: Bearer ' . $token,
            'Accept: application/json',
            'Content-Type: application/json',
        ];

        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 45,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        if ($jsonBody !== null) {
            curl_setopt(
                $curl,
                CURLOPT_POSTFIELDS,
                (string)json_encode($jsonBody, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            );
        }

        $response = curl_exec($curl);
        $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);

        if ($response === false) {
            $lastError = 'La conexion con Microsoft Graph fallo: ' . $error;
            if ($attempt < 2) {
                usleep(500000);
                continue;
            }
            throw new RuntimeException($lastError);
        }

        $decoded = json_decode((string)$response, true);
        if ($status >= 200 && $status < 300) {
            return [
                'status' => $status,
                'json' => is_array($decoded) ? $decoded : [],
                'body' => (string)$response,
            ];
        }

        $detail = '';
        if (is_array($decoded)) {
            $detail = trim((string)($decoded['error']['message'] ?? ''));
        }
        if ($detail === '') {
            $detail = mb_substr(trim((string)$response), 0, 1500);
        }

        $lastError = 'Microsoft Graph respondio HTTP ' . $status
            . ($detail !== '' ? ': ' . $detail : '.');

        // Reintentar una vez ante errores transitorios de Graph.
        if ($attempt < 2 && ($status === 429 || $status >= 500)) {
            usleep(750000);
            continue;
        }

        throw new RuntimeException($lastError);
    }

    throw new RuntimeException($lastError !== '' ? $lastError : 'Microsoft Graph no respondio.');
}

function rs_calendar_resolve_id(array $config, string $token): string
{
    if (trim((string)($config['calendarId'] ?? '')) !== '') {
        return trim((string)$config['calendarId']);
    }

    $calendarName = trim((string)($config['calendarName'] ?? 'Eventos Capillas'));
    if ($calendarName === '') {
        throw new RuntimeException('Falta configurar el nombre del calendario de Capillas.');
    }

    $url = 'https://graph.microsoft.com/v1.0/users/'
        . rawurlencode((string)$config['mailbox'])
        . '/calendars?$select=id,name&$top=100';

    $data = rs_graph_request('GET', $url, $token)['json'];
    $target = rs_calendar_norm($calendarName);

    foreach (($data['value'] ?? []) as $calendar) {
        if (!is_array($calendar)) continue;
        if (rs_calendar_norm((string)($calendar['name'] ?? '')) !== $target) continue;

        $id = trim((string)($calendar['id'] ?? ''));
        if ($id !== '') return $id;
    }

    throw new RuntimeException('No se encontro el calendario de Capillas "' . $calendarName . '".');
}

/**
 * Crea el evento en "Eventos Capillas".
 *
 * Las horas recibidas del formulario se interpretan SIEMPRE como
 * America/Monterrey. Para Microsoft Graph se conserva la hora local
 * y se etiqueta con la zona de Outlook "Central Standard Time (Mexico)".
 * Asi Outlook conserva tambien la zona horaria original del evento.
 *
 * @return array{enabled:bool,created:bool,eventId?:string,webLink?:string}
 */
function rs_calendar_create_event(array $payload, array $sharePointConfig): array
{
    $calendar = rs_calendar_private_config();
    if (!$calendar['enabled']) {
        return ['enabled' => false, 'created' => false];
    }

    // Cremacion Directa (sin velacion) no ocupa sala ni horario de capillas.
    // Por lo tanto, no debe intentar crear un evento de velacion en Outlook.
    $servicio = trim((string)($payload['servicio'] ?? ''));
    if (rs_calendar_norm($servicio) === 'cremaciondirectasinvelacion') {
        return [
            'enabled' => true,
            'created' => false,
            'skipped' => true,
            'reason' => 'Servicio sin velacion: no requiere evento de capillas.',
        ];
    }

    // El calendario usa SIEMPRE las credenciales dedicadas registro_servicios_*
    // dentro de rs_graph_token(). SharePoint puede seguir usando temporalmente
    // su backend certificado existente sin mezclar credenciales entre modulos.
    if ($calendar['mailbox'] === '') {
        throw new RuntimeException('Falta configurar registro_servicios_calendar_mailbox.');
    }

    $inicio = rs_calendar_local_graph_value((string)($payload['inicio'] ?? ''));
    $termino = rs_calendar_local_graph_value((string)($payload['termino'] ?? ''));

    $subjectParts = array_filter([
        trim((string)($payload['ubicacion'] ?? '')),
        trim((string)($payload['sala'] ?? '')),
        trim((string)($payload['referencia'] ?? '')),
    ], static fn(string $v): bool => $v !== '');
    $subject = implode(', ', $subjectParts);
    if ($subject === '') {
        $subject = 'Evento de Capillas';
    }
    // En Preview, identificar claramente todos los eventos de prueba.
    // En produccion no se agrega el prefijo.
    $isPreview = (bool)($payload['_previewMode'] ?? false);
    if ($isPreview) {
        $subject = '(PRUEBA) ' . $subject;
    }

    $lines = [];
    $lines[] = '<strong>EVENTO:</strong> de ' . rs_calendar_escape(rs_calendar_date_display((string)($payload['inicio'] ?? '')))
        . ' a ' . rs_calendar_escape(rs_calendar_date_display((string)($payload['termino'] ?? '')));
    $lines[] = '<strong>EXEQUIA:</strong> ' . rs_calendar_escape(rs_calendar_date_display((string)($payload['horaExequia'] ?? '')));
    $lines[] = '';
    $lines[] = '<strong>UBICACION:</strong> ' . rs_calendar_escape((string)($payload['ubicacion'] ?? ''));
    $lines[] = '<strong>SALA:</strong> ' . rs_calendar_escape((string)($payload['sala'] ?? ''));
    $lines[] = '<strong>PREVISION/USO INMEDIATO:</strong> ' . rs_calendar_escape((string)($payload['prevision'] ?? ''));
    $lines[] = '<strong>UBICACION DE RESCATE:</strong> ' . rs_calendar_escape((string)($payload['ubicacionRescate'] ?? ''));
    $lines[] = '<strong>MOTIVO DE FALLECIMIENTO:</strong> ' . rs_calendar_escape((string)($payload['motivo'] ?? ''));
    $lines[] = '<strong>SERVICIO:</strong> ' . rs_calendar_escape((string)($payload['servicio'] ?? ''));

    $rescate = array_values(array_filter([
        trim((string)($payload['rescate1'] ?? '')),
        trim((string)($payload['rescate2'] ?? '')),
    ], static fn(string $v): bool => $v !== ''));
    $lines[] = '<strong>PERSONAL DE RESCATE:</strong> ' . rs_calendar_escape(implode(' y ', $rescate));
    $lines[] = '';
    $lines[] = '<strong>TITULAR:</strong> ' . rs_calendar_escape((string)($payload['titular'] ?? ''));
    $lines[] = '<strong>FALLECIDO(A):</strong> ' . rs_calendar_escape((string)($payload['fallecido'] ?? ''));
    $lines[] = '<strong>FECHA DE NACIMIENTO:</strong> ' . rs_calendar_escape(rs_calendar_date_display((string)($payload['fechaNacimiento'] ?? '')));
    $lines[] = '<strong>FECHA DE DEFUNCION:</strong> ' . rs_calendar_escape(rs_calendar_date_display((string)($payload['fechaDefuncion'] ?? '')));
    $lines[] = '<strong>EDAD:</strong> ' . rs_calendar_escape((string)($payload['edad'] ?? ''));
    $lines[] = '';
    $lines[] = '<strong>REFERENCIA:</strong> ' . rs_calendar_escape((string)($payload['referencia'] ?? ''));
    $lines[] = '<strong>NUMERO DE SERVICIO:</strong> ' . rs_calendar_escape((string)($payload['numeroReferencia'] ?? ''));
    $lines[] = '<strong>VENDEDOR:</strong> ' . rs_calendar_escape((string)($payload['personalVenta'] ?? ''));

    $bodyHtml = implode('<br>', $lines);

    $event = [
        'subject' => $subject,
        'body' => [
            'contentType' => 'HTML',
            'content' => $bodyHtml,
        ],
        // Se conserva la hora local y la zona original para que tanto la vista
        // rapida como el editor de Outlook muestren la misma hora.
        'start' => [
            'dateTime' => $inicio,
            'timeZone' => 'Central Standard Time (Mexico)',
        ],
        'end' => [
            'dateTime' => $termino,
            'timeZone' => 'Central Standard Time (Mexico)',
        ],
        'location' => [
            'displayName' => trim((string)($payload['ubicacion'] ?? '')),
        ],
        'showAs' => 'busy',
        'isReminderOn' => true,
        'reminderMinutesBeforeStart' => 30,
        'allowNewTimeProposals' => false,
    ];

    // rs_graph_token usa exclusivamente las credenciales dedicadas
    // registro_servicios_*; el argumento de SharePoint se conserva en la firma
    // por compatibilidad con llamadas existentes.
    $graphToken = rs_graph_token();
    $calendarId = rs_calendar_resolve_id($calendar, $graphToken);
    $url = 'https://graph.microsoft.com/v1.0/users/'
        . rawurlencode($calendar['mailbox'])
        . '/calendars/'
        . rawurlencode($calendarId)
        . '/events';

    $created = rs_graph_request('POST', $url, $graphToken, $event)['json'];

    $result = [
        'enabled' => true,
        'created' => true,
        'eventId' => trim((string)($created['id'] ?? '')),
        'webLink' => trim((string)($created['webLink'] ?? '')),
        'calendarName' => trim((string)($calendar['calendarName'] ?? 'Eventos Capillas')),
        'exequiaCreated' => false,
    ];

    // La exequia es un evento independiente en el mismo calendario.
    // Solo se crea cuando el usuario activo "Lleva exequia" y existe fecha/hora.
    $llevaExequia = (bool)($payload['llevaExequia'] ?? false);
    $horaExequiaRaw = trim((string)($payload['horaExequia'] ?? ''));
    if ($llevaExequia && $horaExequiaRaw !== '') {
        $exequiaStart = rs_calendar_parse_local($horaExequiaRaw);
        $exequiaEnd = $exequiaStart->modify('+1 hour');

        $fallecido = trim((string)($payload['fallecido'] ?? ''));
        $ubicacion = trim((string)($payload['ubicacion'] ?? ''));
        $sala = trim((string)($payload['sala'] ?? ''));

        if (in_array(rs_calendar_norm($ubicacion), ['apodaca','aguafria','capillaaguafria','capillasaguafria','capillasapodaca'], true)) {
            $ubicacion = 'Apodaca';
            $sala = 'Oratorio';
        }

        $exequiaParts = array_values(array_filter([
            $fallecido !== '' ? 'Exequia: ' . $fallecido : 'Exequia',
            $ubicacion,
            $sala,
        ], static fn(string $v): bool => $v !== ''));

        $exequiaSubject = implode(' - ', $exequiaParts);
        if ($isPreview) {
            $exequiaSubject = '(PRUEBA) ' . $exequiaSubject;
        }

        $exequiaEvent = [
            'subject' => $exequiaSubject,
            'body' => [
                'contentType' => 'HTML',
                'content' => $bodyHtml,
            ],
            'start' => [
                'dateTime' => $exequiaStart->format('Y-m-d\\TH:i:s'),
                'timeZone' => 'Central Standard Time (Mexico)',
            ],
            'end' => [
                'dateTime' => $exequiaEnd->format('Y-m-d\\TH:i:s'),
                'timeZone' => 'Central Standard Time (Mexico)',
            ],
            'location' => [
                'displayName' => trim($ubicacion . ($sala !== '' ? ' - ' . $sala : '')),
            ],
            'showAs' => 'busy',
            'isReminderOn' => true,
            'reminderMinutesBeforeStart' => 30,
            'allowNewTimeProposals' => false,
        ];

        $exequiaCreated = rs_graph_request('POST', $url, $graphToken, $exequiaEvent)['json'];
        $result['exequiaCreated'] = true;
        $result['exequiaEventId'] = trim((string)($exequiaCreated['id'] ?? ''));
        $result['exequiaWebLink'] = trim((string)($exequiaCreated['webLink'] ?? ''));
    }

    return $result;
}
