<?php
declare(strict_types=1);
// Read-only QA adapter. Reuse the existing Registro de Servicios REST client.
// Never call the service creation, calendar, documents or operational email APIs.
const RS_INV_QA_SITE='https://meguesajdjp.sharepoint.com/sites/Operaciones';
const RS_INV_QA_LIST='a46107c3-96b4-49c4-bba5-d8b26a845c65';
function rs_inventory_read_schema(array $rows):array{
    $expected=['test'=>['ModoPrueba','Modo Prueba'],'referencia'=>['Referencia'],'servicio'=>['field_32','Servicio','Tipo de Servicio'],'ubicacion'=>['field_39','Ubicación Servicio Capillas'],'tiempoCapillas'=>['field_45','Tiempo de Capillas'],'tipoAtaud'=>['field_49','Tipo de Ataúd/Urna']];
    $norm=static fn(string $v):string=>preg_replace('/[^a-z0-9]/','',strtolower(strtr($v,['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O','Ú'=>'U'])))??'';
    $out=[];
    foreach($expected as $key=>$names){
        $match=null;
        foreach($names as $name){
            foreach($rows as $f){
                $internal=$f['InternalName']??null;
                if(!is_string($internal)||!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,100}$/D',$internal))continue;
                if($norm($internal)===$norm($name)||$norm((string)($f['Title']??''))===$norm($name)){
                    if($key==='test'&&($f['TypeAsString']??'')!=='Boolean')throw new RuntimeException('ModoPrueba no es una columna Sí/No.');
                    $match=$internal;break 2;
                }
            }
        }
        if($match===null)throw new RuntimeException('No se verificó la columna '.$key.'; lectura bloqueada.');
        $out[$key]=$match;
    }
    if(count(array_unique($out))!==count($out))throw new RuntimeException('Columnas ambiguas.');
    return $out;
}
function rs_inventory_read_payload(array $row,array $schema):?array{
    if(($row[$schema['test']]??null)!==true)return null;
    $id=(int)($row['Id']??0);if($id<1)throw new RuntimeException('ID de origen inválido.');
    $p=[];
    foreach($schema as $k=>$field){
        if($k==='test')continue;
        $v=$row[$field]??'';
        if(!is_string($v))throw new RuntimeException('Dato de origen no válido.');
        $p[$k]=trim($v);
    }
    if($p['referencia']===''||$p['servicio']===''||$p['ubicacion']==='')throw new RuntimeException('Registro de prueba incompleto.');
    return ['id'=>$id,'payload'=>$p];
}
function rs_inventory_read_http(string $url,string $token):array{
    if(!str_starts_with($url,RS_INV_QA_SITE.'/_api/web/lists(guid\''.RS_INV_QA_LIST.'\')/'))throw new RuntimeException('Origen de lectura no autorizado.');
    $ch=curl_init($url);
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>20,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token,'Accept: application/json;odata=nometadata']]);
    $response=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
    if($response===false||$status!==200)throw new RuntimeException('SharePoint no confirmó lectura (HTTP '.$status.').');
    $d=json_decode($response,true,512,JSON_THROW_ON_ERROR);
    if(!is_array($d))throw new RuntimeException('Respuesta de origen no válida.');
    return $d;
}
function rs_inventory_read_confirmed(?int $id=null,?callable $get=null):array{
    if($id!==null&&$id<1)throw new RuntimeException('ID inválido.');
    if($get===null){
        $token=rs_sharepoint_token(rs_sharepoint_config(),'meguesajdjp.sharepoint.com');
        $get=static fn(string $url):array=>rs_inventory_read_http($url,$token);
    }
    $url=RS_INV_QA_SITE."/_api/web/lists(guid'".RS_INV_QA_LIST."')/";
    $fields=$get($url.'fields?$select=Title,InternalName,TypeAsString&$top=500');
    if(!is_array($fields['value']??null))throw new RuntimeException('No se verificaron columnas de origen.');
    $schema=rs_inventory_read_schema($fields['value']);
    $select=rawurlencode(implode(',',array_merge(['Id'],array_values($schema))));
    if($id!==null){
        $row=$get($url.'items('.$id.')?$select='.$select);
        $p=rs_inventory_read_payload($row,$schema);
        if(!$p||$p['id']!==$id)throw new RuntimeException('El registro no está confirmado como ModoPrueba. No se conectará a Inventarios.');
        return [$p];
    }
    // Read only the latest 50 rows, projecting operational fields, not personal
    // or financial fields. The boolean flag must be verified per record.
    $r=$get($url.'items?$select='.$select.'&$orderby=Id%20desc&$top=50');
    if(!is_array($r['value']??null))throw new RuntimeException('Lista no disponible.');
    $out=[];
    foreach($r['value'] as $row){
        if(!is_array($row))continue;
        try{$p=rs_inventory_read_payload($row,$schema);if($p)$out[]=$p;}catch(RuntimeException $e){}
    }
    return $out;
}
