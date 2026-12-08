<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);require dirname(__DIR__).'/vendor/autoload.php';$root=dirname(__DIR__);$file=$root.'/storage/mysql-sandbox-config.php';
try{
    if(file_exists($file))throw new RuntimeException('An isolated sandbox configuration already exists.');$config=require $root.'/config.php';if($config['database']['driver']!=='mysql')throw new RuntimeException('Configured driver is not MySQL.');
    $name='jex_test_'.bin2hex(random_bytes(8));$db=new App\Core\Database($config['database']);$db->run("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $config['database']['database']=$name;$config['app']['key']=bin2hex(random_bytes(32));$config['app']['production']=false;$config['smtp']['enabled']=false;$config['wirepusher']['enabled']=false;$config['billing']['pdf_directory']=$root.'/storage/'.$name.'/invoices';$config['sandbox_marker']=$name;
    $handle=fopen($file,'xb');if(!$handle)throw new RuntimeException('Cannot write private sandbox configuration.');chmod($file,0600);fwrite($handle,"<?php\nreturn ".var_export($config,true).";\n");fclose($handle);echo "Created isolated MySQL sandbox; final schema untouched.\n";
}catch(PDOException $e){fwrite(STDERR,'Sandbox unavailable: database permission/connection error (SQLSTATE '.$e->getCode()."). Final schema was not changed.\n");exit(2);}catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
