<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/registro-disponibilidad.php';
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$from=rc_day('2026-12-18'); $to=rc_day('2026-12-20');
check(rc_dt('2026-12-18T18:00:00Z')->format('H:i')==='12:00','UTC a hora local');
check(rc_dt('2026-12-18T18:00:00.000Z')->format('H:i')==='12:00','UTC con milisegundos');
check(rc_dt('2026-12-18T12:00:00-06:00')->format('H:i')==='12:00','Offset');
$local=rc_dt('2026-12-18T12:34:56');
check($local !== null && $local->format('H:i:sP')==='12:34:56-06:00','Hora local con segundos');
check(rc_dt(rc_iso($local))?->getTimestamp()===$local->getTimestamp(),'Conservar instante al leer la salida del calendario');
check(rc_dt('2026-12-18T12:34:60')===null,'Rechazar segundos inválidos');
check(rc_day('2026-02-30')===null,'Fecha inválida');
$cap=['Id'=>1,'field_32'=>'Cremación','field_39'=>'Churubusco','field_40'=>'Sala 1','field_36'=>'2026-12-18T22:00:00Z','field_37'=>'2026-12-19T06:00:00Z','FechayHoraInicioCrematorio'=>'2026-12-19T15:00:00Z'];
$e=rc_normalize($cap,'capillas',[],$from,$to)['events'];
check(count($e)===1 && $e[0]['resource']==='churubusco-sala-1','Velación con cremación solo reserva sala');
check($e[0]['blockedUntil']==='2026-12-19T01:00:00','Limpieza cruza medianoche');
$missingCrem=$cap; unset($missingCrem['FechayHoraInicioCrematorio']);
$missingResult=rc_normalize($missingCrem,'capillas',[],$from,$to);
check(count($missingResult['events'])===1 && $missingResult['issues']===[],'Cremación sin horario no genera incidencia');
$reqCrem=rc_requested_intervals('capillas',['ubicacion'=>'Churubusco','sala'=>'Sala 1','servicio'=>'Cremación','inicio'=>'2026-12-18T16:00','termino'=>'2026-12-19T00:00']);
check(count($reqCrem)===1 && $reqCrem[0][0]==='churubusco-sala-1','Cremación sin horario permite guardar velación');
$reqCremKnown=rc_requested_intervals('capillas',['ubicacion'=>'Churubusco','sala'=>'Sala 1','servicio'=>'Cremación','inicio'=>'2026-12-18T16:00','termino'=>'2026-12-19T00:00','inicioCrematorio'=>'2026-12-19T09:00']);
check($reqCrem==$reqCremKnown,'Informar hora de cremación no crea reserva');
check(!rc_overlap(rc_dt($e[0]['start']),rc_dt($e[0]['blockedUntil']),rc_dt('2026-12-19T01:00'),rc_dt('2026-12-19T02:00')),'Límite exacto permitido');
check(rc_overlap(rc_dt($e[0]['start']),rc_dt($e[0]['blockedUntil']),rc_dt('2026-12-19T00:59'),rc_dt('2026-12-19T02:00')),'Bloquea limpieza');
check(rc_room('Churubusco','Sala 1')!==rc_room('Apodaca','Sala 1'),'Salas por ubicación');
$cap['field_32']='Cremación Directa (sin velación)';
$directResult=rc_normalize($cap,'capillas',[],$from,$to);
check(count($directResult['events'])===1 && $directResult['events'][0]['resource']===null && $directResult['events'][0]['location']==='Crematorio','Directa sin velación informativa');
$directMissing=$cap; unset($directMissing['FechayHoraInicioCrematorio']);
check(rc_normalize($directMissing,'capillas',[],$from,$to)===['events'=>[],'issues'=>[]],'Directa sin hora no genera incidencia');
check(rc_requested_intervals('capillas',['servicio'=>'Cremación Directa (sin velación)'])===[],'Directa sin hora no solicita bloqueo');
check(rc_requested_intervals('capillas',['servicio'=>'Cremación Directa (sin velación)','inicioCrematorio'=>'2026-12-19T09:00'])===[],'Directa con hora tampoco solicita bloqueo');
$capWith=$cap; $capWith['field_32']='Cremación Directa (con velación)';
$eventsWith=rc_normalize($capWith,'capillas',[],$from,$to)['events'];
check(count($eventsWith)===2 && $eventsWith[1]['resource']===null,'Directa con velación conserva sala y evento informativo');
rc_check_collisions([['crematorio',rc_dt('2026-12-19T09:00'),rc_dt('2026-12-19T11:00')]],$directResult['events']);
$cap['ModoPrueba']=true;
check(count(rc_normalize($cap,'capillas',[],$from,$to)['events'])===0,'Excluir prueba');
$par=['Id'=>2,'TipodeServicio'=>'Inhumación','FechaHoraInicio'=>'2026-12-18T10:00:00-06:00','FechaHoraFin'=>'2026-12-18T11:00:00-06:00'];
$inh=rc_normalize($par,'parque',[],$from,$to)['events'][0];
$par['TipodeServicio']='Deposito de Cenizas';
$dep=rc_normalize($par,'parque',[],$from,$to)['events'][0];
$par['TipodeServicio']='Resguardo de Cenizas';
$res=rc_normalize($par,'parque',[],$from,$to)['events'][0];
check($inh['resource']!==$dep['resource'],'Inhumación y cenizas pueden coincidir');
check($dep['resource']===$res['resource'],'Depósito y resguardo comparten recurso');
$par['EstadoServicio']='Cancelado';
check(count(rc_normalize($par,'parque',['EstadoServicio'=>'status'],$from,$to)['events'])===0,'Cancelado no ocupa');
unset($par['FechaHoraFin']);
check(count(rc_normalize($par,'parque',[],$from,$to)['issues'])===1,'Datos incompletos no se anuncian libres');
echo "Reglas de disponibilidad: OK\n";
$roomInput = ['ubicacion'=>'Churubusco','sala'=>'Sala 1','servicio'=>'Inhumación','inicio'=>'19/12/2026 00:59','termino'=>'19/12/2026 04:00'];
$conflict = false;
try {
    rc_check_collisions(rc_requested_intervals('capillas', $roomInput), $e);
} catch (DomainException $exception) { $conflict = true; }
check($conflict, 'Impedir escritura durante limpieza');
$roomInput['inicio']='19/12/2026 01:00';
rc_check_collisions(rc_requested_intervals('capillas', $roomInput), $e);
check(rc_requested_intervals('parque',['tipoServicio'=>'Exhumación'])===[], 'Parque informativo conserva captura');

$cap['ModoPrueba']=false;
$cap['field_32']='Inhumación';
$cap['field_39']='Apodaca';
$cap['field_44']='2026-12-18T23:00:00Z';
$ex=rc_normalize($cap,'capillas',[],$from,$to)['events'];
check(count(array_filter($ex,fn($e)=>$e['resource']==='apodaca-oratorio'))===1,'Exequias Apodaca en oratorio');
$cap['field_39']='Churubusco';
$ex=rc_normalize($cap,'capillas',[],$from,$to)['events'];
check(count(array_filter($ex,fn($e)=>$e['kind']==='Exequias' && $e['resource']==='churubusco-sala-1'))===1,'Exequias Churubusco en sala');
$company=rc_enterprise(['Id'=>7,'Title'=>'Junta','FechaHoraInicio'=>'2026-12-18T10:00:00','FechaHoraFin'=>'2026-12-18T11:00:00','BloqueaHorario'=>true,'RecursosBloqueados'=>['Oratorio']],$from,$to);
check($company['events'][0]['resource']==='apodaca-oratorio','Evento empresarial bloquea oratorio');
$requested=rc_requested_intervals('parque',['tipoServicio'=>'Inhumación','fechaHoraInicio'=>'2026-12-18T10:00:00','fechaHoraFin'=>'2026-12-18T10:30:00']);
check(rc_iso($requested[0][2])==='2026-12-18T11:00:00','Parque bloquea mínimo una hora');
echo "Exequias, eventos empresariales y duración mínima: OK\n";

require_once dirname(__DIR__).'/includes/registro-eventos-empresariales.php';
$schema = [
    'Title'=>['TypeAsString'=>'Text'], 'TipoEvento'=>['TypeAsString'=>'Choice','Choices'=>['Junta','Capacitación']],
    'Ubicacion'=>['TypeAsString'=>'Text'], 'Estatus'=>['TypeAsString'=>'Choice','Choices'=>['Programado','Cancelado']],
    'FechaHoraInicio'=>['TypeAsString'=>'DateTime'], 'FechaHoraFin'=>['TypeAsString'=>'DateTime'],
    'BloqueaHorario'=>['TypeAsString'=>'Boolean'], 'RecursosBloqueados'=>['TypeAsString'=>'MultiChoice','Choices'=>['Churubusco · Sala 1','Apodaca · Oratorio','Parque · Depósitos y resguardos de cenizas']],
    'RequiereLimpieza'=>['TypeAsString'=>'Boolean'], 'ModoPrueba'=>['TypeAsString'=>'Boolean'],
    'Descripcion'=>['TypeAsString'=>'Note'],
];
$input = ['Title'=>'Capacitación', 'TipoEvento'=>'Capacitación', 'Ubicacion'=>'Churubusco','Estatus'=>'Programado',
    'FechaHoraInicio'=>'2026-12-18T10:00','FechaHoraFin'=>'2026-12-18T11:00', 'Descripcion'=>'Actividad interna'];
$payload = ee_payload($input, $schema);
check($payload['FechaHoraInicio']==='2026-12-18T16:00:00Z', 'Evento empresarial convierte Monterrey a UTC');
check($payload['ModoPrueba']===false && !$payload['BloqueaHorario'] && !isset($payload['RecursosBloqueados']), 'Evento informativo sin bloqueo');
$info = rc_enterprise(['Id'=>8] + $payload, $from, $to);
check(count($info['events'])===1 && $info['events'][0]['resource']===null, 'Evento informativo visible en calendario');
check(rc_requested_intervals('empresa',$payload)===[], 'Evento informativo no reserva horarios');
$input['BloqueaHorario']='1';
$input['RecursosBloqueados']=['Churubusco · Sala 1','Apodaca · Oratorio','Parque · Depósitos y resguardos de cenizas'];
$input['RequiereLimpieza']='1';
$payload = ee_payload($input, $schema);
$intervals = rc_requested_intervals('empresa',$payload);
check(count($intervals)===3 && $intervals[0][0]==='churubusco-sala-1' && rc_iso($intervals[0][2])==='2026-12-18T12:00:00', 'Reserva de sala con limpieza');
check($intervals[1][0]==='apodaca-oratorio' && rc_iso($intervals[1][2])==='2026-12-18T11:00:00', 'Oratorio sin limpieza');
check($intervals[2][0]==='parque-cenizas', 'Nombre completo de recurso Parque identificado');
$conflict = false;
try { rc_check_collisions($intervals, rc_enterprise(['Id'=>9] + $payload, $from, $to)['events']); }
catch (DomainException $e) { $conflict = true; }
check($conflict, 'Evento empresarial no puede ocupar recursos ya reservados');
foreach ([
    ['FechaHoraFin'=>'2026-12-18T09:00'],
    ['RecursosBloqueados'=>[]],
    ['RecursosBloqueados'=>['Inexistente']],
    ['Estatus'=>'Cancelado']
] as $override) {
    $rejected = false;
    try { ee_payload($override + $input, $schema); } catch (DomainException $e) { $rejected = true; }
    check($rejected, 'Rechazar evento empresarial inválido');
}
echo "Registro de eventos empresariales: OK\n";

$cap['field_39']='Apodaca';
$cap['Misa']=false;
check(count(array_filter(rc_normalize($cap,'capillas',[],$from,$to)['events'],fn($e)=>$e['kind']==='Exequias'))===0,'Exequia desactivada no bloquea');
$cap['Misa']=true;
$exEvents=rc_normalize($cap,'capillas',[],$from,$to)['events'];
$req=rc_requested_intervals('empresa',['Id'=>99,'Title'=>'Junta','FechaHoraInicio'=>'2026-12-18T17:30:00','FechaHoraFin'=>'2026-12-18T18:30:00','BloqueaHorario'=>true,'RecursosBloqueados'=>['Oratorio']]);
$conflict=false;
try { rc_check_collisions($req,$exEvents); } catch (DomainException $e) { $conflict=true; }
check($conflict,'Exequia bloquea evento empresarial en Oratorio');
$req=rc_requested_intervals('capillas',['ubicacion'=>'Apodaca','sala'=>'Sala 2','servicio'=>'Inhumación','inicio'=>'2026-12-18T10:00','termino'=>'2026-12-18T20:00','llevaExequia'=>true,'horaExequia'=>'2026-12-18T10:30']);
$conflict=false;
try { rc_check_collisions($req,$company['events']); } catch (DomainException $e) { $conflict=true; }
check($conflict,'Evento empresarial bloquea exequia en Oratorio');
echo "Bloqueos cruzados Oratorio: OK\n";
