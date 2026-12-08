<?php
declare(strict_types=1);
namespace App\Notifications;
use App\Core\Database;

final class OverdueService
{
    public function __construct(private Database $db,private array $config){}
    public static function taskKey(array $task):string{return 'task-overdue:'.$task['id'].':'.hash('sha256',($task['due_at']??'').'|'.($task['due_date']??''));}
    public static function invoiceKey(array $invoice):string{return 'invoice-overdue:'.$invoice['id'].':'.hash('sha256',$invoice['due_date']);}
    private function today(string $now):string{return (new \DateTimeImmutable($now,new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('Europe/Prague'))->format('Y-m-d');}
    private function taskOverdue(array $task,string $now):bool
    {
        return !in_array($task['status'],['done','cancelled'],true)&&($task['due_at']?$task['due_at']<$now:($task['due_date']&&$task['due_date']<$this->today($now)));
    }
    public function process(string $kind,int $limit=100,?string $now=null):int
    {
        if(!in_array($kind,['tasks','invoices'],true))throw new \InvalidArgumentException('Unsupported overdue source.');
        $now??=Database::now();$today=$this->today($now);$limit=max(1,min(500,$limit));$count=0;$deadline=microtime(true)+50;
        // Keyset scan advances past already recorded events, so the first batch cannot starve later rows.
        $last=0;
        do{
            if($kind==='tasks')$rows=$this->db->all("SELECT t.* FROM tasks t JOIN users u ON u.id=t.owner_id AND u.active=1 WHERE t.id>? AND t.status NOT IN ('done','cancelled') AND ((t.due_at IS NOT NULL AND t.due_at<?) OR (t.due_at IS NULL AND t.due_date<?)) ORDER BY t.id LIMIT 100",[$last,$now,$today]);
            else $rows=$this->db->all("SELECT i.* FROM invoices i JOIN users u ON u.id=i.owner_id AND u.active=1 WHERE i.id>? AND i.state='issued' AND i.due_date<? AND (i.total_minor-i.corrected_minor)>(COALESCE((SELECT SUM(p.amount_minor) FROM invoice_payments p WHERE p.invoice_id=i.id AND p.reversed_at IS NULL),0)-COALESCE((SELECT SUM(r.amount_minor) FROM invoice_refunds r WHERE r.invoice_id=i.id AND r.reversed_at IS NULL),0)) ORDER BY i.id LIMIT 100",[$last,$today]);
            foreach($rows as$row){
                $last=(int)$row['id'];$key=$kind==='tasks'?self::taskKey($row):self::invoiceKey($row);
                if($this->db->one('SELECT event_key FROM notification_events WHERE user_id=? AND event_key=?',[$row['owner_id'],$key]))continue;
                $created=$this->db->transaction(function()use($kind,$row,$now){
                    $table=$kind==='tasks'?'tasks':'invoices';$current=$this->db->one("SELECT * FROM $table WHERE id=?".($this->db->isMysql()?' FOR UPDATE':''),[$row['id']]);
                    $type=$kind==='tasks'?'task_overdue':'invoice_overdue';$key=$kind==='tasks'?self::taskKey($current):self::invoiceKey($current);
                    if(!$this->relevant($type,$key,(int)$current['owner_id'],$now))return false;
                    if($this->db->one('SELECT event_key FROM notification_events WHERE user_id=? AND event_key=?',[$current['owner_id'],$key]))return false;
                    (new EventNotifications($this->db,$this->config))->emit((int)$current['owner_id'],$type,$key,$kind==='tasks'?'Úkol po termínu':'Faktura po splatnosti',$kind==='tasks'?$current['title']:'Faktura '.$current['number'],$kind==='tasks'?'/tasks/'.$current['id']:'/invoices/'.$current['id']);return true;
                });
                if($created)$count++;
                if($count>=$limit||microtime(true)>$deadline)break 2;
            }
        }while(count($rows)===100&&microtime(true)<$deadline);
        return $count;
    }
    public function relevant(string $type,string $key,int $owner,?string $now=null):bool
    {
        $now??=Database::now();
        if(!preg_match('/^(task|invoice)-overdue:([1-9][0-9]*):[a-f0-9]{64}$/D',$key,$m))return false;
        if($type==='task_overdue'&&$m[1]==='task'){
            $task=$this->db->one('SELECT * FROM tasks WHERE id=? AND owner_id=?',[$m[2],$owner]);return $task&&self::taskKey($task)===$key&&$this->taskOverdue($task,$now);
        }
        if($type==='invoice_overdue'&&$m[1]==='invoice'){
            $i=$this->db->one("SELECT i.*,(COALESCE((SELECT SUM(p.amount_minor) FROM invoice_payments p WHERE p.invoice_id=i.id AND p.reversed_at IS NULL),0)-COALESCE((SELECT SUM(r.amount_minor) FROM invoice_refunds r WHERE r.invoice_id=i.id AND r.reversed_at IS NULL),0)) AS paid_minor FROM invoices i WHERE i.id=? AND i.owner_id=?",[$m[2],$owner]);
            return $i&&$i['state']==='issued'&&$i['due_date']<$this->today($now)&&((int)$i['total_minor']-(int)$i['corrected_minor'])>(int)$i['paid_minor']&&self::invoiceKey($i)===$key;
        }
        return false;
    }
}
