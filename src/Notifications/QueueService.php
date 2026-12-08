<?php
declare(strict_types=1);
namespace App\Notifications;
use App\Core\{Database,HttpError,Validator};
final class QueueService
{
    public function __construct(private Database $db,private array $config,private array $transports=[]){}
    private function key():string
    {
        $key=$this->config['app']['key'];
        if(!is_string($key)||!preg_match('/^[a-f0-9]{64}$/iD',$key))throw new \RuntimeException('A 32-byte hex application key is required.');
        return hex2bin($key);
    }
    private function encrypt(array $payload):string
    {
        $nonce=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce.sodium_crypto_secretbox(json_encode($payload,JSON_THROW_ON_ERROR),$nonce,$this->key()));
    }
    private function decrypt(string $payload):array
    {
        $raw=base64_decode($payload,true);if($raw===false||strlen($raw)<SODIUM_CRYPTO_SECRETBOX_NONCEBYTES)throw new DeliveryError('PAYLOAD_INVALID',false);
        $plain=sodium_crypto_secretbox_open(substr($raw,SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),substr($raw,0,SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),$this->key());
        if($plain===false)throw new DeliveryError('PAYLOAD_DECRYPT_FAILED',false);
        return json_decode($plain,true,32,JSON_THROW_ON_ERROR);
    }
    // Caller may use this method inside its own domain transaction.
    public function enqueue(int $user,string $channel,string $type,array $payload,string $dedupe,int $priority=0): int
    {
        Validator::choice($channel,['email','push'],'channel');
        $conflict=$this->db->isMysql()?' ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)':' ON CONFLICT(dedupe_key) DO NOTHING';
        $this->db->run("INSERT INTO notification_jobs (user_id,channel,type,payload,dedupe_key,priority,max_attempts,available_at,created_at) VALUES (?,?,?,?,?,?,?,?,?)$conflict",[$user,$channel,$type,$this->encrypt($payload),$dedupe,$priority,$this->config['queue']['max_attempts'],Database::now(),Database::now()]);
        return (int)$this->db->run('SELECT id FROM notification_jobs WHERE dedupe_key=?',[$dedupe])->fetchColumn();
    }
    public function reserve():?array
    {
        return $this->db->transaction(function(){
            $job=$this->db->one("SELECT * FROM notification_jobs WHERE status IN ('pending','retry') AND available_at<=? AND attempts<max_attempts ORDER BY priority DESC,id LIMIT 1".($this->db->isMysql()?' FOR UPDATE SKIP LOCKED':''),[Database::now()]);
            if(!$job)return null;
            $token=bin2hex(random_bytes(32));$until=gmdate('Y-m-d H:i:s',time()+$this->config['queue']['lease_seconds']);
            $this->db->run("UPDATE notification_jobs SET status='processing',attempts=attempts+1,lease_token=?,locked_until=? WHERE id=?",[$token,$until,$job['id']]);
            $job['lease_token']=$token;$job['attempts']=(int)$job['attempts']+1;return $job;
        });
    }
    public function work():int
    {
        $count=0;$deadline=microtime(true)+$this->config['queue']['max_runtime'];
        while($count<$this->config['queue']['batch_size']&&microtime(true)<$deadline&&($job=$this->reserve())) {
            $error=null;
            try {
                $payload=$this->decrypt($job['payload']);
                if($job['type']==='client_communication') {
                    // Legacy jobs have no entity scope to reauthorize after a grant change.
                    $this->db->run("UPDATE notification_jobs SET status='cancelled',finished_at=?,last_error='LEGACY_SCOPE_UNAVAILABLE',lease_token=NULL,locked_until=NULL WHERE id=? AND lease_token=? AND status='processing'",[Database::now(),$job['id'],$job['lease_token']]);
                    $count++;continue;
                }
                if(in_array($job['type'],['task_reminder','event_notification','client_invitation'],true)) {
                    $source=match($job['type']){'task_reminder'=>new ReminderService($this->db,$this->config),'client_invitation'=>new \App\Portal\InvitationService($this->db,$this->config),default=>new EventNotifications($this->db,$this->config)};
                    $current=$source->delivery($payload,(int)$job['user_id'],$job['channel']);
                    if($current===null){
                        $this->db->run("UPDATE notification_jobs SET status='cancelled',finished_at=?,lease_token=NULL,locked_until=NULL WHERE id=? AND lease_token=? AND status='processing'",[Database::now(),$job['id'],$job['lease_token']]);
                        $count++;continue;
                    }
                    $payload=$current;
                }
                if($job['type']==='invoice') {
                    $invoice=$this->db->one('SELECT id FROM invoices WHERE id=? AND owner_id=? AND state=?',[$payload['invoice_id']??0,$job['user_id'],'issued']);
                    if(!$invoice)throw new DeliveryError('INVOICE_NOT_ISSUED',false);
                    $archive=(new \App\Billing\InvoiceService($this->db,$this->config,dirname(__DIR__,2)))->pdf((int)$invoice['id'],['id'=>(int)$job['user_id'],'role'=>'owner']);
                    $payload['attachment_bytes']=$archive['bytes'];$payload['attachment_name']=$archive['filename'];
                }
                if($job['type']==='invoice_correction'){$archive=(new \App\Billing\InvoiceCorrectionService($this->db,$this->config,dirname(__DIR__,2)))->pdf((int)($payload['invoice_id']??0),(int)$job['user_id'],isset($payload['correction_id'])?(int)$payload['correction_id']:null);$payload['attachment_bytes']=$archive['bytes'];$payload['attachment_name']=$archive['filename'];}
                if(isset($payload['expires_at'])&&$payload['expires_at']<Database::now())throw new DeliveryError('MESSAGE_EXPIRED',false);
                $transport=$this->transports[$job['channel']]??throw new DeliveryError('TRANSPORT_UNAVAILABLE',false);
                $transport->send($payload);
            } catch(DeliveryError $e){$error=$e;}catch(\Throwable){$error=new DeliveryError('DELIVERY_UNEXPECTED_ERROR');}
            $this->finish($job,$error);$count++;
        }
        return $count;
    }
    private function finish(array $job,?DeliveryError $error):void
    {
        $this->db->transaction(function()use($job,$error){
            $status='sent';$available=Database::now();
            if($error){$status=$error->retryable&&$job['attempts']<(int)$job['max_attempts']?'retry':'failed';$delays=$this->config['queue']['retry_delays'];$available=gmdate('Y-m-d H:i:s',time()+$delays[min($job['attempts']-1,count($delays)-1)]);}
            $updated=$this->db->run('UPDATE notification_jobs SET status=?,available_at=?,lease_token=NULL,locked_until=NULL,finished_at=?,last_error=? WHERE id=? AND lease_token=? AND status=?',[$status,$available,in_array($status,['sent','failed'],true)?Database::now():null,$error?->safeCode,$job['id'],$job['lease_token'],'processing']);
            if($updated->rowCount()) {
                $this->db->run('INSERT INTO notification_delivery_attempts (job_id,attempt,result,error_code,created_at) VALUES (?,?,?,?,?)',[$job['id'],$job['attempts'],$status,$error?->safeCode,Database::now()]);
                \App\Core\Logger::write(dirname(__DIR__,2),'delivery',$error?'warning':'info','Delivery attempt finished',['job_id'=>$job['id'],'user_id'=>$job['user_id'],'attempt'=>$job['attempts'],'status'=>$status,'channel'=>$job['channel'],'code'=>$error?->safeCode]);
                if($status==='failed') {
                    $prefix=$this->db->isMysql()?'INSERT IGNORE':'INSERT OR IGNORE';
                    $this->db->run("$prefix INTO inbox_items(user_id,event_key,title,body,target_path,created_at) VALUES(?,?,?,?,?,?)",[$job['user_id'],'queue-failed:'.$job['id'],'Zprávu se nepodařilo doručit','Notifikační úloha skončila chybou '.$error->safeCode.'. Podrobnosti najdete v nastavení.','/settings',Database::now()]);
                }
            }
        });
    }
    public function recover():int
    {
        return $this->db->run("UPDATE notification_jobs SET status=CASE WHEN attempts>=max_attempts THEN 'failed' ELSE 'retry' END,finished_at=CASE WHEN attempts>=max_attempts THEN ? ELSE NULL END,lease_token=NULL,locked_until=NULL,last_error='LEASE_EXPIRED',available_at=? WHERE status='processing' AND locked_until<?",[Database::now(),Database::now(),Database::now()])->rowCount();
    }
    public function list(int $user):array
    {
        return $this->db->all('SELECT id,channel,type,priority,status,attempts,max_attempts,available_at,created_at,finished_at,last_error FROM notification_jobs WHERE user_id=? ORDER BY id DESC LIMIT 100',[$user]);
    }
    public function page(int $user,array $filters=[]):array
    {
        $where=['user_id=?'];$args=[$user];
        if(($filters['status']??'')!==''){$where[]='status=?';$args[]=\App\Core\Validator::choice($filters['status'],['pending','retry','processing','sent','failed','cancelled'],'status');}
        if(($filters['channel']??'')!==''){$where[]='channel=?';$args[]=\App\Core\Validator::choice($filters['channel'],['email','push'],'channel');}
        $type=\App\Core\Validator::text($filters['type']??'','type',80,false);if($type!==''){$where[]='type=?';$args[]=$type;}
        $size=\App\Core\Validator::integer($filters['per_page']??25,'per_page',1,100);$sql=implode(' AND ',$where);$total=(int)$this->db->run('SELECT COUNT(*) FROM notification_jobs WHERE '.$sql,$args)->fetchColumn();$pages=(int)ceil($total/$size);$page=min(\App\Core\Validator::integer($filters['page']??1,'page',1,1000000),max(1,$pages));$offset=($page-1)*$size;
        return ['data'=>$this->db->all("SELECT id,channel,type,priority,status,attempts,max_attempts,available_at,created_at,finished_at,last_error FROM notification_jobs WHERE $sql ORDER BY id DESC LIMIT $size OFFSET $offset",$args),'meta'=>['total'=>$total,'page'=>$page,'pages'=>$pages,'per_page'=>$size]];
    }
    public function attempts(int $id,int $user,array $filters=[]):array
    {
        if(!$this->db->one('SELECT id FROM notification_jobs WHERE id=? AND user_id=?',[$id,$user]))throw new HttpError(404,'Úloha nebyla nalezena.');
        $total=(int)$this->db->run('SELECT COUNT(*) FROM notification_delivery_attempts WHERE job_id=?',[$id])->fetchColumn();$pages=(int)ceil($total/50);$page=min(\App\Core\Validator::integer($filters['page']??1,'page',1,1000000),max(1,$pages));$offset=($page-1)*50;
        return ['data'=>$this->db->all("SELECT attempt,result,error_code,created_at FROM notification_delivery_attempts WHERE job_id=? ORDER BY id DESC LIMIT 50 OFFSET $offset",[$id]),'meta'=>['total'=>$total,'page'=>$page,'pages'=>$pages,'per_page'=>50]];
    }
    public function control(int $id,int $user,string $action):void
    {
        if($action==='retry')$result=$this->db->run("UPDATE notification_jobs SET status='pending',attempts=0,last_error=NULL,available_at=?,finished_at=NULL WHERE id=? AND user_id=? AND status='failed'",[Database::now(),$id,$user]);
        elseif($action==='cancel')$result=$this->db->run("UPDATE notification_jobs SET status='cancelled',finished_at=? WHERE id=? AND user_id=? AND status IN ('pending','retry')",[Database::now(),$id,$user]);
        else throw new HttpError(422,'Neplatná akce.');
        if(!$result->rowCount())throw new HttpError(409,'Úlohu nelze v tomto stavu změnit.');
    }
}
