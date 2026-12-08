<?php
declare(strict_types=1);
namespace App\Workspace;
use App\Core\{Database,Pagination};
final class ClientOverviewService
{
    public function __construct(private Database $db){}
    public function get(int $client,array $input,array $user):array
    {
        $owner=WorkspaceService::requireOwner($user);(new WorkspaceRepository($this->db))->find('clients',$client,$owner);
        $finance=$this->db->all("SELECT currency,COUNT(*) AS invoice_count,SUM(total_minor) AS invoiced_minor,SUM(paid_minor) AS paid_minor,SUM(CASE WHEN paid_minor>total_minor THEN paid_minor-total_minor ELSE 0 END) AS refund_due_minor,SUM(CASE WHEN total_minor>paid_minor THEN total_minor-paid_minor ELSE 0 END) AS remaining_minor FROM (SELECT i.currency,(CASE WHEN i.state='void' THEN 0 ELSE i.total_minor-i.corrected_minor END) AS total_minor,(COALESCE((SELECT SUM(p.amount_minor) FROM invoice_payments p WHERE p.invoice_id=i.id AND p.reversed_at IS NULL),0)-COALESCE((SELECT SUM(r.amount_minor) FROM invoice_refunds r WHERE r.invoice_id=i.id AND r.reversed_at IS NULL),0)) AS paid_minor FROM invoices i WHERE i.client_id=? AND i.owner_id=? AND (i.state='issued' OR (i.state='void' AND (COALESCE((SELECT SUM(p.amount_minor) FROM invoice_payments p WHERE p.invoice_id=i.id AND p.reversed_at IS NULL),0)-COALESCE((SELECT SUM(r.amount_minor) FROM invoice_refunds r WHERE r.invoice_id=i.id AND r.reversed_at IS NULL),0))>0))) balances GROUP BY currency",[$client,$owner]);
        $orders=$this->db->all("SELECT status,COUNT(*) AS total FROM projects WHERE client_id=? AND owner_id=? AND type='order' GROUP BY status",[$client,$owner]);
        $services=Pagination::query($this->db,'s.id,s.title,s.amount_minor,s.currency,s.status,s.next_bill_on,s.project_id,p.title AS project_title','FROM recurring_services s JOIN projects p ON p.id=s.project_id AND p.owner_id=s.owner_id WHERE s.client_id=? AND s.owner_id=? AND p.client_id=?',[$client,$owner,$client],'s.id DESC',['page'=>$input['services_page']??1]);
        return ['finance'=>$finance,'orders'=>$orders,'services'=>$services];
    }
}
