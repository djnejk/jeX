<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/vendor/autoload.php';
use App\Core\{Database,Migrator};
use App\Auth\AuthService;
use App\Notifications\{QueueService,SmtpTransport,WirePusherTransport};
$root=dirname(__DIR__);$command=$argv[1]??'help';
try {
    if($command==='config:init') {
        if(file_exists($root.'/config.php'))throw new RuntimeException('config.php already exists; not overwritten.');
        $config=require $root.'/config.example.php';$config['app']['key']=bin2hex(random_bytes(32));
        file_put_contents($root.'/config.php',"<?php\ndeclare(strict_types=1);\nreturn ".var_export($config,true).";\n");
        echo "Created private config.php. Set database credentials before migrate.\n";exit;
    }
    if($command==='help'){echo "Commands: config:init, migrate, user:seed [--development], user:password, system:health-check, system:push-check, system:monitor, queue:work, queue:recover, reminders:process, tasks:check-overdue, invoices:check-overdue, projects:check-upcoming, billing:check-upcoming, billing:process-recurring, maintenance:cleanup, maintenance:files [--apply]\n";exit;}
    $config=require $root.'/config.php';$db=new Database($config['database']);
    switch($command) {
        case 'migrate':
            $versions=(new Migrator($db,$root.'/database/migrations'))->migrate();echo $versions?implode("\n",$versions)."\n":"Database is up to date.\n";break;
        case 'user:seed':
            $dev=in_array('--development',$argv,true);
            if($dev && $config['app']['production'])throw new RuntimeException('Development seeding is forbidden in production.');
            if(!$dev){fwrite(STDOUT,"Initial password (stdin; use a private terminal): ");$password=rtrim(fgets(STDIN), "\r\n");}
            else $password='test';
            $id=(new AuthService($db,$config))->seed($password);echo "Owner ready (ID $id); existing credentials preserved.\n";break;
        case 'user:password':
            $user=$db->one("SELECT id FROM users WHERE role='owner' ORDER BY id LIMIT 1")??throw new RuntimeException('Seed the user first.');
            fwrite(STDOUT,"New password (stdin; at least 14 characters): ");$password=rtrim(fgets(STDIN), "\r\n");
            (new AuthService($db,$config))->setPassword((int)$user['id'],$password);echo "Password changed; sessions revoked.\n";break;
        case 'system:push-check':
            $response=(new App\Notifications\CurlHttpClient($config['wirepusher']['ca_file']??null))->get('https://wirepusher.com/',15);echo json_encode(['status'=>$response['status'],'errno'=>$response['errno']??0,'https_ok'=>$response['body']!==false&&$response['status']===200],JSON_THROW_ON_ERROR)."\n";if($response['body']===false||$response['status']!==200)exit(1);break;
        case 'system:health-check':
            $db->run('SELECT 1');$migrations=(int)$db->run('SELECT COUNT(*) FROM database_migrations')->fetchColumn();echo "Database OK; migrations: $migrations\n";break;
        case 'system:monitor':
        case 'queue:work':
        case 'queue:recover':
        case 'reminders:process':
        case 'projects:check-upcoming':
        case 'billing:check-upcoming':
        case 'tasks:check-overdue':
        case 'invoices:check-overdue':
        case 'billing:process-recurring':
        case 'maintenance:files':
        case 'maintenance:cleanup':
            $lockPath=$root.'/storage/'.str_replace(':','-',$command).'.lock';$lock=fopen($lockPath,'c');
            if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('Command is already running.');
            $start=microtime(true);$db->run('INSERT INTO cron_execution_logs(command,started_at,status) VALUES(?,?,?)',[$command,Database::now(),'running']);$execution=$db->pdo->lastInsertId();App\Core\Logger::write($root,'cron','info','Command started',['command'=>$command]);
            try {
                $queue=new QueueService($db,$config,['email'=>new SmtpTransport($config['smtp']),'push'=>new WirePusherTransport($config['wirepusher'])]);
                if($command==='queue:work')echo 'Processed: '.$queue->work()."\n";
                elseif($command==='system:monitor')echo 'New operational alerts: '.(new App\Core\OperationsService($db,$config))->process()."\n";
                elseif($command==='queue:recover')echo 'Recovered: '.$queue->recover()."\n";
                elseif(in_array($command,['projects:check-upcoming','billing:check-upcoming'],true))echo 'New upcoming events: '.(new App\Notifications\UpcomingService($db,$config))->process($command==='projects:check-upcoming'?'projects':'services')."\n";
                elseif($command==='reminders:process')echo 'Dispatched reminders: '.(new App\Notifications\ReminderService($db,$config))->process()."\n";
                elseif(in_array($command,['tasks:check-overdue','invoices:check-overdue'],true))echo 'New overdue events: '.(new App\Notifications\OverdueService($db,$config))->process($command==='tasks:check-overdue'?'tasks':'invoices')."\n";
                elseif($command==='billing:process-recurring'){
                    $result=(new App\Billing\RecurringService($db,$config,$root))->process();echo json_encode($result,JSON_THROW_ON_ERROR)."\n";
                    if($result['failed_services'])throw new RuntimeException('Some recurring services failed; inspect their status.');
                }
                elseif($command==='maintenance:files')echo json_encode((new App\Core\FileMaintenance($db,$root,$config['billing']['pdf_directory']))->clean(in_array('--apply',$argv,true)),JSON_THROW_ON_ERROR)."\n";
                else {
                    $now=Database::now();$db->run('DELETE FROM user_sessions WHERE expires_at<?',[$now]);$db->run('DELETE FROM password_reset_tokens WHERE expires_at<?',[$now]);
                    $db->run('DELETE FROM login_attempts WHERE window_start<?',[gmdate('Y-m-d H:i:s',time()-86400)]);
                    $db->run("DELETE FROM notification_jobs WHERE status IN ('sent','failed','cancelled') AND finished_at<?",[gmdate('Y-m-d H:i:s',time()-$config['queue']['retention_days']*86400)]);echo "Maintenance complete.\n";echo json_encode((new App\Core\FileMaintenance($db,$root,$config['billing']['pdf_directory']))->clean(true),JSON_THROW_ON_ERROR)."\n";
                }
                $db->run('UPDATE cron_execution_logs SET status=?,finished_at=?,duration_ms=? WHERE id=?',['success',Database::now(),(int)((microtime(true)-$start)*1000),$execution]);
            }catch(Throwable $e){App\Core\Logger::write($root,'cron','error','Command failed',['command'=>$command,'code'=>'COMMAND_FAILED']);$db->run('UPDATE cron_execution_logs SET status=?,finished_at=?,error_code=? WHERE id=?',['failed',Database::now(),'COMMAND_FAILED',$execution]);throw $e;}
            finally {App\Core\Logger::write($root,'cron','info','Command finished',['command'=>$command,'duration_ms'=>(int)((microtime(true)-$start)*1000)]);flock($lock,LOCK_UN);fclose($lock);}break;
        default:throw new RuntimeException('Unknown command; run help.');
    }
} catch(Throwable $e){fwrite(STDERR,'Command failed: '.($e instanceof PDOException?'Database operation failed (code '.$e->getCode().').':$e->getMessage())."\n");exit(1);}
