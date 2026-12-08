<?php
declare(strict_types=1);
namespace Tests\Support;
use App\Core\Database;
use App\Portal\PortalService;
use App\Notifications\QueueService;
use App\Workspace\{WorkspaceService,WorkspaceRepository};
final class PortalCollectionFixture
{
    public static function build(Database $db,array $config):array
    {
        if($db->isMysql())throw new \RuntimeException('SQLite fixtures only.');
        $owner=['id'=>(int)$db->run("SELECT id FROM users WHERE role='owner' ORDER BY id LIMIT 1")->fetchColumn(),'role'=>'owner'];
        $work=new WorkspaceService(new WorkspaceRepository($db));$portal=new PortalService($db,new QueueService($db,$config),$config);
        $client=$work->save('clients',['title'=>'Pagination client'],$owner);$other=$work->save('clients',['title'=>'Pagination hidden client'],$owner);
        $user=$portal->createAccount($client['id'],['username'=>'pagination-client','email'=>'pagination@example.com','full_name'=>'Pagination Client','password'=>'pagination-client-password'],$owner)+['role'=>'client'];
        $project=$work->save('projects',['title'=>'Pagination target order','type'=>'order','client_id'=>$client['id']],$owner);
        $hidden=$work->save('projects',['title'=>'SECRET hidden order','type'=>'order','client_id'=>$other['id']],$owner);
        $now=Database::now();$firstComment=0;$task=0;$service=0;
        $db->transaction(function()use($db,$config,$work,$owner,$portal,$user,$project,$client,$hidden,$now,&$firstComment,&$task,&$service){
            for($n=0;$n<55;$n++){
                $p=$n===0?$project:$work->save('projects',['title'=>'Pagination order '.$n,'type'=>'order','client_id'=>$client['id']],$owner);
                $portal->grant($p['id'],['user_id'=>$user['id'],'can_comment'=>1,'view_tasks'=>1,'view_invoices'=>1,'view_finance'=>1,'request_task'=>1],$owner);
                $r=(new \App\Billing\RecurringService($db,$config,dirname(__DIR__,2)))->save($project['id'],['title'=>'Pagination service '.$n,'amount'=>'100.10','start_date'=>'2030-01-01'],$owner);if($n===0)$service=$r['id'];
                $t=$work->save('tasks',['title'=>'Pagination task '.str_pad((string)$n,3,'0',STR_PAD_LEFT),'project_id'=>$project['id'],'client_visible'=>1,'status'=>$n<10?'done':'new'],$owner);$task=$t['id'];
                $work->save('notes',['title'=>'Pagination note '.$n,'description'=>'Shared','project_id'=>$project['id'],'client_visible'=>1],$owner);
                $db->run("INSERT INTO comments(project_id,author_id,body,visibility,created_at,updated_at) VALUES(?,?,?,'client',?,?)",[$project['id'],$user['id'],'Pagination comment '.$n,$now,$now]);if($n===0)$firstComment=(int)$db->pdo->lastInsertId();
                $db->run('INSERT INTO client_requests(project_id,author_id,title,body,response,created_at) VALUES(?,?,?,?,?,?)',[$project['id'],$user['id'],'Pagination request '.$n,'Request body','',$now]);
            }
            for($n=0;$n<105;$n++){$day=(new \DateTimeImmutable('2026-01-01'))->modify('+'.$n.' days')->format('Y-m-d');$db->run("INSERT INTO recurring_occurrences(service_id,period_start,period_end,amount_minor,currency,snapshot,status,created_at) VALUES(?,?,?,?,?,'{}','reminded',?)",[$service,$day,$day,10010,'CZK',$now]);}
            $work->save('tasks',['title'=>'SECRET hidden task','project_id'=>$project['id']],$owner);
            $db->run("INSERT INTO comments(project_id,author_id,body,visibility,created_at,updated_at) VALUES(?,?,?,'internal',?,?)",[$project['id'],$owner['id'],'SECRET internal comment',$now,$now]);
            // Old target invoice followed by 210 invoices for another accessible order:
            // detail must filter by project before applying LIMIT, not afterwards.
            for($n=0;$n<211;$n++)$db->run("INSERT INTO invoices(owner_id,client_id,project_id,number,state,issue_date,due_date,currency,supplier_snapshot,customer_snapshot,billing_snapshot,subtotal_minor,tax_minor,total_minor,created_at,updated_at) VALUES(?,?,?,?,'issued','2026-01-01','2026-01-15','CZK','{}','{}','{}',10010,2102,12112,?,?)",[$owner['id'],$client['id'],$n===0?$project['id']:$p['id'],'PAGE'.str_pad((string)$n,4,'0',STR_PAD_LEFT),$now,$now]);
        });
        return ['project'=>$project['id'],'hidden'=>$hidden['id'],'client'=>$client['id'],'user'=>$user['id'],'first_comment'=>$firstComment,'task'=>$task,'service'=>$service];
    }
}
