<?php
declare(strict_types=1);
namespace App\Billing;
trait ProjectFinanceRoutes
{
    private function registerProjectFinanceRoutes():void
    {
        $finance=new ProjectFinanceService($this->db,$this->config,$this->root);
        $this->router->add('GET','/api/v1/projects/{id}/finance',function($p)use($finance){$this->json(['data'=>$finance->list((int)$p['id'],$this->owner(),$_GET)]);});
        $this->router->add('POST','/api/v1/projects/{id}/billing-items',function($p)use($finance){$u=$this->owner();$this->json(['data'=>$finance->saveItem((int)$p['id'],$this->input(),$u)],201);});
        $this->router->add('PATCH','/api/v1/projects/{id}/billing-items/{item}',function($p)use($finance){$u=$this->owner();$this->json(['data'=>$finance->saveItem((int)$p['id'],$this->input(),$u,(int)$p['item'])]);});
        $this->router->add('POST','/api/v1/projects/{id}/costs',function($p)use($finance){$u=$this->owner();$this->json(['data'=>$finance->saveCost((int)$p['id'],$this->input(),$u)],201);});
        $this->router->add('PATCH','/api/v1/projects/{id}/costs/{item}',function($p)use($finance){$u=$this->owner();$this->json(['data'=>$finance->saveCost((int)$p['id'],$this->input(),$u,(int)$p['item'])]);});
        $this->router->add('POST','/api/v1/projects/{id}/invoice-items',function($p)use($finance){$u=$this->owner();$this->json(['data'=>$finance->invoice((int)$p['id'],$this->input(),$u)],201);});
    }
}
