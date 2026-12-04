<?php
declare(strict_types=1);
// Isolated source-side registration. Never invokes the real Capillas API,
// SharePoint, calendars, documents, TellMeBye or operational mail.
const RSQA_LOCAL_PREFIX='qa_rsreg_';
function rsqa_choices():array{
    // Operational values from Registro-Servicios-JJP/assets/js/capillas.js.
    return [
        'servicio'=>['Cremación','Cremación Directa (con velación)','Cremación Directa (sin velación)','Inhumación','Inhumación Directa','RA - Inhumacion','Renta de Capillas','Velación a Domicilio','Deposito Cenizas','Resguardo Urna','Traslado','Aniversario Luctuoso'],
        'tipoAtaud'=>['Ataud Madera Basico','Ataud Madera de Lujo','Ataud Madera Exclusivo','Ataud Metalico Basico','Ataud Metalico Exclusivo','Ataud Metalico Intermedio','Ataud Metalico Jumbo','Urna Basica','Urna Madera','Urna Madera RA','Urna Marmol'],
        'ubicacion'=>['Apodaca','Churubusco','Crematorio','Parque JdJP','Domicilio'],
        'tiempoCapillas'=>['4H','6H','12H','24H'],
    ];
}
function rsqa_validate_id(string $id):void{
    if(!preg_match('/^[a-f0-9]{32}$/D',$id))throw new InvalidArgumentException('Identificador QA inválido.');
}
function rsqa_capture_payload(string $id,array $input):array{
    rsqa_validate_id($id);$options=rsqa_choices();$p=[];
    foreach($options as $k=>$values){
        $v=$input[$k]??'';
        if(!is_string($v)||($v!==''&&!in_array($v,$values,true)))throw new InvalidArgumentException('Selección no válida: '.$k.'.');
        $p[$k]=$v;
    }
    if($p['servicio']===''||$p['ubicacion']==='')throw new InvalidArgumentException('Selecciona servicio y ubicación.');
    if($p['servicio']==='Renta de Capillas')$p['tipoAtaud']='';
    elseif($p['tipoAtaud']==='')throw new InvalidArgumentException('Selecciona el tipo de ataúd o urna.');
    if($p['servicio']==='Cremación Directa (sin velación)'||$p['ubicacion']==='Domicilio')$p['tiempoCapillas']='';
    elseif($p['tiempoCapillas']==='')throw new InvalidArgumentException('Selecciona la duración.');
    $serviceCodes=['Inhumación'=>'VI','Cremación'=>'VC','Cremación Directa (con velación)'=>'CD','Cremación Directa (sin velación)'=>'CD','Inhumación Directa'=>'ID','Renta de Capillas'=>'RENTCAP','Velación a Domicilio'=>'VD'];
    $coffinCodes=['Ataud Madera Basico'=>'ATMADBA','Ataud Madera de Lujo'=>'ATMADLX','Ataud Madera Exclusivo'=>'ATMADEX','Ataud Metalico Basico'=>'ATMETBA','Ataud Metalico Exclusivo'=>'ATMETEX','Ataud Metalico Intermedio'=>'ATMETEX','Ataud Metalico Jumbo'=>'ATMETEX','Urna Basica'=>'URNABAS','Urna Madera'=>'URNABAS','Urna Madera RA'=>'URNABAS','Urna Marmol'=>'URNABAS'];
    $p['codigoServicio']=$serviceCodes[$p['servicio']]??'';
    $p['codigoAtaud']=$coffinCodes[$p['tipoAtaud']]??'';
    $p['numeroServicio']='QA-'.strtoupper($id);
    $p['referencia']=implode(' - ',array_values(array_filter([$p['codigoServicio'],$p['codigoAtaud'],$p['numeroServicio']],static fn($v)=>$v!=='')));
    $p['modoPrueba']=true;
    return $p;
}
function rsqa_assert_db(PDO $pdo,bool $lock=false):void{
    if($pdo->query('SELECT DATABASE()')->fetchColumn()!=='juanpab1_inventarios_qa')throw new RuntimeException('Base de captura QA no autorizada.');
    $m=$pdo->query("SELECT meta_key,meta_value FROM inv_meta WHERE meta_key IN ('environment','schema_version','inventory_initialized') ORDER BY meta_key".($lock?' FOR UPDATE':''))->fetchAll(PDO::FETCH_KEY_PAIR);
    if(($m['environment']??null)!=='qa'||($m['schema_version']??null)!=='1'||($m['inventory_initialized']??null)!=='0')throw new RuntimeException('Captura QA bloqueada.');
}
function rsqa_record(PDO $pdo,string $id):?array{
    rsqa_validate_id($id);
    $prefix=RSQA_LOCAL_PREFIX.$id.'_';
    $q=$pdo->prepare('SELECT meta_key,meta_value FROM inv_meta WHERE LEFT(meta_key,'.strlen($prefix).')=?');$q->execute([$prefix]);$f=[];
    foreach($q->fetchAll(PDO::FETCH_KEY_PAIR) as $k=>$v)$f[substr($k,strlen($prefix))]=$v;
    if(!$f)return null;
    $keys=['actor','at','hash','servicio','tipoAtaud','ubicacion','tiempoCapillas'];
    if(count($f)!==count($keys)||array_diff($keys,array_keys($f))||!filter_var($f['actor'],FILTER_VALIDATE_EMAIL)||$f['at']==='')throw new RuntimeException('Registro local QA incompleto.');
    $p=rsqa_capture_payload($id,$f);
    $hash=hash('sha256',json_encode([$p,$f['actor']],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    if(!hash_equals($f['hash'],$hash))throw new RuntimeException('Registro local QA no concilia.');
    return ['id'=>$id,'payload'=>$p,'actor'=>$f['actor'],'at'=>$f['at'],'hash'=>$hash];
}
function rsqa_register(PDO $pdo,string $id,array $input,string $actor):array{
    $actor=strtolower(trim($actor));
    if(!filter_var($actor,FILTER_VALIDATE_EMAIL)||strlen($actor)>254)throw new InvalidArgumentException('Capturista no autorizado.');
    $p=rsqa_capture_payload($id,$input);
    $hash=hash('sha256',json_encode([$p,$actor],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    $pdo->beginTransaction();
    try{
        rsqa_assert_db($pdo,true);$old=rsqa_record($pdo,$id);
        if($old){
            if(!hash_equals($old['hash'],$hash))throw new InvalidArgumentException('El folio ya se confirmó con otros datos; usa un nuevo registro QA.');
            $pdo->commit();return ['record'=>$old,'created'=>false];
        }
        $at=gmdate('c');$f=['actor'=>$actor,'at'=>$at,'hash'=>$hash];
        foreach(array_keys(rsqa_choices()) as $k)$f[$k]=$p[$k];
        $q=$pdo->prepare('INSERT INTO inv_meta (meta_key,meta_value) VALUES (?,?)');
        foreach($f as $k=>$v)$q->execute([RSQA_LOCAL_PREFIX.$id.'_'.$k,$v]);
        $record=rsqa_record($pdo,$id);
        if(!$record)throw new RuntimeException('No se confirmó el registro local QA.');
        $pdo->commit();return ['record'=>$record,'created'=>true];
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function rsqa_confirmed_event(array $record):array{
    $id=$record['id'];rsqa_validate_id($id);
    return rs_inventory_qa_build_event($id,'capillas_qa',$record['payload']);
}
function rsqa_emit(PDO $pdo,string $id,string $actor,?callable $transport=null):array{
    rsqa_assert_db($pdo);$record=rsqa_record($pdo,$id);
    if(!$record||$record['actor']!==strtolower(trim($actor)))throw new RuntimeException('Registro QA no disponible para este usuario.');
    return rs_inventory_qa_dispatch(rsqa_confirmed_event($record),$record['actor'],$transport);
}
