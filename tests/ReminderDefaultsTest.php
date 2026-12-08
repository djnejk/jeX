<?php
declare(strict_types=1);
namespace Tests;
use App\Auth\AuthService;
use App\Core\{Database,HttpError,Migrator};
use App\Notifications\{ReminderDefaults,ReminderService};
use App\Workspace\{WorkspaceRepository,WorkspaceService};
use PHPUnit\Framework\TestCase;
final class ReminderDefaultsTest extends TestCase
{
    private Database $db;private array $owner;private ReminderDefaults $defaults;private WorkspaceService $work;
    protected function setUp():void
    {
        $c=require dirname(__DIR__).'/config.example.php';$c['database']=['driver'=>'sqlite','sqlite_path'=>':memory:'];$this->db=new Database($c['database']);
        (new Migrator($this->db,dirname(__DIR__).'/database/migrations'))->migrate();$this->owner=['id'=>(new AuthService($this->db,$c))->seed('default-test-password'),'role'=>'owner'];
        $this->defaults=new ReminderDefaults($this->db);$this->work=new WorkspaceService(new WorkspaceRepository($this->db));
    }
    private function save(array $input=[]):array{return $this->defaults->save(array_merge(['enabled'=>1,'offsets'=>[1440,60],'email_enabled'=>1,'push_enabled'=>0,'version'=>0],$input),$this->owner);}
    private function task(array $input=[]):array{return $this->work->save('tasks',array_merge(['title'=>'Defaults','due_date'=>'2030-07-01'],$input),$this->owner);}
    private function error(int $status,callable $fn):void{try{$fn();self::fail('Expected error');}catch(HttpError $e){self::assertSame($status,$e->status);}}
    public function testOptInVersionsValidationAndScope():void
    {
        self::assertSame(0,$this->defaults->get($this->owner)['enabled']);$t=$this->task();self::assertCount(0,(new ReminderService($this->db))->list($t['id'],$this->owner));
        $this->error(422,fn()=>$this->save(['offsets'=>[60,60]]));$this->error(422,fn()=>$this->save(['offsets'=>[]]));$this->error(422,fn()=>$this->save(['offsets'=>[525601]]));$this->error(422,fn()=>$this->save(['enabled'=>'false']));
        $this->error(403,fn()=>$this->defaults->get(['role'=>'client','id'=>$this->owner['id']]));
        $saved=$this->save();self::assertSame([60,1440],$saved['offsets']);self::assertSame(1,$saved['version']);$this->error(409,fn()=>$this->save());
        self::assertSame(0,$this->defaults->get(['role'=>'owner','id'=>999])['enabled']);self::assertCount(0,(new ReminderService($this->db))->list($t['id'],$this->owner));
    }
    public function testSnapshotWaitingLifecycleOptOutAndRollback():void
    {
        $this->save();$t=$this->task(['due_date'=>null]);$rs=new ReminderService($this->db);$rows=$rs->list($t['id'],$this->owner);self::assertCount(2,$rows);self::assertSame('waiting',$rows[0]['status']);self::assertSame(1,$rows[0]['email_enabled']);
        $this->save(['offsets'=>[0],'email_enabled'=>0,'version'=>1]);
        $t=$this->work->save('tasks',['due_date'=>'2030-07-01','version'=>$t['version']],$this->owner,$t['id']);$rows=$rs->list($t['id'],$this->owner);self::assertCount(2,$rows);self::assertSame('scheduled',$rows[0]['status']);self::assertSame('2030-06-30 07:00:00',$rows[0]['scheduled_at']);
        $next=$this->task();self::assertCount(1,$rs->list($next['id'],$this->owner));self::assertSame('2030-07-01 07:00:00',$rs->list($next['id'],$this->owner)[0]['scheduled_at']);
        $skip=$this->task(['apply_default_reminders'=>0]);self::assertCount(0,$rs->list($skip['id'],$this->owner));
        $done=$this->task(['status'=>'done']);self::assertSame('cancelled',$rs->list($done['id'],$this->owner)[0]['status']);
        $count=count($this->db->all('SELECT id FROM tasks'));$this->error(422,fn()=>$this->task(['apply_default_reminders'=>'false']));self::assertCount($count,$this->db->all('SELECT id FROM tasks'));
    }
    public function testConversionsUseDefaultsAtomicallyAndNeverDuplicate():void
    {
        $this->save();$rs=new ReminderService($this->db);
        $note=$this->work->save('notes',['title'=>'Note','description'=>'Convert'],$this->owner);
        $this->error(422,fn()=>$this->work->convert('notes',$note['id'],['apply_default_reminders'=>'invalid'],$this->owner));
        self::assertNull($this->db->one('SELECT converted_task_id FROM notes WHERE id=?',[$note['id']])['converted_task_id']);self::assertCount(0,$this->db->all('SELECT id FROM tasks'));
        $t=$this->work->convert('notes',$note['id'],[],$this->owner);self::assertCount(2,$rs->list($t['id'],$this->owner));self::assertSame('waiting',$rs->list($t['id'],$this->owner)[0]['status']);
        $this->error(409,fn()=>$this->work->convert('notes',$note['id'],[],$this->owner));self::assertCount(2,$this->db->all('SELECT id FROM task_reminders'));
        $project=$this->work->save('projects',['title'=>'Backlog project'],$this->owner);$items=$this->work->backlog($project['id'],['title'=>'Backlog'],$this->owner);
        $t=$this->work->convert('project_backlog_items',$items[0]['id'],['apply_default_reminders'=>0],$this->owner);self::assertCount(0,$rs->list($t['id'],$this->owner));
    }
}
