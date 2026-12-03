<?php
declare(strict_types=1);
require __DIR__.'/../includes/registro-inventarios-qa.php';
function ck(bool $v,string $m):void{if(!$v)throw new RuntimeException($m);}
$p=['referencia'=>'VC-QA-001','servicio'=>'Cremación','tipoAtaud'=>'Ataud Madera Basico','tiempoCapillas'=>'12H','ubicacion'=>'Churubusco','sala'=>'Sala 1','inicio'=>'2026-12-03T12:00','termino'=>'2026-12-03T23:59','numeroReferencia'=>'QA-001','fallecido'=>'NO ENVIAR','titular'=>'NO ENVIAR','precioVenta'=>5000,'extraAmounts'=>['Flores'=>1000,'Impuestos'=>0]];
$calls=0;
$transport=function($e,$actor)use(&$calls){
    $calls++;ck($actor==='qa@example.invalid','Capturista');
    ck($e['test_mode']===true&&$e['source']==='capillas'&&$e['item_id']==='123'&&$e['referencia']==='VC-QA-001','Identidad estable');
    ck($e['sala']==='Sala 1'&&$e['inicio']==='2026-12-03T12:00'&&$e['extras']==='Flores','Campos operativos');
    ck(!isset($e['fallecido'],$e['titular'],$e['precioVenta']),'Minimización de datos');
    return ['state'=>'created','mail'=>'accepted'];
};
ck(rs_inventory_qa_after_confirmed(123,$p,false,false,'qa@example.invalid',$transport)['state']==='disabled'&&$calls===0,'Producción no invoca receptor');
ck(rs_inventory_qa_after_confirmed(123,$p,true,true,'qa@example.invalid',$transport)['state']==='review'&&$calls===0,'Ediciones no duplican');
ck(rs_inventory_qa_after_confirmed(123,$p,true,false,'qa@example.invalid',$transport)['state']==='created'&&$calls===1,'Publicación de prueba invoca receptor');
ck(rs_inventory_qa_after_confirmed(0,$p,true,false,'qa@example.invalid',$transport)['state']==='error'&&$calls===1,'Sin ID no se invoca receptor');
ck(rs_inventory_qa_after_confirmed(123,$p,true,false,'qa@example.invalid',static fn()=>throw new RuntimeException('Fallo simulado'))['state']==='error','Error independiente');
echo "Contrato QA Registro de Servicios → Inventarios OK\n";
