<?php
declare(strict_types=1);
// Build the exact event only after a confirmed SharePoint test publication.
// Do not forward family, contact, financial, medical or attached documents.
function rs_inventory_qa_event(int $itemId,array $payload):array{
    if($itemId<1)throw new RuntimeException('ID de SharePoint no confirmado.');
    return rs_inventory_qa_build_event((string)$itemId,'capillas',$payload);
}
function rs_inventory_qa_build_event(string $id,string $source,array $payload):array{
    $event=['source'=>$source,'test_mode'=>true,'item_id'=>$id,'referencia'=>trim((string)($payload['referencia']??''))];
    if($event['referencia']==='')$event['referencia']=trim((string)($payload['numeroReferencia']??''));
    foreach(['servicio','tipoAtaud','tiempoCapillas','ubicacion','sala','inicio','termino','horaExequia','destinoFinal','numeroReferencia','numeroServicio','prevision','codigoServicio','codigoAtaud'] as $key){
        $value=$payload[$key]??'';
        if(!is_scalar($value))throw new RuntimeException('Campo de servicio no válido.');
        $event[$key]=trim((string)$value);
    }
    $event['llevaExequia']=!empty($payload['llevaExequia'])?'Sí':'No';
    $extras=[];
    foreach((array)($payload['extraAmounts']??[]) as $name=>$amount)if(is_string($name)&&is_numeric($amount)&&(float)$amount>0)$extras[]=$name;
    $summary=implode(', ',$extras);$event['extras']=mb_strlen($summary,'UTF-8')<=180?$summary:mb_substr($summary,0,148,'UTF-8').'… (ver registro completo)';
    return $event;
}
function rs_inventory_qa_after_confirmed(int $itemId,array $payload,bool $isTestMode,bool $isEdit,string $actor,?callable $transport=null):array{
    if(!$isTestMode)return ['state'=>'disabled','reason'=>'Producción no habilitada.'];
    if($isEdit)return ['state'=>'review','reason'=>'Edición de servicio: conciliación de surtido pendiente de autorización.'];
    try{
        $event=rs_inventory_qa_event($itemId,$payload);
        return rs_inventory_qa_dispatch($event,$actor,$transport);
    }catch(Throwable $e){
        error_log('Registro Servicios: conexión Inventarios QA item '.$itemId.' · '.get_class($e));
        return ['state'=>'error','reason'=>'Servicio confirmado; revisar solicitud de inventarios QA sin volver a registrar.'];
    }
}
function rs_inventory_qa_dispatch(array $event,string $actor,?callable $transport=null):array{
    try{
        if($transport!==null)return $transport($event,$actor);
        $root=rtrim((string)($_SERVER['DOCUMENT_ROOT']??''),'/');
        $path=$root.'/inventarios/assets/inventarios-service-bridge.php';
        if($root===''||!is_file($path))return ['state'=>'unavailable','reason'=>'Receptor QA no instalado.'];
        if(!defined('RS_INVENTORY_QA_BRIDGE'))define('RS_INVENTORY_QA_BRIDGE',true);
        require_once $path;
        return invbridge_confirmed_capillas($event,$actor);
    }catch(Throwable $e){
        error_log('Registro Servicios: conexión Inventarios QA item '.($event['item_id']??'desconocido').' · '.get_class($e));
        return ['state'=>'error','reason'=>'Servicio confirmado; revisar solicitud de inventarios QA sin volver a registrar.'];
    }
}
