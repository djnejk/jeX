<?php
declare(strict_types=1);
// Isolated visual proof; never loads config.php or contacts a remote database.
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/vendor/autoload.php';
$root=dirname(__DIR__);$config=require $root.'/config.example.php';$config['app']['key']=str_repeat('f',64);$config['billing']['pdf_directory']=$root.'/storage/finance-proof';
$db=new App\Core\Database(['driver'=>'sqlite','sqlite_path'=>':memory:']);(new App\Core\Migrator($db,$root.'/database/migrations'))->migrate();$owner=['id'=>(new App\Auth\AuthService($db,$config))->seed('visual-finance-password'),'role'=>'owner'];
$billing=new App\Billing\InvoiceService($db,$config,$root);$credits=new App\Billing\InvoiceCorrectionService($db,$config,$root);
$d=$billing->save(['supplier'=>['name'=>'Ukázkový dodavatel s.r.o.','street'=>'Testovací 123','city'=>'Praha','postal_code'=>'11000','country'=>'CZ','vat_id'=>'CZ12345678'],'customer'=>['name'=>'Ukázkový odběratel','street'=>'Říční 456','city'=>'Brno','postal_code'=>'60200','country'=>'CZ'],'billing'=>['vat_payer'=>1,'payment_method'=>'cash','exchange_rate'=>'24.333333','exchange_rate_date'=>'2026-01-01','exchange_rate_valid_until'=>'2026-01-31','exchange_rate_source'=>'Pevný účetní kurz — ukázkový údaj'],'currency'=>'EUR','issue_date'=>'2026-01-01','due_date'=>'2026-01-15','taxable_date'=>'2026-01-01','items'=>[['title'=>'Vývoj aplikace — česká diakritika','quantity'=>'1','unit_price'=>'100.10','vat_percent'=>'21']]],$owner);
$d=$billing->issue($d['id'],$d['version'],$owner);file_put_contents($config['billing']['pdf_directory'].'/original.pdf',$billing->pdf($d['id'],$owner)['bytes']);
$a=$credits->create($d['id'],['kind'=>'partial','items'=>[['item_id'=>$d['items'][0]['id'],'base'=>'50.05']],'reason'=>'Dohodnuté snížení ceny o polovinu základu daně.','reason_date'=>'2026-02-01','idempotency_key'=>'visual-partial-credit-01'],$owner);file_put_contents($config['billing']['pdf_directory'].'/partial.pdf',$credits->pdf($d['id'],$owner['id'],$a['id'])['bytes']);
$b=$credits->create($d['id'],['reason'=>'Zrušení zbývající části plnění vzájemnou dohodou.','reason_date'=>'2026-02-02','idempotency_key'=>'visual-final-credit-0001'],$owner);file_put_contents($config['billing']['pdf_directory'].'/remaining.pdf',$credits->pdf($d['id'],$owner['id'],$b['id'])['bytes']);
echo "Visual proof: storage/finance-proof/{original,partial,remaining}.pdf\n";
