<?php
declare(strict_types=1);
namespace App\Billing;
use App\Core\Validator;
trait BillingRoutes
{
    private function registerBillingRoutes():void
    {
        $billing=new InvoiceService($this->db,$this->config,$this->root);
        $this->router->add('GET','/api/v1/billing/overview',function()use($billing){$this->json(['data'=>$billing->overview($this->owner())]);});
        $recurring=new RecurringService($this->db,$this->config,$this->root);
        $this->router->add('GET','/api/v1/projects/{id}/services',function($p)use($recurring){$this->json($recurring->list((int)$p['id'],$this->owner(),$_GET));});
        $this->router->add('POST','/api/v1/projects/{id}/services',function($p)use($recurring){$u=$this->owner();$this->json(['data'=>$recurring->save((int)$p['id'],$this->input(),$u)],201);});
        $this->router->add('GET','/api/v1/services/{id}',function($p)use($recurring){$this->json(['data'=>$recurring->detail((int)$p['id'],$this->owner(),$_GET)]);});
        $this->router->add('PATCH','/api/v1/services/{id}',function($p)use($recurring){$u=$this->owner();$row=$recurring->detail((int)$p['id'],$u);$this->json(['data'=>$recurring->save((int)$row['project_id'],$this->input(),$u,(int)$p['id'])]);});
        foreach(['/invoices','/invoices/{id}']as$path)$this->router->add('GET',$path,function(){$this->page(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH));});
        $this->router->add('GET','/api/v1/settings/billing',function()use($billing){$this->json(['data'=>$billing->preferences($this->owner())]);});
        $this->router->add('PATCH','/api/v1/settings/billing',function()use($billing){$u=$this->owner();$this->json(['data'=>$billing->savePreferences($this->input(),$u)]);});
        $this->router->add('GET','/api/v1/invoices',function()use($billing){$this->json($billing->list($_GET,$this->owner()));});
        $this->router->add('POST','/api/v1/invoices',function()use($billing){$u=$this->owner();$this->json(['data'=>$billing->save($this->input(),$u)],201);});
        $this->router->add('GET','/api/v1/invoices/{id}',function($p)use($billing){$this->json(['data'=>$billing->detail((int)$p['id'],$this->owner(),$_GET)]);});
        $this->router->add('PATCH','/api/v1/invoices/{id}',function($p)use($billing){$u=$this->owner();$this->json(['data'=>$billing->save($this->input(),$u,(int)$p['id'])]);});
        $this->router->add('POST','/api/v1/invoices/{id}/issue',function($p)use($billing){$u=$this->owner();$i=$this->input();$this->json(['data'=>$billing->issue((int)$p['id'],Validator::integer($i['version']??0,'version',1,PHP_INT_MAX),$u)]);});
        $this->router->add('GET','/api/v1/invoices/{id}/pdf',function($p)use($billing){$archive=$billing->pdf((int)$p['id'],$this->owner());header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="'.$archive['filename'].'"');header('Content-Length: '.strlen($archive['bytes']));echo $archive['bytes'];});
        $this->router->add('POST','/api/v1/invoices/{id}/payments',function($p)use($billing){$u=$this->owner();$this->json(['data'=>$billing->pay((int)$p['id'],$this->input(),$u)]);});
        $this->router->add('POST','/api/v1/invoices/{id}/payments/{item}/reverse',function($p)use($billing){$u=$this->owner();$i=$this->input();$this->json(['data'=>$billing->reversePayment((int)$p['id'],(int)$p['item'],Validator::text($i['reason']??'','reason',2000),$u)]);});
        $this->router->add('POST','/api/v1/invoices/{id}/correction',function($p){$u=$this->owner();$this->json(['data'=>(new InvoiceCorrectionService($this->db,$this->config,$this->root))->create((int)$p['id'],$this->input(),$u)],201);});
        $this->router->add('GET','/api/v1/invoices/{id}/correction/pdf',function($p){$u=$this->owner();$pdf=(new InvoiceCorrectionService($this->db,$this->config,$this->root))->pdf((int)$p['id'],(int)$u['id']);header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="'.$pdf['filename'].'"');echo $pdf['bytes'];});
        $this->router->add('POST','/api/v1/invoices/{id}/correction/send',function($p){$u=$this->owner();$this->json(['data'=>['job_id'=>(new InvoiceCorrectionService($this->db,$this->config,$this->root))->send((int)$p['id'],$this->input(),$u)]],201);});
        $this->router->add('GET','/api/v1/invoices/{id}/corrections/{item}/pdf',function($p){$u=$this->owner();$pdf=(new InvoiceCorrectionService($this->db,$this->config,$this->root))->pdf((int)$p['id'],(int)$u['id'],(int)$p['item']);header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="'.$pdf['filename'].'"');echo $pdf['bytes'];});
        $this->router->add('POST','/api/v1/invoices/{id}/refunds',function($p){$u=$this->owner();$this->json(['data'=>(new InvoiceRefundService($this->db,$this->config,$this->root))->create((int)$p['id'],$this->input(),$u)],201);});
        $this->router->add('POST','/api/v1/invoices/{id}/refunds/{item}/reverse',function($p){$u=$this->owner();$i=$this->input();(new InvoiceRefundService($this->db,$this->config,$this->root))->reverse((int)$p['id'],(int)$p['item'],Validator::text($i['reason']??'','reason',2000),$u);$this->json(['data'=>['saved'=>true]]);});
        $this->router->add('POST','/api/v1/invoices/{id}/void',function($p)use($billing){$u=$this->owner();$i=$this->input();$this->json(['data'=>$billing->void((int)$p['id'],Validator::text($i['reason']??'','reason',2000),$u)]);});
        $this->router->add('POST','/api/v1/invoices/{id}/send',function($p)use($billing){$u=$this->owner();$this->json(['data'=>['job_id'=>$billing->send((int)$p['id'],$this->input(),$u)]],201);});
    }
}
