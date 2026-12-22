<?php
declare(strict_types=1);

require_once __DIR__ . '/registro-disponibilidad.php';

function ee_list_url(): string
{
    return "https://meguesajdjp.sharepoint.com/sites/Operaciones/_api/web/lists(guid'de5ed63f-344a-491f-98a3-3409a9502194')";
}

function ee_request(string $url, string $token, array|string|null $payload = null, array $headers = []): array
{
    $ch = curl_init($url);
    if ($ch === false) throw new RuntimeException('No fue posible iniciar la conexión con SharePoint.');
    $base = ['Authorization: Bearer '.$token, 'Accept: application/json;odata=nometadata'];
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER=>true, CURLOPT_CONNECTTIMEOUT=>10, CURLOPT_TIMEOUT=>45,
        CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2, CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_HTTPHEADER=>array_merge($base, $headers),
    ]);
    if ($payload !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, is_string($payload) ? $payload : json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
    $body = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($body === false || $status < 200 || $status >= 300) {
        throw new RuntimeException('SharePoint Eventos Empresariales HTTP '.$status);
    }
    $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($data)) throw new RuntimeException('Respuesta de SharePoint inválida.');
    return $data;
}

function ee_schema(string $token): array
{
    $fields = iterator_to_array(rc_sp_pages(ee_list_url().'/fields?'.http_build_query([
        '$select'=>'InternalName,Title,TypeAsString,Required,ReadOnlyField,Hidden',
        '$top'=>500,
    ], '', '&', PHP_QUERY_RFC3986), $token), false);
    $byName = array_column($fields, null, 'InternalName');
    $required = [
        'Title'=>['Text'], 'TipoEvento'=>['Choice','Text'], 'Ubicacion'=>['Choice','Text'],
        'FechaHoraInicio'=>['DateTime'], 'FechaHoraFin'=>['DateTime'], 'Estatus'=>['Choice','Text'],
        'BloqueaHorario'=>['Boolean'], 'RecursosBloqueados'=>['MultiChoice','Choice','Text'],
        'RequiereLimpieza'=>['Boolean'], 'ModoPrueba'=>['Boolean'],
    ];
    $schema = [];
    foreach ($required as $name=>$types) {
        $field = $byName[$name] ?? null;
        if (!$field || !in_array($field['TypeAsString'], $types, true) || !empty($field['ReadOnlyField'])) {
            throw new RuntimeException('Revisar columna de Eventos Empresariales: '.$name);
        }
        $schema[$name] = $field;
    }
    foreach (['Descripcion','Observaciones','Responsable'] as $name) {
        $field = $byName[$name] ?? null;
        if ($field && empty($field['ReadOnlyField']) && empty($field['Hidden']) &&
            in_array($field['TypeAsString'], ['Text','Note'], true)) $schema[$name] = $field;
    }
    foreach ($schema as $name=>&$field) {
        if (in_array($field['TypeAsString'], ['Choice','MultiChoice'], true)) {
            $detail = ee_request(ee_list_url()."/fields/getbyinternalnameortitle('$name')", $token);
            $choices = $detail['Choices'] ?? [];
            $choices = $choices['results'] ?? $choices;
            $field['Choices'] = array_values(array_filter((array)$choices, 'is_string'));
            if (!$field['Choices']) throw new RuntimeException('Sin opciones configuradas: '.$name);
        }
    }
    unset($field);
    return $schema;
}

function ee_choices(array $schema, string $name): array
{
    $choices = $schema[$name]['Choices'] ?? [];
    if ($name === 'Estatus') {
        $choices = array_values(array_filter($choices, static fn($value) =>
            !rc_excluded(['Estatus'=>$value], ['Estatus'=>'status'])));
        if ($schema[$name]['TypeAsString'] === 'Text') $choices = ['Programado'];
    }
    if ($name === 'RecursosBloqueados') {
        if ($schema[$name]['TypeAsString'] === 'Text') $choices = array_values(rc_resources());
        $choices = array_values(array_filter($choices, static fn($value) => rc_enterprise_resource($value) !== null));
    }
    return $choices;
}

function ee_text(array $input, string $key, int $max = 255): string
{
    $value = $input[$key] ?? '';
    if (!is_string($value)) throw new DomainException('Revisa el valor de '.$key.'.');
    $value = trim($value);
    if (mb_strlen($value, 'UTF-8') > $max) throw new DomainException('El valor de '.$key.' es demasiado largo.');
    return $value;
}

/** Build only validated SharePoint values; no writes are made here. */
function ee_payload(array $input, array $schema): array
{
    $payload = [];
    foreach (['Title','TipoEvento','Ubicacion','Estatus'] as $name) {
        $value = ee_text($input, $name);
        if ($value === '') throw new DomainException('Completa el nombre, tipo, ubicación y estatus del evento.');
        $choices = ee_choices($schema, $name);
        if (($choices || $schema[$name]['TypeAsString'] === 'Choice') && !in_array($value, $choices, true)) {
            throw new DomainException('Selecciona una opción válida de '.$name.'.');
        }
        $payload[$name] = $value;
    }
    $start = rc_dt(ee_text($input, 'FechaHoraInicio'));
    $end = rc_dt(ee_text($input, 'FechaHoraFin'));
    if (!$start || !$end || $end <= $start) {
        throw new DomainException('El término del evento debe ser posterior al inicio.');
    }
    foreach (['FechaHoraInicio'=>$start,'FechaHoraFin'=>$end] as $name=>$date) {
        $payload[$name] = $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
    $blocking = ($input['BloqueaHorario'] ?? '') === '1';
    $selected = $input['RecursosBloqueados'] ?? [];
    if (!is_array($selected)) throw new DomainException('Selecciona los recursos disponibles.');
    $resources = [];
    $keys = [];
    if ($blocking) {
        $allowed = ee_choices($schema, 'RecursosBloqueados');
        foreach ($selected as $choice) {
            if (!is_string($choice) || !in_array($choice, $allowed, true)) {
                throw new DomainException('Selecciona un recurso válido.');
            }
            $key = rc_enterprise_resource($choice);
            if ($key !== null && !in_array($key, $keys, true)) {
                $keys[] = $key;
                $resources[] = $choice;
            }
        }
        if (!$resources) throw new DomainException('Selecciona al menos un recurso para bloquear el horario.');
        if ($schema['RecursosBloqueados']['TypeAsString'] !== 'MultiChoice' && count($resources) !== 1) {
            throw new DomainException('Esta columna permite un solo recurso por evento.');
        }
    }
    $payload['BloqueaHorario'] = $blocking;
    if ($resources) {
        $payload['RecursosBloqueados'] = $schema['RecursosBloqueados']['TypeAsString'] === 'MultiChoice' ? $resources : $resources[0];
    } elseif (!empty($schema['RecursosBloqueados']['Required'])) {
        throw new DomainException('La lista exige un recurso. Solicita a Sistemas que permita eventos informativos sin recurso.');
    }
    $hasRoom = (bool)array_filter($keys, static fn($key)=>str_contains($key, '-sala-'));
    $payload['RequiereLimpieza'] = $blocking && $hasRoom && ($input['RequiereLimpieza'] ?? '') === '1';
    $payload['ModoPrueba'] = false;
    foreach (['Descripcion','Observaciones','Responsable'] as $name) {
        if (!isset($schema[$name])) continue;
        $value = ee_text($input, $name, $schema[$name]['TypeAsString'] === 'Note' ? 4000 : 255);
        if ($value === '' && !empty($schema[$name]['Required'])) throw new DomainException('Completa '.$name.'.');
        if ($value !== '') $payload[$name] = $value;
    }
    return $payload;
}

function ee_create(array $payload, string $token): int
{
    $context = ee_request('https://meguesajdjp.sharepoint.com/sites/Operaciones/_api/contextinfo', $token, '', [
        'Content-Type: application/json;odata=nometadata',
    ]);
    $digest = (string)($context['FormDigestValue'] ?? '');
    if ($digest === '') throw new RuntimeException('SharePoint no devolvió un FormDigest válido.');
    $lock = rc_guard_write('empresa', $payload, 0, $token);
    try {
        // App-only SharePoint REST; use the same token and list as the calendar.
        $created = ee_request(ee_list_url().'/items', $token, $payload, [
            'Content-Type: application/json;odata=nometadata',
            'X-RequestDigest: '.$digest,
        ]);
        $id = (int)($created['Id'] ?? $created['ID'] ?? 0);
        if ($id <= 0) throw new RuntimeException('No se recibió un ID del evento empresarial.');
        return $id;
    } finally {
        if (is_resource($lock)) fclose($lock);
    }
}
