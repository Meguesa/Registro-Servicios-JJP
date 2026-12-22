<?php
declare(strict_types=1);

require_once __DIR__ . '/registro-sharepoint.php';

function rc_tz(): DateTimeZone { return new DateTimeZone('America/Monterrey'); }
function rc_norm($value): string {
    if (!is_scalar($value)) return '';
    return trim(preg_replace('/\s+/', ' ', strtr(mb_strtolower((string)$value, 'UTF-8'),
        ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n'])) ?? '');
}
function rc_dt($value): ?DateTimeImmutable {
    if (!is_string($value) || trim($value)==='') return null;
    foreach (['!Y-m-d\TH:i:sP','!Y-m-d\TH:i:s.uP','!Y-m-d\TH:i:s\Z','!Y-m-d\TH:i:s.u\Z','!Y-m-d\TH:i:s','!Y-m-d\TH:i','!Y-m-d H:i','!d/m/Y H:i'] as $fmt) {
        $zone = str_contains($fmt, '\\Z') ? new DateTimeZone('UTC') : rc_tz();
        $dt=DateTimeImmutable::createFromFormat($fmt, $value, $zone);
        $errors=DateTimeImmutable::getLastErrors();
        if ($dt && ($errors===false || (!$errors['warning_count'] && !$errors['error_count']))) return $dt->setTimezone(rc_tz());
    }
    return null;
}
function rc_day(string $value): ?DateTimeImmutable {
    $dt=DateTimeImmutable::createFromFormat('!Y-m-d', $value, rc_tz());
    return $dt && $dt->format('Y-m-d')===$value ? $dt : null;
}
function rc_iso(DateTimeImmutable $dt): string { return $dt->format('Y-m-d\TH:i:s'); }
function rc_overlap(DateTimeImmutable $a, DateTimeImmutable $b, DateTimeImmutable $c, DateTimeImmutable $d): bool {
    return $a < $d && $c < $b;
}
function rc_resources(): array {
    $out=[];
    foreach (['Churubusco','Apodaca'] as $location) {
        foreach (['Sala 1','Sala 2','Sala 3'] as $room) $out[rc_norm($location).'-'.str_replace(' ','-',rc_norm($room))]=$location.' · '.$room;
    }
    return $out+['apodaca-oratorio'=>'Apodaca · Oratorio','crematorio'=>'Crematorio','parque-inhumacion'=>'Parque · Inhumaciones','parque-cenizas'=>'Parque · Depósitos y resguardos de cenizas'];
}
function rc_room($location,$room): ?string {
    $loc=rc_norm($location); $r=rc_norm($room);
    if (in_array($loc,['agua fria','capilla agua fria','capillas agua fria','capillas apodaca'],true)) $loc='apodaca';
    if (in_array($loc,['capilla churubusco','capillas churubusco'],true)) $loc='churubusco';
    if (!in_array($loc,['apodaca','churubusco'],true)) return null;
    $key=$loc.'-'.str_replace(' ','-',$r);
    return isset(rc_resources()[$key]) ? $key : null;
}
function rc_park_resource($type): ?string {
    switch(rc_norm($type)){
        case 'inhumacion': return 'parque-inhumacion';
        case 'deposito de cenizas': case 'deposito cenizas': case 'resguardo de cenizas': case 'resguardo cenizas': case 'resguardo urna': return 'parque-cenizas';
        default:return null;
    }
}
function rc_is_cremation($type): bool {
    return in_array(rc_norm($type),['cremacion','cremacion directa (con velacion)','cremacion directa (sin velacion)'],true);
}

function rc_cancel_fields(array $fields): array {
    $out=[];
    foreach ($fields as $f) {
        $name=$f['InternalName']??'';
        $title=rc_norm($f['Title']??'');
        $type=$f['TypeAsString']??'';
        if (!preg_match('/^[A-Za-z0-9_]+$/D',$name)) continue;
        if (in_array($title,['estatus','estado','estatus servicio','estado servicio','estatus del servicio','estado del servicio'],true)
            && in_array($type,['Choice','Text'],true)) $out[$name]='status';
        if (in_array($title,['cancelado','servicio cancelado','cancelada'],true) && $type==='Boolean') $out[$name]='bool';
    }
    return $out;
}
function rc_excluded(array $row,array $cancelFields=[]): bool {
    if (in_array(rc_norm($row['ModoPrueba']??''),['1','true','si','yes'],true) || ($row['ModoPrueba']??false)===true) return true;
    foreach ($cancelFields as $key=>$kind) {
        $v=rc_norm($row[$key]??'');
        if ($kind==='bool' && in_array($v,['1','true','si','yes'],true)) return true;
        if ($kind==='status' && in_array($v,['cancelado','cancelada','cancelacion','anulado','anulada','borrador','draft','prueba','test'],true)) return true;
    }
    return false;
}
/** Build only informational agenda items and actual resource intervals. No family data. */
function rc_normalize(array $row,string $area,array $cancelFields,DateTimeImmutable $from,DateTimeImmutable $to): array {
    if (rc_excluded($row,$cancelFields)) return ['events'=>[],'issues'=>[]];
    $events=[]; $issues=[];
    $id=$area.':'.(string)($row['Id']??'');
    $ref=trim((string)($row[$area==='capillas'?'field_1':'Numero_x0020_de_x0020_Contrato']??''));
    $type=trim((string)($row[$area==='capillas'?'field_32':'TipodeServicio']??''));
    $location=$area==='capillas'?trim((string)($row['field_39']??'')):'Parque';
    $add=function(string $kind,?string $key,?DateTimeImmutable $start,?DateTimeImmutable $end,int $buffer=0) use (&$events,&$issues,$from,$to,$id,$ref,$type,$location) {
        if (!$start || !$end || $end <= $start) {
            if (($key!==null || $kind==='Sala sin identificar') && (!$start || $start < $to) && (!$end || $end >= $from)) $issues[]=['id'=>$id,'resource'=>$key,'reason'=>'Horario incompleto o recurso sin identificar'];
            return;
        }
        $blocked=$end->modify("+$buffer minutes");
        if (!rc_overlap($start,$blocked,$from,$to)) return;
        $events[]=['id'=>$id.'-'.$kind,'record'=>$id,'reference'=>$ref,'type'=>$type,'location'=>$location,'kind'=>$kind,
            'resource'=>$key,'start'=>rc_iso($start),'end'=>rc_iso($end),'blockedUntil'=>rc_iso($blocked)];
        if ($kind==='Sala sin identificar') $issues[]=['id'=>$id,'resource'=>null,'reason'=>'Sala sin identificar'];
    };

    if ($area === 'parque') {

        $start = rc_dt(
            $row['FechaHoraInicio'] ?? null
        );

        $resource = rc_park_resource($type);

        $registeredEnd = rc_dt(
            $row['FechaHoraFin'] ?? null
        );

        $end = $registeredEnd;

        if (
            $resource !== null &&
            $start !== null &&
            $registeredEnd !== null &&
            $registeredEnd > $start
        ) {
            $minimumEnd = $start->modify('+60 minutes');

            $end = $registeredEnd > $minimumEnd
                ? $registeredEnd
                : $minimumEnd;
        }

        $add(
            $type ?: 'Evento Parque',
            $resource,
            $start,
            $end
        );

        foreach ($events as &$event) {

            $event['status'] = 'confirmado';

            $event['idServicioCapillas'] =
                $resource === 'parque-inhumacion'
                    ? (int)($row['IdServicioCapillas'] ?? 0)
                    : 0;
        }

        unset($event);

    } else {
        $start=rc_dt($row['field_36']??null); $end=rc_dt($row['field_37']??null);
        $room=rc_room($location,$row['field_40']??'');
        $direct=rc_norm($type)==='cremacion directa (sin velacion)';
        $isCapilla=in_array(rc_norm($location),['apodaca','agua fria','capilla agua fria','capillas agua fria','capillas apodaca','churubusco','capilla churubusco','capillas churubusco'],true);
        if (!$direct && $isCapilla) $add($room?'Velación / uso de sala':'Sala sin identificar',$room,$start,$end,60);
        elseif (!$direct && ($start || $end)) $add('Evento Capillas',null,$start,$end);
        $cremStart=rc_dt($row['FechayHoraInicioCrematorio']??null);
        // Capillas no gestiona la agenda del crematorio. No bloquear ni generar
        // incidencias por fechas de cremación ausentes; conservar únicamente
        // las cremaciones directas con hora conocida como eventos informativos.
        if ($cremStart && in_array(rc_norm($type),['cremacion directa (con velacion)','cremacion directa (sin velacion)'],true)) {
            $add('Cremación directa · informativa',null,$cremStart,$cremStart->modify('+120 minutes'));
            foreach ($events as &$event) {
                if ($event['kind']==='Cremación directa · informativa') $event['location']='Crematorio';
            }
            unset($event);
        }
        $ex=rc_dt($row['field_44']??null);
        if ($ex && !$direct && (!array_key_exists('Misa', $row) || $row['Misa'] === null || filter_var($row['Misa'], FILTER_VALIDATE_BOOLEAN))) {
            $site = rc_room($location, 'Sala 1');
            $resource = $site === 'apodaca-sala-1' ? 'apodaca-oratorio' : $room;
            $add('Exequias', $resource, $ex, $ex->modify('+60 minutes'));
        }
        if (rc_norm($type)==='inhumacion' && in_array(rc_norm($row['field_52']??''),['jardines de juan pablo','inhumacion jardines de juan pablo'],true) && ($inh=rc_dt($row['FechayHoraInhumaci_x00f3_n']??null))) {
            $add('Inhumación desde Capillas','parque-inhumacion',$inh,$inh->modify('+60 minutes'));
            foreach ($events as &$event) { if ($event['kind']==='Inhumación desde Capillas') { $event['status']='reservado'; $event['idServicioCapillas']=(int)($row['Id']??0); $event['location']='Parque'; } } unset($event); }
    }
    return ['events'=>$events,'issues'=>$issues];
}
function rc_enterprise_resource($value): ?string {
    $normalize = static fn($name) => trim(preg_replace('/[^a-z0-9]+/', ' ', rc_norm($name)));
    $aliases = ['parque inhumaciones'=>'parque-inhumacion','parque cenizas'=>'parque-cenizas',
        'parque deposito de cenizas'=>'parque-cenizas','parque depositos de cenizas'=>'parque-cenizas',
        'parque resguardo de cenizas'=>'parque-cenizas','oratorio'=>'apodaca-oratorio',
        'oratorio apodaca'=>'apodaca-oratorio'];
    foreach (rc_resources() as $key=>$label) {
        $aliases[$normalize($key)] = $key;
        $aliases[$normalize($label)] = $key;
    }
    $name = $normalize($value);
    if (isset($aliases[$name])) return $aliases[$name];
    if (preg_match('/^(?:capillas? )?(churubusco|apodaca|agua fria) sala ([123])$/', $name, $match)) {
        return rc_room($match[1], 'Sala '.$match[2]);
    }
    return null;
}

function rc_enterprise(array $row, DateTimeImmutable $from, DateTimeImmutable $to): array {
    $out = ['events'=>[], 'issues'=>[]];
    if (rc_excluded($row, ['Estatus'=>'status'])) return $out;
    $id = 'empresa:'.$row['Id'];
    $start = rc_dt($row['FechaHoraInicio'] ?? null);
    $end = rc_dt($row['FechaHoraFin'] ?? null);
    $blocking = filter_var($row['BloqueaHorario'] ?? false, FILTER_VALIDATE_BOOLEAN);
    if (!$start || !$end || $end <= $start) {
        if ($blocking) $out['issues'][] = ['id'=>$id,'resource'=>null,'reason'=>'Evento empresarial sin intervalo válido'];
        return $out;
    }
    if (!rc_overlap($start,$end->modify('+60 minutes'),$from,$to)) return $out;
    $choices = $row['RecursosBloqueados'] ?? [];
    $choices = $choices['results'] ?? $choices;
    $keys = [];
    if ($blocking) {
        foreach ((array)$choices as $choice) {
            $key = rc_enterprise_resource($choice);
            if ($key) $keys[] = $key;
            else $out['issues'][] = ['id'=>$id,'resource'=>null,'reason'=>'Recurso empresarial sin identificar'];
        }
        if (!$keys) $out['issues'][] = ['id'=>$id,'resource'=>null,'reason'=>'Falta el recurso empresarial'];
    }
    foreach (array_unique($keys) ?: [null] as $key) {
        $clean = $key && str_contains($key,'-sala-') && filter_var($row['RequiereLimpieza'] ?? false,FILTER_VALIDATE_BOOLEAN);
        $until = $clean ? $end->modify('+60 minutes') : $end;
        if (!rc_overlap($start,$until,$from,$to)) continue;
        $out['events'][] = ['id'=>$id.'-'.$key,'record'=>$id,'resource'=>$key,'reference'=>'',
            'kind'=>$row['Title'] ?: 'Evento empresarial','type'=>$row['TipoEvento'] ?? 'Evento empresarial',
            'location'=>$row['Ubicacion'] ?? '', 'start'=>rc_iso($start),'end'=>rc_iso($end),'blockedUntil'=>rc_iso($until)];
    }
    return $out;
}

function rc_sp_get(string $url,string $token): array {
    if (!str_starts_with($url,'https://meguesajdjp.sharepoint.com/sites/Operaciones/_api/')) throw new RuntimeException('Ruta SharePoint no permitida');
    $ch=curl_init($url);
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>35,
        CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token,'Accept: application/json;odata=nometadata'],
        CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_FOLLOWLOCATION=>false]);
    $body=curl_exec($ch); $code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
    curl_close($ch);
    $data=is_string($body)?json_decode($body,true):null;
    if ($code<200 || $code>=300 || !is_array($data) || !isset($data['value']) || !is_array($data['value'])) throw new RuntimeException('Lectura SharePoint HTTP '.$code);
    return $data;
}
function rc_sp_pages(string $url,string $token): Generator {
    for ($i=0;$i<100;$i++) {
        $data=rc_sp_get($url,$token);
        foreach ($data['value'] as $row) if (is_array($row)) yield $row;
        $next=$data['odata.nextLink']??$data['@odata.nextLink']??null;
        if (!$next) return;
        if (!is_string($next) || $next===$url) throw new RuntimeException('Paginación incompleta');
        $url=$next;
    }
    throw new RuntimeException('No se completó la lectura de los registros');
}
function rc_load(DateTimeImmutable $from,DateTimeImmutable $to, ?string $onlyArea=null, int $exclude=0, ?string $token=null, ?array &$linkContext=null): array {
    $token ??= rs_sharepoint_token(rs_sharepoint_config(),'meguesajdjp.sharepoint.com');
    $base='https://meguesajdjp.sharepoint.com/sites/Operaciones/_api/web/lists';

    $defs = [
        'capillas' => [
            'Eventos%20Capillas',
            'Id,field_1,field_32,field_36,field_37,field_39,field_40,field_44,Misa,field_52,FechayHoraInicioCrematorio,FechayHoraInhumaci_x00f3_n,ModoPrueba'
        ],

        'parque' => [
            'Eventos%20Parque',
            'Id,Numero_x0020_de_x0020_Contrato,TipodeServicio,FechaHoraInicio,FechaHoraFin,ModoPrueba,IdServicioCapillas'
        ]
    ];

    $events = [];
    $issues = [];
    $warnings = [];
    $confirmed = [];
    foreach ($defs as $area=>[$id,$select]) {
        // Consultar ambas areas; excluir solamente el registro que se esta editando.
        $list=$base."/getbytitle('$id')";
        $fields=iterator_to_array(rc_sp_pages($list.'/fields?'.http_build_query(['$select'=>'InternalName,Title,TypeAsString','$top'=>500],'','&',PHP_QUERY_RFC3986),$token),false);
        $cancel=rc_cancel_fields($fields);
        $names=array_column($fields,'InternalName');
        foreach (['field_44','Misa'] as $optional) {
            if ($area==='capillas' && !in_array($optional,$names,true)) {
                $select=str_replace(','.$optional,'',$select);
                $warnings[]='Falta una columna de eventos informativos en Capillas. Revisar la configuración.';
            }
        }
        if ($linkContext !== null && $area==='capillas') $select.=',field_2';
        if (!$cancel) $warnings[]='No se identificó una columna de cancelación en '.$area.'.';
        if ($cancel) $select.=','.implode(',',array_keys($cancel));
        // Orden por ID y paginación completa: no depender de filtros de fecha posiblemente no indexados.
        $url=$list.'/items?'.http_build_query(['$select'=>$select,'$orderby'=>'Id asc','$top'=>500],'','&',PHP_QUERY_RFC3986);

        foreach (rc_sp_pages($url, $token) as $row) {
            $rowId=(int)($row['Id']??0);
            $active=!rc_excluded($row,$cancel);
            $linkedId=$area==='parque'?(int)($row['IdServicioCapillas']??0):0;
            if ($linkContext !== null) {
                if ($area==='capillas' && $rowId===(int)$linkContext['requested']) {
                    $linkContext['source']=$active?$row:null;
                }
                if ($area==='parque') {
                    if ($rowId===$exclude && $onlyArea==='parque') {
                        $linkContext['edited']=$row;
                    }
                    if ($active && $linkedId>0 && $linkedId===(int)$linkContext['requested']) {
                        $linkContext['existing'][]=$rowId;
                    }
                }
            }

            if (
                $onlyArea === $area
                && $exclude > 0
                && (int)$row['Id'] === $exclude
            ) {
                continue;
            }

            // Contar confirmaciones aunque su horario quede fuera de la ventana consultada.
            // Así una reprogramación no deja una reserva fantasma en el día anterior.
            if ($area==='parque' && $active && $linkedId>0 && rc_park_resource($row['TipodeServicio']??'')==='parque-inhumacion') {
                $ps=rc_dt($row['FechaHoraInicio']??null);
                $pe=rc_dt($row['FechaHoraFin']??null);
                if ($ps && $pe && $pe>$ps) $confirmed[$linkedId]=($confirmed[$linkedId]??0)+1;
            }

            $normalized = rc_normalize(
                $row,
                $area,
                $cancel,
                $from,
                $to
            );

            foreach ($normalized['events'] as $e) {
                $events[] = $e;
            }

            foreach ($normalized['issues'] as $e) {
                $issues[] = $e;
            }
        }

    }
    $company = $base . "(guid'de5ed63f-344a-491f-98a3-3409a9502194')/items?";
    $columns = 'Id,Title,TipoEvento,Ubicacion,FechaHoraInicio,FechaHoraFin,Estatus,ModoPrueba,BloqueaHorario,RecursosBloqueados,RequiereLimpieza';
    foreach (rc_sp_pages($company.http_build_query(['$select'=>$columns,'$top'=>500],'','&',PHP_QUERY_RFC3986),$token) as $row) {
        $result = rc_enterprise($row,$from,$to);
        array_push($events,...$result['events']);
        array_push($issues,...$result['issues']);
    }
    $events=array_values(array_filter($events,static fn($e)=>!(($e['status']??'')==='reservado' && ($e['resource']??'')==='parque-inhumacion' && ($confirmed[(int)($e['idServicioCapillas']??0)]??0)===1)));
    usort(
        $events,
        fn($a, $b) => strcmp(
            $a['start'],
            $b['start']
        )
    );

    return ['events'=>$events,'issues'=>$issues,'warnings'=>$warnings,'resources'=>rc_resources(),'from'=>rc_iso($from),'to'=>rc_iso($to)];
}

function rc_requested_intervals(string $area, array $input): array
{
    if ($area === 'empresa') {
        if (empty($input['BloqueaHorario'])) return [];
        $start = rc_dt($input['FechaHoraInicio'] ?? '');
        $end = rc_dt($input['FechaHoraFin'] ?? '');
        if (!$start || !$end || $end <= $start) {
            throw new DomainException('Revisa el inicio y el término del evento empresarial.');
        }
        $result = rc_enterprise(['Id'=>0] + $input, $start, $end->modify('+60 minutes'));
        if ($result['issues'] || !$result['events']) {
            throw new DomainException('Selecciona recursos válidos para el evento empresarial.');
        }
        return array_map(static fn($event) => [
            $event['resource'], rc_dt($event['start']), rc_dt($event['blockedUntil'])
        ], $result['events']);
    }
    $intervals = [];
    $add = static function (string $resource, $rawStart, $rawEnd, int $cleanup = 0) use (&$intervals): void {
        $start = rc_dt($rawStart);
        $end = rc_dt($rawEnd);
        if (!$start || !$end || $start >= $end) {
            throw new DomainException('Revisa las fechas de inicio y término para ' . rc_resources()[$resource] . '.');
        }
        if (str_starts_with($resource, 'parque-') && $end < $start->modify('+60 minutes')) $end = $start->modify('+60 minutes');
        $intervals[] = [$resource, $start, $end->modify("+$cleanup minutes")];
    };
    if ($area === 'parque') {
        $key = rc_park_resource($input['tipoServicio'] ?? '');
        if ($key) $add($key, $input['fechaHoraInicio'] ?? '', $input['fechaHoraFin'] ?? '');
        return $intervals;
    }
    $room = rc_room($input['ubicacion'] ?? '', $input['sala'] ?? '');
    $type = rc_norm($input['servicio'] ?? '');
    if ($room && $type !== 'cremacion directa (sin velacion)') {
        $add($room, $input['inicio'] ?? '', $input['termino'] ?? '', 60);
    }
    if ($type !== 'cremacion directa (sin velacion)' && !empty($input['llevaExequia'])  ) {
        $ex = rc_dt($input['horaExequia'] ?? '');
        $resource = rc_room($input['ubicacion'] ?? '', 'Sala 1') === 'apodaca-sala-1' ? 'apodaca-oratorio' : $room;
        if ($resource) $add($resource, $input['horaExequia'] ?? '', $ex ? rc_iso($ex->modify('+60 minutes')) : '');
    }
    // No reservar crematorio desde Capillas, incluso si se informó una hora.
    if ($type==='inhumacion' && in_array(rc_norm($input['destinoFinal']??''),['jardines de juan pablo','inhumacion jardines de juan pablo'],true)) { $inh=rc_dt($input['fechaHoraInhumacion']??''); $add('parque-inhumacion',$input['fechaHoraInhumacion']??'',$inh?rc_iso($inh->modify('+60 minutes')):''); } return $intervals;
}

function rc_check_collisions(array $requested, array $events): void
{
    foreach ($requested as [$resource, $start, $end]) {
        foreach ($events as $event) {
            if ($event['resource'] !== $resource) continue;
            $busyFrom = rc_dt($event['start']);
            $busyTo = rc_dt($event['blockedUntil']);
            if ($busyFrom && $busyTo && rc_overlap($start, $end, $busyFrom, $busyTo)) {
                throw new DomainException(rc_resources()[$resource] . ' está ocupado del ' .
                    $busyFrom->format('d/m H:i') . ' al ' . $busyTo->format('d/m H:i') .
                    '. Revisa la disponibilidad antes de guardar.');
            }
        }
    }
}

/** Validate a link against current SharePoint records, never against only the user's selected interval. */
function rc_validate_park_link(array $input, int $exclude, array $context): ?array
{
    $raw=$input['idServicioCapillas']??'';
    if ((!is_string($raw) && !is_int($raw)) || ((string)$raw!=='' && !preg_match('/^[1-9][0-9]{0,9}$/D',(string)$raw))) {
        throw new DomainException('Identificador de servicio de Capillas no válido.');
    }
    $id=(int)$raw;
    $edited=$context['edited']??null;
    if ($exclude>0 && !$edited) throw new DomainException('No se encontró el servicio de Parque que deseas modificar.');
    $old=(int)($edited['IdServicioCapillas']??0);
    if ($old>0 && $old!==$id) throw new DomainException('Este servicio ya está vinculado a Capillas; conserva su vinculación al modificarlo.');
    if (!$id) return null;
    if (rc_park_resource($input['tipoServicio']??'')!=='parque-inhumacion') throw new DomainException('Solo se pueden vincular inhumaciones de Capillas.');
    $row=$context['source']??null;
    if (!$row || rc_norm($row['field_32']??'')!=='inhumacion' ||
        !in_array(rc_norm($row['field_52']??''),['jardines de juan pablo','inhumacion jardines de juan pablo'],true) ||
        !($start=rc_dt($row['FechayHoraInhumaci_x00f3_n']??null))) {
        throw new DomainException('La reservación de Capillas ya no está disponible o no corresponde a una inhumación en Jardines de Juan Pablo.');
    }
    if (rc_norm($row['field_2']??'')==='' || rc_norm($row['field_2']??'')!==rc_norm($input['fallecido']??'')) {
        throw new DomainException('El fallecido no coincide con la reservación de Capillas seleccionada. Verifica el servicio antes de guardar.');
    }
    foreach ($context['existing']??[] as $parkId) {
        if ((int)$parkId!==$exclude) throw new DomainException('Esta reservación de Capillas ya tiene un servicio de Parque publicado (ID '.(int)$parkId.'). Consulta Mis servicios > Publicados para modificarlo.');
    }
    return ['id'=>$id,'start'=>$start];
}

function rc_guard_write(string $area, array $input, int $exclude, string $token, ?array &$link=null)
{
    $requested = rc_requested_intervals($area, $input);
    $link=null;
    // Even non-blocking Parque edits must not silently remove an existing link.
    if (!$requested && ($area!=='parque' || ($exclude===0 && ($input['idServicioCapillas']??'')===''))) return null;
    $file = sys_get_temp_dir() . '/jjp-calendar-' . hash('sha256', __DIR__) . '.lock';
    $lock = fopen($file, 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        if ($lock) fclose($lock);
        throw new DomainException('Hay otro registro en proceso. Intenta guardar de nuevo en unos segundos.');
    }
    try {
        $from = $requested?min(array_column($requested, 1)):new DateTimeImmutable('today',rc_tz());
        $to = $requested?max(array_column($requested, 2)):$from->modify('+1 day');
        $context=null;
        if ($area==='parque') {
            $raw=$input['idServicioCapillas']??'';
            if ((!is_string($raw) && !is_int($raw)) || ((string)$raw!=='' && !preg_match('/^[1-9][0-9]{0,9}$/D',(string)$raw))) {
                throw new DomainException('Identificador de servicio de Capillas no válido.');
            }
            $context=['requested'=>(int)$raw,'source'=>null,'edited'=>null,'existing'=>[]];
        }
        $data = rc_load($from, $to, $area, $exclude, $token, $context);
        if ($area==='parque') {
            $link=rc_validate_park_link($input,$exclude,$context);
            if ($link) {
                // Omitir exclusivamente la reserva de Capillas correspondiente; los demás
                // servicios de Parque y bloqueos empresariales siguen teniendo prioridad.
                $data['events']=array_values(array_filter($data['events'],static fn($e)=>!(
                    ($e['status']??'')==='reservado' && ($e['resource']??'')==='parque-inhumacion' &&
                    (int)($e['idServicioCapillas']??0)===$link['id']
                )));
            }
        }
        rc_check_collisions($requested, $data['events']);
        foreach ($data['issues'] as $issue) {
            if ($requested && ($issue['resource'] === null || in_array($issue['resource'], array_column($requested, 0), true))) {
                throw new DomainException('Operaciones debe verificar el registro ' . $issue['id'] . ' en SharePoint: su sala u horario está incompleto para la reserva solicitada.');
            }
        }
        return $lock;
    } catch (Throwable $error) {
        fclose($lock);
        throw $error;
    }
}
