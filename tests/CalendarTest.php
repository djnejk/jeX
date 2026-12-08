<?php
declare(strict_types=1);
namespace Tests;
use App\Auth\AuthService;
use App\Calendar\CalendarService;
use App\Core\{Database,HttpError,Migrator,Router};
use App\Workspace\{WorkspaceRepository,WorkspaceService};
use PHPUnit\Framework\TestCase;
use Sabre\VObject\Reader;
final class CalendarTest extends TestCase
{
    private Database $db;private CalendarService $calendar;private WorkspaceService $work;private array $owner;private string $today;private array $config;
    protected function setUp():void
    {
        $this->config=require dirname(__DIR__).'/config.example.php';$this->config['database']=['driver'=>'sqlite','sqlite_path'=>':memory:'];$this->config['app']['key']=str_repeat('f',64);$this->db=new Database($this->config['database']);(new Migrator($this->db,dirname(__DIR__).'/database/migrations'))->migrate();$this->owner=['id'=>(new AuthService($this->db,$this->config))->seed('calendar-owner-password'),'role'=>'owner'];$this->calendar=new CalendarService($this->db,$this->config);$this->work=new WorkspaceService(new WorkspaceRepository($this->db));$this->today=(new \DateTimeImmutable('today',new \DateTimeZone('Europe/Prague')))->format('Y-m-d');
    }
    private function token(array $feed):string{return basename(parse_url($feed['url'],PHP_URL_PATH),'.ics');}
    public function testAggregationUsesExistingTasksAndRespectsSourceAndOwner():void
    {
        $this->work->save('tasks',['title'=>'Task due','due_date'=>$this->today],$this->owner);$e=$this->calendar->save(['title'=>'Manual event','starts_on'=>$this->today,'all_day'=>1],$this->owner);$to=(new \DateTimeImmutable($this->today))->modify('+1 day')->format('Y-m-d');
        self::assertCount(2,$this->calendar->aggregate($this->today,$to,['tasks','events'],$this->owner));self::assertCount(1,$this->calendar->aggregate($this->today,$to,['tasks'],$this->owner));self::assertCount(1,$this->db->all('SELECT * FROM calendar_events'));
        self::assertSame([],$this->calendar->aggregate($this->today,$to,CalendarService::SOURCES,['id'=>999,'role'=>'owner']));
        try{$this->calendar->event((int)$e['id'],['id'=>999,'role'=>'owner']);self::fail('IDOR');}catch(HttpError $x){self::assertSame(404,$x->status);}
        try{$this->calendar->aggregate($this->today,$to,CalendarService::SOURCES,['id'=>$this->owner['id'],'role'=>'client']);self::fail('Client accessed private calendar');}catch(HttpError $x){self::assertSame(403,$x->status);}
    }
    public function testIcsEscapingFoldingStableUidAndCancellation():void
    {
        $title='Česká událost, středník; '.str_repeat('dlouhý název ',8);$end=(new \DateTimeImmutable($this->today))->modify('+1 day')->format('Y-m-d');$event=$this->calendar->save(['title'=>$title,'starts_on'=>$this->today,'last_day'=>$end,'all_day'=>1,'description'=>'SECRET DESCRIPTION'],$this->owner);
        $feed=$this->calendar->createFeed(['title'=>'My events','sources'=>['events']],$this->owner);$token=$this->token($feed);self::assertNotSame($token,$this->db->run('SELECT token_hash FROM calendar_feeds')->fetchColumn());
        $ics=$this->calendar->feed($token);self::assertStringNotContainsString('SECRET',$ics);self::assertStringContainsString('\\,',$ics);self::assertStringContainsString('\\;',$ics);self::assertStringContainsString("\r\n ",$ics);
        foreach(explode("\r\n",$ics)as$line)self::assertLessThanOrEqual(75,strlen($line));
        $parsed=Reader::read($ics);$v=$parsed->VEVENT;self::assertCount(1,$v->select('UID'));self::assertCount(1,$v->select('DTSTAMP'));self::assertSame([],array_values(array_filter($parsed->validate(),static fn($e)=>$e['level']>=3)));self::assertSame('DATE',$v->DTSTART->getValueType());self::assertSame(str_replace('-','',(new \DateTimeImmutable($end))->modify('+1 day')->format('Y-m-d')),(string)$v->DTEND);$uid=(string)$v->UID;
        $this->calendar->save(['status'=>'cancelled','version'=>1],$this->owner,(int)$event['id']);$updated=Reader::read($this->calendar->feed($token));self::assertSame($uid,(string)$updated->VEVENT->UID);self::assertSame('CANCELLED',(string)$updated->VEVENT->STATUS);self::assertSame('2',(string)$updated->VEVENT->SEQUENCE);self::assertSame((string)$v->DTEND,(string)$updated->VEVENT->DTEND);
    }
    public function testTimeZonesAndNonexistentLocalTime():void
    {
        try{$this->calendar->save(['title'=>'Invalid DST','all_day'=>0,'starts_local'=>'2026-03-29T02:30','ends_local'=>'2026-03-29T04:00'],$this->owner);self::fail('Accepted nonexistent time');}catch(HttpError $e){self::assertSame(422,$e->status);}
        $event=$this->calendar->save(['title'=>'After DST','all_day'=>0,'starts_local'=>'2026-03-29T03:30','ends_local'=>'2026-03-29T04:30'],$this->owner);self::assertSame('2026-03-29 01:30:00',$event['starts_at']);
        $rows=$this->calendar->aggregate('2026-03-29','2026-03-30',['events'],$this->owner);self::assertCount(1,$rows);self::assertFalse($rows[0]['all_day']);
    }
    public function testFeedRevocationRotationAndScope():void
    {
        $this->work->save('tasks',['title'=>'Private task','due_date'=>$this->today],$this->owner);$this->calendar->save(['title'=>'Public calendar event','starts_on'=>$this->today,'all_day'=>1],$this->owner);
        $feed=$this->calendar->createFeed(['sources'=>['events']],$this->owner);self::assertStringNotContainsString('Private task',$this->calendar->feed($this->token($feed)));
        $new=$this->calendar->controlFeed($feed['id'],'rotate',$this->owner);try{$this->calendar->feed($this->token($feed));self::fail('Old token accepted');}catch(HttpError $e){self::assertSame(404,$e->status);}
        self::assertStringContainsString('Public calendar event',$this->calendar->feed($this->token($new)));$this->calendar->controlFeed($new['id'],'revoke',$this->owner);try{$this->calendar->feed($this->token($new));self::fail('Revoked token accepted');}catch(HttpError $e){self::assertSame(404,$e->status);}
    }
    public function testRouterSupportsOnlySafeFeedTokenAndLiteralExtension():void
    {
        $router=new Router();$router->add('GET','/calendar/feed/{token}.ics',fn($p)=>$p['token']);self::assertSame(str_repeat('a',64),$router->dispatch('GET','/calendar/feed/'.str_repeat('a',64).'.ics'));
        try{$router->dispatch('GET','/calendar/feed/'.str_repeat('a',64).'Xics');self::fail('Extension regex injection');}catch(HttpError $e){self::assertSame(404,$e->status);}
    }
    public function testRecurringProjectionHonorsPauseAnchorAndEndDate():void
    {
        $client=$this->work->save('clients',['title'=>'Forecast client'],$this->owner);$p=$this->work->save('projects',['title'=>'Forecast order','type'=>'order','client_id'=>$client['id']],$this->owner);$service=(new \App\Billing\RecurringService($this->db,$this->config,dirname(__DIR__)))->save($p['id'],['title'=>'Hosting','amount'=>'10.29','start_date'=>'2030-01-31','interval_unit'=>'month'],$this->owner);$this->db->run('INSERT INTO recurring_pauses(service_id,starts_on,ends_on) VALUES(?,?,?)',[$service['id'],'2030-02-01','2030-04-01']);
        $events=$this->calendar->aggregate('2030-01-01','2030-06-01',['billing'],$this->owner);self::assertSame(['2030-01-31','2030-04-30','2030-05-31'],array_column($events,'start'));self::assertCount(0,$this->db->all('SELECT * FROM recurring_occurrences'));$this->db->run("UPDATE recurring_services SET end_date='2030-04-30' WHERE id=?",[$service['id']]);self::assertSame(['2030-01-31','2030-04-30'],array_column($this->calendar->aggregate('2030-01-01','2030-06-01',['billing'],$this->owner),'start'));
    }
}
