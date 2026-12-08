<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);require dirname(__DIR__).'/vendor/autoload.php';$root=dirname(__DIR__);$file=$root.'/storage/mysql-sandbox-config.php';
try{
    if(file_exists($file))throw new RuntimeException('Sandbox config already exists.');$port=App\Core\Validator::integer($argv[1]??33079,'port',1024,65535);$expected=realpath($argv[2]??'');if(!$expected)throw new RuntimeException('Pass the newly initialized private datadir.');
    $pdo=new PDO('mysql:host=127.0.0.1;port='.$port.';dbname=mysql;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$actual=$pdo->query('SELECT @@datadir')->fetchColumn();
    if(strtolower(str_replace('\\','/',rtrim($actual,'/\\')))!==strtolower(str_replace('\\','/',$expected)))throw new RuntimeException('Datadir mismatch; refusing to configure an unrelated server.');
    $password=bin2hex(random_bytes(24));$pdo->exec("ALTER USER 'root'@'localhost' IDENTIFIED BY ".$pdo->quote($password));$name='jex_test_local_'.bin2hex(random_bytes(6));$pdo->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $config=require $root.'/config.example.php';$config['database']=['driver'=>'mysql','host'=>'127.0.0.1','port'=>$port,'database'=>$name,'username'=>'root','password'=>$password];$config['app']['key']=bin2hex(random_bytes(32));$config['billing']['pdf_directory']=$root.'/storage/'.$name.'/invoices';$config['sandbox_marker']=$name;
    $handle=fopen($file,'xb');if(!$handle)throw new RuntimeException('Cannot write private sandbox config.');chmod($file,0600);fwrite($handle,"<?php\nreturn ".var_export($config,true).";\n");fclose($handle);echo "Isolated localhost MariaDB configured; credentials stored privately.\n";
}catch(Throwable){fwrite(STDERR,"Local sandbox initialization failed; no credentials printed.\n");exit(1);}
