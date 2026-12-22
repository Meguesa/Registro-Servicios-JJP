<?php
declare(strict_types=1);

require_once rtrim(
    (string)($_SERVER['DOCUMENT_ROOT'] ?? ''),
    '/'
).'/includes/bootstrap.php';

require_once dirname(__DIR__).
    '/includes/registro-disponibilidad.php';

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');

if (!portal_is_authenticated()) { http_response_code(401); exit; }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') { http_response_code(405); exit; }
session_write_close();

try {

    $from = rc_day((string)($_GET['from'] ?? ''));
    $to = rc_day((string)($_GET['to'] ?? ''));

    if (
        !$from ||
        !$to ||
        $from >= $to ||
        $to > $from->modify('+32 days')
    ) {
        http_response_code(400);

        echo json_encode([
            'error' =>
                'Selecciona un rango válido de hasta 32 días.'
        ]);

        exit;
    }

    $data = rc_load($from, $to);

    if (isset($_GET['resumen'])) {

        $services = [];
        $company = [];

        foreach ($data['events'] as $event) {

            if ($event['end'] <= rc_iso($from)) {
                continue;
            }

            $record = (string)($event['record'] ?? '');
            $resource = (string)($event['resource'] ?? '');
            $status = (string)($event['status'] ?? '');
            $kind = rc_norm($event['kind'] ?? '');
            $type = rc_norm($event['type'] ?? '');

            // Eventos empresariales.
            if (str_starts_with($record, 'empresa:')) {

                $company[$record] = true;
                continue;
            }

            // Las exequias forman parte del servicio principal.
            if ($kind === 'exequias') {
                continue;
            }

            // No contabilizar cremaciones posteriores a velación.
            if (
                $resource === 'crematorio'
                && !in_array($type, [
                    'cremacion directa (con velacion)',
                    'cremacion directa (sin velacion)'
                ], true)
            ) {
                continue;
            }

            // Contabilizar reservaciones de Parque
            // independientemente de la velación.
            if (
                $resource === 'parque-inhumacion'
                && $status === 'reservado'
            ) {

                $idCapillas = (int)(
                    $event['idServicioCapillas'] ?? 0
                );

                if ($idCapillas > 0) {
                    $services[
                        'parque-reserva:'.$idCapillas
                    ] = true;
                }

                continue;
            }

            // Contabilizar servicios normales y confirmados.
            if ($record !== '') {
                $services[$record] = true;
            }
        }

        $data = [
            'servicios' => count($services),
            'empresariales' => count($company)
        ];
    }

    echo json_encode(
        $data,
        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
    );

} catch (Throwable $e) {

    error_log(
        'Calendario operativo: '.$e->getMessage()
    );

    http_response_code(503);

    echo json_encode([
        'error' =>
            'No se pudo verificar la disponibilidad en SharePoint. No considerar horarios como disponibles.'
    ], JSON_UNESCAPED_UNICODE);
}
