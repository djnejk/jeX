<?php
declare(strict_types=1);
namespace App\Billing;
use App\Core\{Database,HttpError,Validator as V};
use App\Workspace\{WorkspaceRepository,WorkspaceService};
final class InvoiceRefundService
{
    public function __construct(private Database $db,private array $config,private string $root){}
    public function create(int $invoice,array $input,array $user):array
    {
        $owner=WorkspaceService::requireOwner($user);$amount=Decimal::parse($input['amount']??'',2,PHP_INT_MAX);if(!$amount)throw new HttpError(422,'Vratka musí být kladná.');$date=V::date($input['paid_on']??null,'paid_on')??throw new HttpError(422,'Vyplňte datum skutečného vrácení.');$today=(new \DateTimeImmutable('today',new \DateTimeZone('Europe/Prague')))->format('Y-m-d');if($date>$today)throw new HttpError(422,'Skutečná vratka nesmí být v budoucnosti.');$method=V::choice($input['method']??'bank',['bank','cash','card','other'],'method');$note=V::text($input['note']??'','note',2000,false);$key=V::text($input['idempotency_key']??'','idempotency_key',64);if(!preg_match('/\A[a-zA-Z0-9_-]{16,64}\z/D',$key))throw new HttpError(422,'Chybí identifikátor vrácení.');
        return $this->db->transaction(function()use($invoice,$owner,$user,$amount,$date,$method,$note,$key){
            $row=$this->db->one('SELECT id,issue_date FROM invoices WHERE id=? AND owner_id=?'.($this->db->isMysql()?' FOR UPDATE':''),[$invoice,$owner])??throw new HttpError(404,'Faktura nebyla nalezena.');$old=$this->db->one('SELECT * FROM invoice_refunds WHERE owner_id=? AND idempotency_key=?',[$owner,$key]);if($old){if((int)$old['invoice_id']!==$invoice||(int)$old['amount_minor']!==$amount||$old['paid_on']!==$date||$old['method']!==$method||$old['note']!==$note)throw new HttpError(409,'Identifikátor už patří jiné vratce.');return ['id'=>(int)$old['id'],'invoice_id'=>$invoice];}
            $detail=(new InvoiceService($this->db,$this->config,$this->root))->detail($invoice,$user);if($date<$row['issue_date']||$amount>$detail['overpaid_minor'])throw new HttpError(422,'Vratka musí odpovídat skutečnému přeplatku a nesmí předcházet faktuře.');
            $this->db->run('INSERT INTO invoice_refunds(invoice_id,owner_id,amount_minor,paid_on,method,note,idempotency_key,created_at) VALUES(?,?,?,?,?,?,?,?)',[$invoice,$owner,$amount,$date,$method,$note,$key,Database::now()]);$id=(int)$this->db->pdo->lastInsertId();$this->touch($invoice,$owner);(new WorkspaceRepository($this->db))->activity($owner,'invoice.refund','invoices',$invoice,'Evidováno skutečné vrácení peněz');return ['id'=>$id,'invoice_id'=>$invoice];
        });
    }
    public function reverse(int $invoice,int $refund,string $reason,array $user):void
    {
        $owner=WorkspaceService::requireOwner($user);$reason=V::text($reason,'reason',2000);$this->db->transaction(function()use($invoice,$refund,$reason,$owner){if(!$this->db->one('SELECT id FROM invoices WHERE id=? AND owner_id=?'.($this->db->isMysql()?' FOR UPDATE':''),[$invoice,$owner]))throw new HttpError(404,'Faktura nebyla nalezena.');if($this->db->run('UPDATE invoice_refunds SET reversed_at=?,reversal_reason=? WHERE id=? AND invoice_id=? AND owner_id=? AND reversed_at IS NULL',[Database::now(),$reason,$refund,$invoice,$owner])->rowCount()!==1)throw new HttpError(409,'Vratka neexistuje nebo je již stornovaná.');$this->touch($invoice,$owner);(new WorkspaceRepository($this->db))->activity($owner,'invoice.refund_reversed','invoices',$invoice,'Storno chybně evidované vratky');});
    }
    private function touch(int $invoice,int $owner):void{$this->db->run('UPDATE invoices SET updated_at=?,version=version+1 WHERE id=? AND owner_id=?',[Database::now(),$invoice,$owner]);}
}
