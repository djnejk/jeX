<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/vendor/autoload.php';
$root=dirname(__DIR__);$action=$argv[1]??'help';
try{
    if($action==='help'){echo "Backup CLI (private paths only):\n  key:create KEYFILE\n  create KEYFILE OUTPUT.zip\n  restore KEYFILE ARCHIVE.zip NEW_DIRECTORY [MYSQL_TARGET_SCHEMA]\nKeys/configuration are never printed. Restore never overwrites the active database or config.\n";exit;}
    $keyFile=$argv[2]??'';
    if($action==='key:create'){
        if(!$keyFile||file_exists($keyFile)||is_link($keyFile))throw new RuntimeException('Choose a new private key file outside public.');
        $parent=realpath(dirname($keyFile));$public=realpath($root.'/public');if(!$parent||($public&&str_starts_with(strtolower($parent).DIRECTORY_SEPARATOR,strtolower($public).DIRECTORY_SEPARATOR)))throw new RuntimeException('Key file must be outside public.');
        $handle=fopen($keyFile,'xb');if(!$handle)throw new RuntimeException('Cannot create key file.');chmod($keyFile,0600);try{if(fwrite($handle,bin2hex(random_bytes(32))."\n")!==65)throw new RuntimeException('Key write failed.');}finally{fclose($handle);}echo "Private backup key created. Store it separately from archives.\n";exit;
    }
    if(!is_file($keyFile)||is_link($keyFile))throw new RuntimeException('Provide an existing private key file.');$key=trim(file_get_contents($keyFile));$config=require $root.'/config.php';
    if(hash_equals($config['app']['key'],$key))throw new RuntimeException('Backup key must be separate from the application key.');
    if($action==='create'){
        $db=new App\Core\Database($config['database']);$result=(new App\Core\BackupService($db,$root))->create($argv[3]??'',$key,$root.'/config.php',$config['billing']['pdf_directory']);
    }elseif($action==='restore'){
        $directory=$argv[4]??'';$target=$config['database'];
        if($target['driver']==='sqlite'){
            // In-memory import first; only export to the new restore directory after verification.
            $target=['driver'=>'sqlite','sqlite_path'=>':memory:'];$db=new App\Core\Database($target);$result=(new App\Core\BackupService($db,$root))->restore($argv[3]??'',$key,$directory);$db->run('VACUUM INTO '.$db->pdo->quote($directory.'/database.sqlite'));
        }else{
            $schema=$argv[5]??'';if(!preg_match('/\Ajex_restore_[a-z0-9_]+\z/D',$schema)||$schema===$config['database']['database'])throw new RuntimeException('Create a separate empty jex_restore_* schema first and pass its name.');
            $target['database']=$schema;$db=new App\Core\Database($target);$result=(new App\Core\BackupService($db,$root))->restore($argv[3]??'',$key,$directory);
        }
    }else throw new RuntimeException('Unknown command.');
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n";
}catch(Throwable $e){fwrite(STDERR,$e instanceof PDOException?"Backup failed: database operation failed.\n":'Backup failed: '.$e->getMessage()."\n");exit(1);}
