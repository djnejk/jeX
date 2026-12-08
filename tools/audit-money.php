<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/vendor/autoload.php';
// Read-only inspection of the configured schema. Never prints values or credentials.
$config=require dirname(__DIR__).'/config.php';$db=new App\Core\Database($config['database']);
if(!$db->isMysql())throw new RuntimeException('This audit inspects the final MySQL/MariaDB schema.');
$columns=$db->all("SELECT TABLE_NAME,COLUMN_NAME,DATA_TYPE FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND (COLUMN_NAME LIKE '%!_minor' ESCAPE '!' OR DATA_TYPE IN ('decimal','numeric','float','double','real')) ORDER BY TABLE_NAME,ORDINAL_POSITION");
$invalid=[];foreach($columns as$c){echo $c['TABLE_NAME'].'.'.$c['COLUMN_NAME'].' : '.$c['DATA_TYPE']."\n";if(!in_array(strtolower($c['DATA_TYPE']),['bigint','int','integer','smallint','mediumint','tinyint'],true))$invalid[]=$c;}
if(!$columns||$invalid){fwrite(STDERR,"Money storage audit failed.\n");exit(1);}
echo 'Money storage OK: '.count($columns)." integer minor-unit columns; no decimal/float columns in the schema.\n";
