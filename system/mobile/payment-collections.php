<?php
declare(strict_types=1);
function jm_mobile_collection_ready(PDO $db): void {
 static $ok=false; if($ok)return;
 $ok=(bool)jm_mobile_query($db,"SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tbl_mobile_payment_collections'")->fetchColumn();
 if(!$ok)respond(503,['error'=>'PAYMENT_COLLECTION_MIGRATION_REQUIRED']);
}
function jm_mobile_collection_list(PDO $db,array $session,string $filter='all'): array {
 jm_mobile_collection_ready($db); $a=jm_app_actor($db,$session);
 if(!in_array($a['role'],['admin','reseller'],true))respond(403,['error'=>'FORBIDDEN']);
 if(!in_array($filter,['all','admin','reseller'],true))$filter='all';
 $where=[];$p=[];
 if($a['role']==='reseller'){$where[]='p.owner_type=? AND p.reseller_id=?';$p[]='reseller';$p[]=(int)$a['reseller_id'];}
 else if($filter==='admin'){$where[]="p.owner_type='admin'";}
 else if($filter==='reseller'){$where[]="p.owner_type='reseller'";}
 $sql="SELECT p.id,p.owner_type,p.reseller_id,p.customer_id,c.username,c.fullname,p.amount,p.payment_method,p.reference,p.note,p.status,p.created_at FROM tbl_mobile_payment_collections p JOIN tbl_customers c ON c.id=p.customer_id";
 if($where)$sql.=' WHERE '.implode(' AND ',$where);
 $sql.=' ORDER BY p.id DESC LIMIT 100';
 $rows=jm_mobile_query($db,$sql,$p)->fetchAll(PDO::FETCH_ASSOC);
 return ['items'=>$rows,'count'=>count($rows),'filter'=>$filter,'note'=>'Recorded collections only; not gateway verification and do not trigger recharge.'];
}
function jm_mobile_collection_create(PDO $db,array $session,array $in): array {
 jm_mobile_collection_ready($db);$a=jm_app_actor($db,$session);
 if(!in_array($a['role'],['admin','reseller'],true))respond(403,['error'=>'FORBIDDEN']);
 $cid=(int)($in['customer_id']??0);$raw=$in['amount']??null;
 if(!is_numeric($raw))respond(400,['error'=>'INVALID_AMOUNT']);$amount=round((float)$raw,2);
 $method=strtolower(trim((string)($in['payment_method']??'')));$key=trim((string)($in['idempotency_key']??''));
 $ref=trim((string)($in['reference']??''));$note=trim((string)($in['note']??''));
 if($cid<1||$amount<=0||$amount>10000000||!preg_match('/^[A-Za-z0-9_-]{16,80}$/',$key)||!in_array($method,['cash','bkash','nagad','rocket','bank','other'],true)||mb_strlen($ref)>120||mb_strlen($note)>500)respond(400,['error'=>'INVALID_COLLECTION_DATA']);
 $c=jm_mobile_query($db,'SELECT id,reseller_id FROM tbl_customers WHERE id=? LIMIT 1',[$cid])->fetch(PDO::FETCH_ASSOC);
 if(!$c)respond(404,['error'=>'CUSTOMER_NOT_FOUND']);
 $rid=$c['reseller_id']===null?null:(int)$c['reseller_id'];
 if($a['role']==='reseller'&&$rid!==(int)$a['reseller_id'])respond(403,['error'=>'CUSTOMER_NOT_OWNED']);
 $type=$a['role'];
 try{
  jm_mobile_query($db,'INSERT INTO tbl_mobile_payment_collections(idempotency_key,owner_type,owner_user_id,reseller_id,customer_id,amount,payment_method,reference,note) VALUES(?,?,?,?,?,?,?,?,?)',[$key,$type,(int)$a['id'],$rid,$cid,number_format($amount,2,'.',''),$method,$ref!==''?$ref:null,$note!==''?$note:null]);
  $id=(int)$db->lastInsertId();
 }catch(PDOException $e){
  if((string)$e->getCode()==='23000'){
   $old=jm_mobile_query($db,'SELECT id,owner_type,owner_user_id,customer_id,amount,payment_method FROM tbl_mobile_payment_collections WHERE idempotency_key=? LIMIT 1',[$key])->fetch(PDO::FETCH_ASSOC);
   if($old&&(int)$old['owner_user_id']===(int)$a['id']&&$old['owner_type']===$type&&(int)$old['customer_id']===$cid&&(float)$old['amount']===$amount&&$old['payment_method']===$method)return ['id'=>(int)$old['id'],'duplicate'=>true,'status'=>'collected'];
   respond(409,['error'=>'IDEMPOTENCY_KEY_CONFLICT']);
  }throw $e;
 }
 return ['id'=>$id,'duplicate'=>false,'status'=>'collected','customer_id'=>$cid,'amount'=>number_format($amount,2,'.',''),'note'=>'Collection recorded only; no recharge was performed.'];
}
