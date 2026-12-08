<?php
declare(strict_types=1);
namespace App\Calendar;
use App\Core\Validator;
trait CalendarRoutes
{
    private function registerCalendarRoutes():void
    {
        $calendar=new CalendarService($this->db,$this->config);
        $this->router->add('GET','/calendar',function(){$this->page('/calendar');});
        $this->router->add('GET','/calendar/feed/{token}.ics',function($p)use($calendar){$ics=$calendar->feed($p['token']);header('Content-Type: text/calendar; charset=utf-8');header('Content-Disposition: inline; filename="jex.ics"');echo $ics;});
        $this->router->add('GET','/api/v1/calendar',function()use($calendar){$u=$this->owner();$sources=isset($_GET['sources'])?explode(',',Validator::text($_GET['sources'],'sources',100)):CalendarService::SOURCES;$this->json(['data'=>$calendar->aggregate(Validator::text($_GET['from']??'','from',10),Validator::text($_GET['to']??'','to',10),$sources,$u)]);});
        $this->router->add('POST','/api/v1/calendar/events',function()use($calendar){$u=$this->owner();$this->json(['data'=>$calendar->save($this->input(),$u)],201);});
        $this->router->add('GET','/api/v1/calendar/events/{id}',function($p)use($calendar){$this->json(['data'=>$calendar->event((int)$p['id'],$this->owner())]);});
        $this->router->add('PATCH','/api/v1/calendar/events/{id}',function($p)use($calendar){$u=$this->owner();$this->json(['data'=>$calendar->save($this->input(),$u,(int)$p['id'])]);});
        $this->router->add('GET','/api/v1/calendar/feeds',function()use($calendar){$this->json(['data'=>$calendar->feeds($this->owner())]);});
        $this->router->add('POST','/api/v1/calendar/feeds',function()use($calendar){$u=$this->owner();$this->json(['data'=>$calendar->createFeed($this->input(),$u)],201);});
        $this->router->add('POST','/api/v1/calendar/feeds/{id}/control',function($p)use($calendar){$u=$this->owner();$i=$this->input();$this->json(['data'=>$calendar->controlFeed((int)$p['id'],Validator::choice($i['action']??'',['rotate','revoke'],'action'),$u)]);});
    }
}
