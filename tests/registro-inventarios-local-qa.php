<?php
declare(strict_types=1);
require __DIR__.'/../includes/registro-inventarios-qa.php';
require __DIR__.'/../includes/registro-inventarios-local-qa.php';
function ck(bool $x,string $m):void{if(!$x)throw new RuntimeException($m);}
$id=str_repeat('a',32);$input=['servicio'=>'Cremación','tipoAtaud'=>'Ataud Madera Basico','ubicacion'=>'Churubusco','tiempoCapillas'=>'12H','fallecido'=>'NO USAR'];
$p=rsqa_capture_payload($id,$input);
ck($p['referencia']==='VC - ATMADBA - QA-'.strtoupper($id)&&$p['modoPrueba']===true&&!isset($p['fallecido']),'Folio ficticio y datos operativos mínimos');
$e=rsqa_confirmed_event(['id'=>$id,'payload'=>$p]);
ck($e['source']==='capillas_qa'&&$e['item_id']===$id&&$e['test_mode']===true,'Origen local separado de SharePoint');
ck(rs_inventory_qa_dispatch($e,'qa@example.invalid',static fn($event,$actor)=>['state'=>'created','id'=>$event['item_id']])['id']===$id,'Usa el mismo despacho');
$r=rsqa_capture_payload($id,array_replace($input,['servicio'=>'Renta de Capillas']));ck($r['tipoAtaud']==='','Renta no usa ataúd');
$r=rsqa_capture_payload($id,array_replace($input,['servicio'=>'Cremación Directa (sin velación)']));ck($r['tiempoCapillas']==='','Directa sin velación no usa duración');
try{rsqa_capture_payload($id,array_replace($input,['ubicacion'=>'No válida']));throw new LogicException('Aceptó ubicación arbitraria');}catch(InvalidArgumentException $e){}
echo "Contrato captura aislada Registro de Servicios QA OK\n";
