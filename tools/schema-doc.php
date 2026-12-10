<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$root=dirname(__DIR__);$db=new App\Core\Database(['driver'=>'sqlite','sqlite_path'=>':memory:']);
(new App\Core\Migrator($db,$root.'/database/migrations'))->migrate();
$text="# Databáze\n\nSchéma vývojové kostry po migraci 021. Obsahuje pouze přihlašovací, bezpečnostní a migrační základ.\n\nVygenerováno ze všech verzovaných migrací do izolované DB. Produkční číselné FK jsou BIGINT UNSIGNED, PK AUTO_INCREMENT; všechny produkční tabulky InnoDB utf8mb4. SQLite je pouze testovací dialekt. Přesná definice a indexy viz database/migrations.\n\n";
foreach($db->all("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name")as$t){
    $name=$t['name'];$text.="## $name\n\n| Sloupec | Typ | Povinný | Výchozí | PK |\n|---|---|---|---|---|\n";
    foreach($db->all("PRAGMA table_info($name)")as$c)$text.='| '.$c['name'].' | '.$c['type'].' | '.($c['notnull']?'ano':'ne').' | '.($c['dflt_value']??'NULL').' | '.($c['pk']?'ano':'').' |' . "\n";
    $fks=$db->all("PRAGMA foreign_key_list($name)");if($fks){$text.="\nVazby:\n\n";foreach($fks as$f)$text.="- {$f['from']} → {$f['table']}.{$f['to']}, ON DELETE {$f['on_delete']}.\n";}
    $text.="\n";
}
file_put_contents($root.'/docs/DATABASE.md',rtrim($text)."\n");echo "Datový slovník aktualizován.\n";
