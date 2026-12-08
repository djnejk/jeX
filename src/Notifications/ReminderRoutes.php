<?php
declare(strict_types=1);
namespace App\Notifications;
use App\Core\Validator;
trait ReminderRoutes
{
    private function registerReminderRoutes():void
    {
        $service=new ReminderService($this->db,$this->config);
        $this->router->add('GET','/api/v1/settings/reminder-defaults',function(){
            $this->json(['data'=>(new ReminderDefaults($this->db))->get($this->owner())]);
        });
        $this->router->add('PATCH','/api/v1/settings/reminder-defaults',function(){
            $u=$this->owner();$this->json(['data'=>(new ReminderDefaults($this->db))->save($this->input(),$u)]);
        });
        $this->router->add('GET','/api/v1/settings/notifications',function(){
            $this->json(['data'=>(new NotificationPreferences($this->db))->list($this->owner()),'channels'=>['email'=>(bool)$this->config['smtp']['enabled'],'push'=>(bool)$this->config['wirepusher']['enabled']]]);
        });
        $this->router->add('PATCH','/api/v1/settings/notifications',function(){
            $u=$this->owner();$this->json(['data'=>(new NotificationPreferences($this->db))->save($this->input(),$u)]);
        });
        $this->router->add('GET','/api/v1/tasks/{id}/reminders',function($p)use($service){$this->json(['data'=>$service->list((int)$p['id'],$this->owner()),'channels'=>['email'=>(bool)$this->config['smtp']['enabled'],'push'=>(bool)$this->config['wirepusher']['enabled']]]);});
        $this->router->add('POST','/api/v1/tasks/{id}/reminders',function($p)use($service){$u=$this->owner();$this->json(['data'=>$service->save((int)$p['id'],$this->input(),$u)],201);});
        $this->router->add('PATCH','/api/v1/tasks/{id}/reminders/{reminder}',function($p)use($service){$u=$this->owner();$this->json(['data'=>$service->save((int)$p['id'],$this->input(),$u,(int)$p['reminder'])]);});
        $this->router->add('DELETE','/api/v1/tasks/{id}/reminders/{reminder}',function($p)use($service){$u=$this->owner();$i=$this->input();$service->cancel((int)$p['id'],(int)$p['reminder'],Validator::integer($i['version']??0,'version',1,PHP_INT_MAX),$u);$this->json(['data'=>['cancelled'=>true]]);});
    }
}
