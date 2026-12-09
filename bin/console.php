<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/vendor/autoload.php';
use App\Core\{Database,Migrator};
use App\Auth\AuthService;
$root=dirname(__DIR__);$command=$argv[1]??'help';
try{
    if($command==='help'){echo "Commands: config:init, migrate, user:seed [--development], user:password, system:health-check\n";exit;}
    if(!in_array($command,['config:init','migrate','user:seed','user:password','system:health-check'],true))throw new RuntimeException('Command is not available in the dev skeleton.');
    if($command==='config:init'){
        if(file_exists($root.'/config.php'))throw new RuntimeException('config.php already exists; not overwritten.');
        $config=require $root.'/config.example.php';$config['app']['key']=bin2hex(random_bytes(32));
        file_put_contents($root.'/config.php',"<?php\ndeclare(strict_types=1);\nreturn ".var_export($config,true).";\n");echo "Created private config.php.\n";exit;
    }
    $config=require $root.'/config.php';$db=new Database($config['database']);
    switch($command){
        case 'migrate':foreach((new Migrator($db,$root.'/database/migrations'))->migrate()as$name)echo $name."\n";echo "Database is up to date.\n";break;
        case 'user:seed':
            $dev=in_array('--development',$argv,true);if($dev&&$config['app']['production'])throw new RuntimeException('Development seeding is forbidden in production.');
            if($dev)$password='test';else{fwrite(STDOUT,"Initial password (stdin; use a private terminal): ");$password=rtrim(fgets(STDIN),"\r\n");}
            $id=(new AuthService($db,$config))->seed($password);echo "Owner ready (ID $id); existing credentials preserved.\n";break;
        case 'user:password':
            $user=$db->one("SELECT id FROM users WHERE role='owner' ORDER BY id LIMIT 1")??throw new RuntimeException('Seed the user first.');
            fwrite(STDOUT,"New password (stdin; at least 14 characters): ");$password=rtrim(fgets(STDIN),"\r\n");(new AuthService($db,$config))->setPassword((int)$user['id'],$password);echo "Password changed; sessions revoked.\n";break;
        case 'system:health-check':$db->run('SELECT 1');echo 'Database OK; migrations: '.$db->run('SELECT COUNT(*) FROM database_migrations')->fetchColumn()."\n";break;
    }
}catch(Throwable $exception){fwrite(STDERR,$exception instanceof PDOException?"Database operation failed.\n":$exception->getMessage()."\n");exit(1);}
