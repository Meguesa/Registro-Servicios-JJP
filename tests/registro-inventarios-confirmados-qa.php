<?php
declare(strict_types=1);
require __DIR__.'/../includes/registro-inventarios-confirmados-qa.php';
require __DIR__.'/../includes/registro-inventarios-qa.php';
function ck(bool $b,string $m):void{if(!$b)throw new RuntimeException($m);}
$fields=[['Title'=>'Modo Prueba','InternalName'=>'ModoPrueba','TypeAsString'=>'Boolean'],['Title'=>'Referencia','InternalName'=>'Referencia'],['Title'=>'Servicio','InternalName'=>'field_32'],['Title'=>'Ubicación Servicio Capillas','InternalName'=>'field_39'],['Title'=>'Tiempo de Capillas','InternalName'=>'field_45'],['Title'=>'Tipo de Ataúd/Urna','InternalName'=>'field_49']];
$row=['Id'=>99,'ModoPrueba'=>true,'Referencia'=>'VC-QA-99','field_32'=>'Cremación','field_39'=>'Churubusco','field_45'=>'12H','field_49'=>'Ataud Madera Basico'];
$get=static function($url)use($fields,$row){if(str_contains($url,'/fields?'))return ['value'=>$fields];if(str_contains($url,'/items(99)'))return $row;return ['value'=>[$row,array_replace($row,['Id'=>100,'ModoPrueba'=>false])]];};
$records=rs_inventory_read_confirmed(null,$get);ck(count($records)===1&&$records[0]['id']===99,'Solo registros de prueba');
$p=rs_inventory_read_confirmed(99,$get)[0];ck($p['payload']['tiempoCapillas']==='12H','Duración exacta');
$result=rs_inventory_qa_after_confirmed($p['id'],$p['payload'],true,false,'qa@example.invalid',static fn($e,$a)=>$e);
ck($result['item_id']==='99'&&$result['source']==='capillas'&&$result['test_mode']===true,'Contrato del emisor original');
try{rs_inventory_read_confirmed(100,$get);throw new LogicException('Aceptó origen no verificado');}catch(RuntimeException $e){}
try{rs_inventory_read_schema(array_slice($fields,1));throw new LogicException('Aceptó sin bandera');}catch(RuntimeException $e){}
ck(rs_inventory_read_payload(array_replace($row,['ModoPrueba'=>'true']),rs_inventory_read_schema($fields))===null,'No coerción de bandera');
echo "Lectura de registros confirmados QA OK\n";
