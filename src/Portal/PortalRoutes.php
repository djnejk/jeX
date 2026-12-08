<?php
declare(strict_types=1);
namespace App\Portal;

use App\Core\{HttpError,Validator};

trait PortalRoutes
{
    private function registerPortalRoutes(): void
    {
        $portal = new PortalService($this->db,$this->queue,$this->config);
        $invitations=new InvitationService($this->db,$this->config);
        $this->router->add('GET','/api/v1/portal/notifications',function(){
            $this->json(['data'=>['preferences'=>(new \App\Notifications\ClientNotificationPreferences($this->db))->list($this->user()),'email_available'=>(bool)$this->config['smtp']['enabled']]]);
        });
        $this->router->add('PATCH','/api/v1/portal/notifications',function(){
            $u=$this->user();$this->json(['data'=>(new \App\Notifications\ClientNotificationPreferences($this->db))->save($this->input(),$u)]);
        });
        $this->router->add('GET','/api/v1/clients/{id}/invitations',function($p)use($invitations){$this->json($invitations->list((int)$p['id'],$this->owner(),$_GET)+['email_enabled'=>(bool)$this->config['smtp']['enabled']]);});
        $this->router->add('POST','/api/v1/clients/{id}/invitations',function($p)use($invitations){$u=$this->owner();$this->json(['data'=>$invitations->create((int)$p['id'],$this->input(),$u)],201);});
        $this->router->add('POST','/api/v1/invitations/{id}/control',function($p)use($invitations){$u=$this->owner();$i=$this->input();$this->json(['data'=>$invitations->control((int)$p['id'],Validator::choice($i['action']??'',['revoke','resend'],'action'),$i,$u)]);});
        $this->router->add('GET','/accept-invitation',function()use($invitations){
            $error=null;$accepted=false;$preview=null;$token=is_string($_GET['token']??null)?$_GET['token']:'';
            try{$preview=$invitations->preview($token);}catch(HttpError $e){http_response_code($e->status);$error=$e->getMessage();}
            require $this->root.'/templates/invitation.php';
        });
        $this->router->add('POST','/accept-invitation',function()use($invitations){
            $this->csrf();$error=null;$accepted=false;$preview=null;$token=is_string($_POST['token']??null)?$_POST['token']:'';
            try{
                $password=Validator::secret($_POST['password']??'','password',72);$confirmation=Validator::secret($_POST['password_confirmation']??'','password_confirmation',72);
                if(!hash_equals($password,$confirmation))throw new HttpError(422,'Zadaná hesla se neshodují.');
                $invitations->accept($token,$password,$_SERVER['REMOTE_ADDR']??'unknown');$_SESSION['invitation_accepted']=true;header('Location: /invitation-accepted',true,303);return;
            }catch(HttpError $e){http_response_code($e->status);$error=$e->getMessage();try{$preview=$invitations->preview($token);}catch(HttpError){}}
            require $this->root.'/templates/invitation.php';
        });
        $this->router->add('GET','/invitation-accepted',function(){
            if(empty($_SESSION['invitation_accepted'])){header('Location: /login');return;}
            unset($_SESSION['invitation_accepted']);$accepted=true;$error=null;$preview=null;$token='';require $this->root.'/templates/invitation.php';
        });
        foreach (['/portal','/portal/projects/{id}'] as $path) $this->router->add('GET',$path,function ($params) {
            $user=$this->auth->current(); if (!$user) { header('Location: /login'); return; }
            $projectId=(int)($params['id']??0); $shared=false; $config=$this->config; require $this->root.'/templates/portal.php';
        });
        $this->router->add('GET','/share',function () { $user=null; $projectId=0; $shared=true; $config=$this->config; require $this->root.'/templates/portal.php'; });
        $this->router->add('GET','/api/v1/share',function () use ($portal) { $this->json(['data'=>$portal->shared(Validator::text($_GET['token']??'','token',64),$_GET)]); });
        $this->router->add('GET','/api/v1/portal/projects',function () use ($portal) { $this->json($portal->listProjects($this->user(),$_GET)); });
        $this->router->add('POST','/api/v1/portal/password',function(){$u=$this->user();$i=$this->input();$this->auth->changePassword((int)$u['id'],Validator::secret($i['current_password']??'','current_password'),Validator::secret($i['password']??'','password',72));$this->auth->logout();$this->json(['data'=>['redirect'=>'/login']]);});
        $this->router->add('GET','/portal/invoices/{id}',function($p){$user=$this->auth->current();if(!$user){header('Location: /login');return;}$invoiceId=(int)$p['id'];$projectId=0;$shared=false;$config=$this->config;require $this->root.'/templates/portal.php';});
        $this->router->add('GET','/api/v1/portal/invoices',function()use($portal){$this->json($portal->invoices($this->user(),$_GET));});
        $this->router->add('GET','/api/v1/portal/invoices/{id}',function($p)use($portal){$this->json(['data'=>$portal->invoice((int)$p['id'],$this->user(),$this->root,$_GET)]);});
        $this->router->add('GET','/api/v1/portal/invoices/{id}/correction/pdf',function($p)use($portal){$pdf=$portal->correctionPdf((int)$p['id'],$this->user(),$this->root);header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="'.$pdf['filename'].'"');echo $pdf['bytes'];});
        $this->router->add('GET','/api/v1/portal/invoices/{id}/corrections/{item}/pdf',function($p)use($portal){$pdf=$portal->correctionPdf((int)$p['id'],$this->user(),$this->root,(int)$p['item']);header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="'.$pdf['filename'].'"');echo $pdf['bytes'];});
        $this->router->add('GET','/api/v1/portal/invoices/{id}/pdf',function($p)use($portal){$pdf=$portal->invoicePdf((int)$p['id'],$this->user(),$this->root);header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="'.$pdf['filename'].'"');echo $pdf['bytes'];});
        $this->router->add('PATCH','/api/v1/client-accounts/{id}/billing',function($p)use($portal){$u=$this->owner();$i=$this->input();$portal->setInvoiceAccess((int)$p['id'],(bool)Validator::integer($i['enabled']??-1,'enabled',0,1),$u);$this->json(['data'=>['saved'=>true]]);});
        $this->router->add('GET','/api/v1/portal/projects/{id}/tasks',function($p)use($portal){$this->json($portal->taskChoices((int)$p['id'],$this->user(),$_GET));});
        $this->router->add('GET','/api/v1/portal/projects/{id}',function ($p) use ($portal) { $this->json(['data'=>$portal->project((int)$p['id'],$this->user(),$_GET)]); });
        $this->router->add('GET','/api/v1/portal/inbox',function(){$u=$this->user();$this->json(['data'=>(new PortalInboxService($this->db,$this->config))->list($_GET,$u)]);});
        $this->router->add('GET','/api/v1/clients/{id}/accounts',function ($p) use ($portal) { $this->json(['data'=>$portal->accounts((int)$p['id'],$this->owner())]); });
        $this->router->add('POST','/api/v1/clients/{id}/accounts',function ($p) use ($portal) { $u=$this->owner();$this->json(['data'=>$portal->createAccount((int)$p['id'],$this->input(),$u)],201); });
        $this->router->add('PATCH','/api/v1/client-accounts/{id}',function ($p) use ($portal) {
            $u=$this->owner();$i=$this->input();$active=Validator::integer($i['active']??-1,'active',0,1);$portal->setAccountActive((int)$p['id'],(bool)$active,$u);$this->json(['data'=>['saved'=>true]]);
        });
        $this->router->add('GET','/api/v1/projects/{id}/access',function ($p) use ($portal) { $this->json(['data'=>$portal->access((int)$p['id'],$this->owner())]); });
        $this->router->add('POST','/api/v1/projects/{id}/grants',function ($p) use ($portal) { $u=$this->owner();$portal->grant((int)$p['id'],$this->input(),$u);$this->json(['data'=>['saved'=>true]]); });
        $this->router->add('POST','/api/v1/projects/{id}/sharing',function ($p) use ($portal) { $u=$this->owner();$this->json(['data'=>$portal->createShare((int)$p['id'],$this->input(),$u)],201); });
        $this->router->add('POST','/api/v1/sharing/{id}/control',function ($p) use ($portal) { $u=$this->owner();$i=$this->input();$this->json(['data'=>$portal->controlShare((int)$p['id'],Validator::choice($i['action']??'',['revoke','rotate'],'action'),$u)]); });
        $this->router->add('GET','/api/v1/projects/{id}/comments',function ($p) use ($portal) { $this->json($portal->comments((int)$p['id'],$this->user(),$_GET)); });
        $this->router->add('POST','/api/v1/projects/{id}/comments',function ($p) use ($portal) { $u=$this->user();$this->json(['data'=>$portal->comment((int)$p['id'],$this->input(),$u)],201); });
        $this->router->add('PATCH','/api/v1/projects/{id}/comments/{item}',function ($p) use ($portal) { $u=$this->user();$this->json(['data'=>$portal->comment((int)$p['id'],$this->input(),$u,(int)$p['item'])]); });
        $this->router->add('POST','/api/v1/portal/projects/{id}/requests',function ($p) use ($portal) { $u=$this->user();$this->json(['data'=>$portal->request((int)$p['id'],$this->input(),$u)],201); });
        $this->router->add('GET','/api/v1/projects/{id}/requests',function ($p) use ($portal) { $this->json($portal->requests((int)$p['id'],$this->owner(),$_GET)); });
        $this->router->add('POST','/api/v1/client-requests/{id}/review',function ($p) use ($portal) { $u=$this->owner();$this->json(['data'=>$portal->review((int)$p['id'],$this->input(),$u)]); });
    }
}
