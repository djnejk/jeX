<?php
declare(strict_types=1);
namespace Tests;
use App\Auth\AuthService;
use App\Core\{Database,HttpError,Migrator};
use App\Notifications\InboxService;
use PHPUnit\Framework\TestCase;
final class InboxTest extends TestCase
{
    private Database $db;private array $owner;private InboxService $inbox;
    protected function setUp():void
    {
        $config=require dirname(__DIR__).'/config.example.php';$config['database']=['driver'=>'sqlite','sqlite_path'=>':memory:'];$this->db=new Database($config['database']);(new Migrator($this->db,dirname(__DIR__).'/database/migrations'))->migrate();$this->owner=['id'=>(new AuthService($this->db,$config))->seed('inbox-owner-password'),'role'=>'owner'];$this->inbox=new InboxService($this->db);
        for($n=1;$n<=30;$n++)$this->db->run('INSERT INTO inbox_items(user_id,event_key,title,body,target_path,created_at) VALUES(?,?,?,?,?,?)',[$this->owner['id'],'inbox-test:'.$n,'Message '.$n,'Body','/tasks/1',Database::now()]);
    }
    private function error(int $status,callable $fn):void{try{$fn();self::fail('Expected error');}catch(HttpError $e){self::assertSame($status,$e->status);}}
    public function testPaginationFiltersAndUnreadCount():void
    {
        $first=$this->inbox->list([],$this->owner);self::assertCount(25,$first['data']);self::assertSame(30,$first['meta']['total']);self::assertSame(30,$first['meta']['unread']);$second=$this->inbox->list(['page'=>2],$this->owner);self::assertCount(5,$second['data']);self::assertSame(5,$second['data'][0]['id']);
        $this->inbox->bulk(['ids'=>[1,2],'action'=>'read'],$this->owner);self::assertSame(28,$this->inbox->list(['read'=>0],$this->owner)['meta']['total']);self::assertSame(2,$this->inbox->list(['read'=>1],$this->owner)['meta']['total']);self::assertSame(11,$this->inbox->list(['q'=>'Message 1'],$this->owner)['meta']['total']);
        $this->inbox->bulk(['ids'=>[3],'action'=>'archive'],$this->owner);self::assertSame(27,$this->inbox->list([],$this->owner)['meta']['unread']);self::assertSame(1,$this->inbox->list(['status'=>'archived'],$this->owner)['meta']['total']);self::assertSame(2,$this->inbox->list(['page'=>999],$this->owner)['meta']['page']);
    }
    public function testBulkAuthorizationIsAtomicAndActionsAreIdempotent():void
    {
        $this->error(404,fn()=>$this->inbox->bulk(['ids'=>[1,999],'action'=>'archive'],$this->owner));self::assertSame('open',$this->db->one('SELECT status FROM inbox_items WHERE id=1')['status']);
        self::assertSame(2,$this->inbox->bulk(['ids'=>[1,1,2],'action'=>'resolve'],$this->owner));self::assertSame(2,$this->inbox->bulk(['ids'=>[1,2],'action'=>'resolve'],$this->owner));self::assertSame(2,$this->inbox->list(['status'=>'resolved'],$this->owner)['meta']['total']);
        $this->error(404,fn()=>$this->inbox->bulk(['ids'=>[1],'action'=>'read'],['id'=>999,'role'=>'owner']));self::assertSame(0,$this->inbox->list([],['id'=>999,'role'=>'owner'])['meta']['total']);$this->error(403,fn()=>$this->inbox->list([],['id'=>$this->owner['id'],'role'=>'client']));
        $this->error(422,fn()=>$this->inbox->bulk(['ids'=>[],'action'=>'archive'],$this->owner));$this->error(422,fn()=>$this->inbox->list(['status'=>'injected'],$this->owner));$this->error(422,fn()=>$this->inbox->list(['per_page'=>1000],$this->owner));
    }
}
