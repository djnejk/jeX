<?php
declare(strict_types=1);
namespace App\Core;
use ZipArchive;
final class BackupService
{
    public function __construct(private Database $db,private string $root){}
    private function identifier(string $value):string
    {
        if(!preg_match('/\A[a-z][a-z0-9_]*\z/D',$value))throw new \RuntimeException('Unexpected database identifier.');return '`'.$value.'`';
    }
    private function tables():array
    {
        return $this->db->isMysql()?array_column($this->db->all("SELECT TABLE_NAME AS name FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME"),'name'):array_column($this->db->all("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name"),'name');
    }
    private function privatePath(string $path):void
    {
        $parent=realpath(dirname($path));$public=realpath($this->root.'/public');if(!$parent)throw new \RuntimeException('Parent directory must exist.');
        if($public&&($parent===$public||str_starts_with(strtolower($parent).DIRECTORY_SEPARATOR,strtolower($public).DIRECTORY_SEPARATOR)))throw new \RuntimeException('Backup paths must be outside public.');
        if(file_exists($path)||is_link($path))throw new \RuntimeException('Destination already exists; refusing overwrite.');
    }
    private function key(string $key):void{if(!preg_match('/\A[a-f0-9]{64}\z/D',$key))throw new \RuntimeException('Use a separate 32-byte hex backup key.');}
    public function create(string $output,string $key,string $configFile,string $pdfDirectory):array
    {
        $this->key($key);$this->privatePath($output);if(!ZipArchive::isEncryptionMethodSupported(ZipArchive::EM_AES_256))throw new \RuntimeException('ZIP AES256 support is required.');
        $temp=$this->root.'/storage/backup-temp-'.bin2hex(random_bytes(12));if(!mkdir($temp,0700))throw new \RuntimeException('Private temporary directory unavailable.');$dump=$temp.'/database.ndjson';$previousUmask=umask(0077);$zip=new ZipArchive();$opened=false;$success=false;$owned=false;
        try{
            if($zip->open($output,ZipArchive::CREATE|ZipArchive::EXCL)!==true)throw new \RuntimeException('Cannot create backup archive.');$opened=true;$owned=true;
            $handle=fopen($dump,'xb');if(!$handle)throw new \RuntimeException('Cannot create private database dump.');chmod($dump,0600);$counts=[];
            try{
                if($this->db->isMysql())$this->db->run('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');$this->db->pdo->beginTransaction();
                $write=static function(array $row)use($handle):void{$line=json_encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)."\n";if(fwrite($handle,$line)!==strlen($line))throw new \RuntimeException('Backup write failed.');};
                foreach($this->tables()as$table){
                    $name=$this->identifier($table);$schema=$this->db->isMysql()?array_values($this->db->one('SHOW CREATE TABLE '.$name))[1]:$this->db->one("SELECT sql FROM sqlite_master WHERE type='table' AND name=?",[$table])['sql'];$write(['kind'=>'schema','table'=>$table,'sql'=>$schema]);$counts[$table]=0;
                    if($this->db->isMysql())$this->db->pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,false);try{$query=null;$query=$this->db->run('SELECT * FROM '.$name);while($row=$query->fetch()){$write(['kind'=>'row','table'=>$table,'values'=>$row]);$counts[$table]++;}}finally{if($query)$query->closeCursor();if($this->db->isMysql())$this->db->pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,true);}
                }
                if(!$this->db->isMysql())foreach($this->db->all("SELECT sql FROM sqlite_master WHERE type='index' AND sql IS NOT NULL ORDER BY name")as$index)$write(['kind'=>'index','sql'=>$index['sql']]);
                $this->db->pdo->commit();
            }catch(\Throwable $e){if($this->db->pdo->inTransaction())$this->db->pdo->rollBack();throw $e;}finally{fclose($handle);}
            $hashes=[];$add=function(string $name,string $file)use($zip,$key,&$hashes):void{
                if(is_link($file)||!is_file($file))throw new \RuntimeException('Backup source must be a regular file.');
                if(!$zip->addFile($file,$name)||!$zip->setEncryptionName($name,ZipArchive::EM_AES_256,$key))throw new \RuntimeException('Encrypted archive entry failed.');$hashes[$name]=hash_file('sha256',$file);
            };
            $add('database.ndjson',$dump);$add('config.php',$configFile);
            if(is_dir($pdfDirectory))foreach(glob(rtrim($pdfDirectory,'/\\').'/*.pdf')?:[]as$pdf){$base=basename($pdf);if(!preg_match('/\A[a-zA-Z0-9._-]+\.pdf\z/D',$base))throw new \RuntimeException('Unexpected invoice filename.');$add('invoices/'.$base,$pdf);}
            $manifest=['format'=>'jex-backup-1','driver'=>$this->db->isMysql()?'mysql':'sqlite','created_at'=>Database::now(),'tables'=>$counts,'sha256'=>$hashes];
            if(!$zip->addFromString('manifest.json',json_encode($manifest,JSON_THROW_ON_ERROR))||!$zip->setEncryptionName('manifest.json',ZipArchive::EM_AES_256,$key))throw new \RuntimeException('Manifest encryption failed.');
            if(!$zip->close())throw new \RuntimeException('Archive finalization failed.');$opened=false;chmod($output,0600);$success=true;return ['tables'=>count($counts),'rows'=>array_sum($counts),'files'=>count($hashes),'sha256'=>hash_file('sha256',$output)];
        }finally{if($opened)$zip->close();if(is_file($dump))unlink($dump);if(is_dir($temp))rmdir($temp);if($owned&&!$success&&is_file($output))unlink($output);umask($previousUmask);}
    }
    // Restore only into an empty database and a new private directory. Never replace config.php.
    public function restore(string $archive,string $key,string $directory):array
    {
        $this->key($key);$this->privatePath($directory);if($this->tables())throw new \RuntimeException('Restore target database must be empty.');
        if($this->db->isMysql()){$name=$this->db->run('SELECT DATABASE()')->fetchColumn();if(!preg_match('/\Ajex_(restore|test)_[a-z0-9_]+\z/D',$name))throw new \RuntimeException('MySQL restore requires a separate jex_restore_* or jex_test_* schema.');}
        $zip=new ZipArchive();if($zip->open($archive)!==true)throw new \RuntimeException('Invalid archive.');$zip->setPassword($key);$created=[];$success=false;$owned=false;
        try{
            $raw=$zip->getFromName('manifest.json');if($raw===false)throw new \RuntimeException('Cannot decrypt backup manifest.');$manifest=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
            if(($manifest['format']??'')!=='jex-backup-1'||($manifest['driver']??'')!==($this->db->isMysql()?'mysql':'sqlite'))throw new \RuntimeException('Archive format or database driver does not match.');
            if(!is_array($manifest['sha256']??null)||count($manifest['sha256'])>10000||$zip->numFiles!==count($manifest['sha256'])+1)throw new \RuntimeException('Invalid manifest entries.');
            if(!mkdir($directory,0700))throw new \RuntimeException('Cannot create private restore directory.');$owned=true;
            foreach($manifest['sha256']as$name=>$hash){
                if(!preg_match('~\A(?:database\.ndjson|config\.php|invoices/[a-zA-Z0-9._-]+\.pdf)\z~D',$name)||!preg_match('/\A[a-f0-9]{64}\z/D',$hash))throw new \RuntimeException('Unsafe archive entry.');
                if(str_starts_with($name,'invoices/')&&!is_dir($directory.'/invoices'))mkdir($directory.'/invoices',0700);
                $source=$zip->getStream($name);if(!$source)throw new \RuntimeException('Cannot decrypt archive entry.');$file=$directory.'/'.$name;$dest=fopen($file,'xb');if(!$dest){fclose($source);throw new \RuntimeException('Restore write failed.');}$created[]=$file;chmod($file,0600);
                try{if(stream_copy_to_stream($source,$dest)===false)throw new \RuntimeException('Restore stream failed.');}finally{fclose($source);fclose($dest);}
                if(!hash_equals($hash,hash_file('sha256',$file)))throw new \RuntimeException('Restore checksum mismatch.');
            }
            if(!is_file($directory.'/database.ndjson')||!is_file($directory.'/config.php'))throw new \RuntimeException('Backup is missing required entries.');
            $handle=fopen($directory.'/database.ndjson','rb');$counts=[];$indexes=[];$this->db->run($this->db->isMysql()?'SET FOREIGN_KEY_CHECKS=0':'PRAGMA foreign_keys=OFF');$this->db->pdo->beginTransaction();
            try{
                while(($line=fgets($handle))!==false){$record=json_decode($line,true,64,JSON_THROW_ON_ERROR);$kind=$record['kind']??'';
                    if($kind==='schema'){$table=$record['table'];$this->identifier($table);if(isset($counts[$table])||!str_starts_with(strtoupper(ltrim($record['sql'])),'CREATE TABLE '))throw new \RuntimeException('Invalid schema entry.');$this->db->run($record['sql']);$counts[$table]=0;}
                    elseif($kind==='row'){$table=$record['table'];if(!array_key_exists($table,$counts)||!is_array($record['values'])||!$record['values'])throw new \RuntimeException('Invalid row entry.');$columns=array_keys($record['values']);$sql='INSERT INTO '.$this->identifier($table).' ('.implode(',',array_map($this->identifier(...),$columns)).') VALUES ('.implode(',',array_fill(0,count($columns),'?')).')';$this->db->run($sql,array_values($record['values']));$counts[$table]++;}
                    elseif($kind==='index'&&!$this->db->isMysql())$indexes[]=$record['sql'];else throw new \RuntimeException('Unexpected backup record.');
                }
                foreach($indexes as$sql){if(!preg_match('/\ACREATE (UNIQUE )?INDEX /i',$sql))throw new \RuntimeException('Invalid index entry.');$this->db->run($sql);}
                if($counts!==$manifest['tables'])throw new \RuntimeException('Restore row counts differ.');
                if($this->db->isMysql())foreach($this->db->all('SELECT TABLE_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL')as$fk){$child=$this->identifier($fk['TABLE_NAME']);$parent=$this->identifier($fk['REFERENCED_TABLE_NAME']);$column=$this->identifier($fk['COLUMN_NAME']);$reference=$this->identifier($fk['REFERENCED_COLUMN_NAME']);if((int)$this->db->run("SELECT COUNT(*) FROM $child c LEFT JOIN $parent p ON c.$column=p.$reference WHERE c.$column IS NOT NULL AND p.$reference IS NULL")->fetchColumn())throw new \RuntimeException('Restored foreign keys are invalid.');}
                if(!$this->db->isMysql()&&$this->db->all('PRAGMA foreign_key_check'))throw new \RuntimeException('Restored foreign keys are invalid.');
                if($this->db->pdo->inTransaction())$this->db->pdo->commit();
            }catch(\Throwable $e){if($this->db->pdo->inTransaction())$this->db->pdo->rollBack();throw $e;}finally{fclose($handle);$this->db->run($this->db->isMysql()?'SET FOREIGN_KEY_CHECKS=1':'PRAGMA foreign_keys=ON');}
            $success=true;return ['tables'=>count($counts),'rows'=>array_sum($counts),'files'=>count($created),'directory'=>$directory];
        }finally{$zip->close();if($owned&&!$success){foreach(array_reverse($created)as$file)if(is_file($file))unlink($file);foreach([$directory.'/invoices',$directory]as$dir)if(is_dir($dir))rmdir($dir);}}
    }
}
