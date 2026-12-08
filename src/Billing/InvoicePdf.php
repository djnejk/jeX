<?php
declare(strict_types=1);
namespace App\Billing;
use Dompdf\{Dompdf,Options};
final class InvoicePdf
{
    public function __construct(private string $root,private string $directory){}
    public function directory():string
    {
        if(str_contains($this->directory,'://'))throw new \RuntimeException('Invalid PDF directory.');
        if(!is_dir($this->directory)&&!mkdir($this->directory,0700,true))throw new \RuntimeException('PDF directory unavailable.');
        $path=realpath($this->directory);$public=realpath($this->root.'/public');
        if(!$path||($public&&(strtolower($path)===strtolower($public)||str_starts_with(strtolower($path),strtolower($public).DIRECTORY_SEPARATOR))))throw new \RuntimeException('Invoice storage must be private.');
        return $path;
    }
    public function render(array $invoice):string
    {
        $cache=$this->root.'/storage/pdf-cache';if(!is_dir($cache))mkdir($cache,0700,true);
        $options=new Options(['isRemoteEnabled'=>false,'isPhpEnabled'=>false,'isJavascriptEnabled'=>false,'defaultFont'=>'DejaVu Sans','fontCache'=>$cache,'tempDir'=>$cache,'chroot'=>$this->root.'/vendor/dompdf/dompdf/lib/fonts']);
        $pdf=new Dompdf($options);$pdf->loadHtml($this->html($invoice),'UTF-8');$pdf->setPaper('A4');$pdf->render();
        $canvas=$pdf->getCanvas();$font=$pdf->getFontMetrics()->getFont('DejaVu Sans','normal');
        $canvas->page_text(40,811,'jeX by DjDevs.eu',$font,8,[.5,.5,.5]);$canvas->page_text(490,811,'{PAGE_NUM} / {PAGE_COUNT}',$font,8,[.5,.5,.5]);
        return $pdf->output();
    }
    public function html(array $i):string
    {
        $html=$this->baseHtml($i);if(($i['document_type']??'')==='correction'){$html=str_replace('K úhradě','Rozdíl celkem',$html);$html=preg_replace('~<div class="bank">.*?</div>~s','',$html);}
        if(!$i['billing']['vat_payer'])return $html;
        $foreign=$i['currency']!=='CZK'&&isset($i['tax_czk_minor']);$groups=[];foreach($i['items']as$item){$rate=(int)$item['vat_bp'];$groups[$rate]??=['base'=>0,'tax'=>0,'czk'=>0];$groups[$rate]['base']+=(int)$item['base_minor'];$groups[$rate]['tax']+=(int)$item['tax_minor'];$groups[$rate]['czk']+=(int)($item['tax_czk_minor']??0);}ksort($groups);
        $table='<table class="items"><thead><tr><th>Sazba DPH</th><th class="right">Základ daně</th><th class="right">Daň</th>'.($foreign?'<th class="right">Daň v CZK</th>':'').'</tr></thead><tbody>';
        foreach($groups as$rate=>$amount)$table.='<tr><td>'.Decimal::text($rate).' %</td><td class="right">'.Decimal::money($amount['base'],$i['currency']).'</td><td class="right">'.Decimal::money($amount['tax'],$i['currency']).'</td>'.($foreign?'<td class="right">'.Decimal::money($amount['czk'],'CZK').'</td>':'').'</tr>';
        $html=str_replace('<table class="summary">',$table.'</tbody></table><table class="summary">',$html);
        if($foreign){$e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');$b=$i['billing'];$rate=str_replace('.',',',rtrim(rtrim(Decimal::text((int)$b['exchange_rate_micros'],6),'0'),'.'));$extra='<tr><td>DPH v české měně</td><td class="right">'.Decimal::money((int)$i['tax_czk_minor'],'CZK').'</td></tr>';$html=str_replace('<tr class="total">',$extra.'<tr class="total">',$html);$info='<div class="note">Kurz 1 '.$e($i['currency']).' = '.$e($rate).' CZK; platný od '.$e((new \DateTimeImmutable($b['exchange_rate_date']))->format('d. m. Y')).(!empty($b['exchange_rate_valid_until'])?' do '.$e((new \DateTimeImmutable($b['exchange_rate_valid_until']))->format('d. m. Y')):'').'. Zdroj/metoda: '.$e($b['exchange_rate_source']).'</div>';$html=str_replace('</body>',$info.'</body>',$html);}
        return $html;
    }

    private function baseHtml(array $i):string
    {
        $e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');$currency=$i['currency'];
        $party=static function(array $p)use($e):string {return '<strong>'.$e($p['name']).'</strong><br>'.$e($p['street']).'<br>'.$e($p['postal_code'].' '.$p['city']).'<br>'.$e($p['country']).(!empty($p['company_id'])?'<br>IČO: '.$e($p['company_id']):'').(!empty($p['vat_id'])?'<br>DIČ: '.$e($p['vat_id']):'');};
        $date=static fn($v)=>$v?(new \DateTimeImmutable($v))->format('d. m. Y'):'';
        $rows='';foreach($i['items']as$item)$rows.='<tr><td class="name">'.$e($item['title']).'</td><td class="right">'.$e(rtrim(rtrim(Decimal::text((int)$item['quantity_milli'],3),'0'),'.')).' '.$e($item['unit']).'</td><td class="right">'.$e(Decimal::money((int)$item['unit_price_minor'],$currency)).'</td><td class="right">'.$e(Decimal::text((int)$item['discount_bp'])).'%</td><td class="right">'.$e(Decimal::text((int)$item['vat_bp'])).'%</td><td class="right">'.$e(Decimal::money((int)$item['total_minor'],$currency)).'</td></tr>';
        $b=$i['billing'];$documentTitle=($i['document_type']??'')==='correction'?($b['vat_payer']?'Opravný daňový doklad':'Opravný doklad'):'Faktura';
        return '<!doctype html><html lang="cs"><head><meta charset="utf-8"><style>@page{margin:40px 38px 55px}body{font-family:"DejaVu Sans",sans-serif;font-size:10px;color:#292936;line-height:1.55}h1{font-size:28px;letter-spacing:-1px;margin:0 0 5px}h2{font-size:10px;font-weight:normal;color:#858292;text-transform:uppercase;letter-spacing:1px;margin:0 0 14px}.purple{color:#7561d8}h1 .purple{display:block;font-size:22px;letter-spacing:0;white-space:nowrap}.muted{color:#777582}.header{width:100%;margin-bottom:34px}.header td{vertical-align:top}.parties{width:100%;margin-bottom:30px}.parties td{width:50%;vertical-align:top;padding-right:25px}.parties strong{font-size:13px}.details{width:100%;background:#f5f3fa;margin:20px 0;padding:12px}.details td{vertical-align:top}.label{font-size:8px;color:#777582}.items{width:100%;border-collapse:collapse;table-layout:fixed;margin:25px 0}.items th{text-align:left;padding:10px 6px;font-size:8px;color:#777582;border-bottom:2px solid #7561d8}.items td{padding:10px 6px;border-bottom:1px solid #e8e5ee;vertical-align:top;font-size:8px;word-wrap:break-word}.items .name{width:31%;white-space:pre-wrap}.right{text-align:right!important}thead{display:table-header-group}tr{page-break-inside:avoid}.summary{width:55%;margin-left:auto;border-collapse:collapse}.summary td{padding:7px}.total{font-weight:bold;font-size:15px;color:#7561d8;background:#f1eef9}.note{margin-top:30px;white-space:pre-wrap;font-size:9px}.bank{margin-top:25px;border:1px solid #e8e5ee;padding:15px}</style></head><body><table class="header"><tr><td><h1>'.$e($documentTitle).' <span class="purple">'.$e($i['number']).'</span></h1><span class="muted">'.($b['vat_payer']?'Daňový doklad':'Dodavatel není plátce DPH').'</span></td><td class="right muted">'.$e($i['supplier']['name']).'</td></tr></table><table class="parties"><tr><td><h2>Dodavatel</h2>'.$party($i['supplier']).'</td><td><h2>Odběratel</h2>'.$party($i['customer']).'</td></tr></table><table class="details"><tr><td><span class="label">VYSTAVENO</span><br>'.$e($date($i['issue_date'])).'</td><td><span class="label">SPLATNOST</span><br>'.$e($date($i['due_date'])).'</td><td><span class="label">'.($b['vat_payer']?'DUZP':'ZPŮSOB PLATBY').'</span><br>'.$e($b['vat_payer']?$date($i['taxable_date']):($b['payment_method']==='bank'?'Bankovním převodem':$b['payment_method'])).'</td></tr></table><table class="items"><thead><tr><th style="width:31%">Položka</th><th class="right" style="width:13%">Množství</th><th class="right" style="width:18%">Jedn. cena</th><th class="right" style="width:9%">Sleva</th><th class="right" style="width:9%">DPH</th><th class="right" style="width:20%">Celkem</th></tr></thead><tbody>'.$rows.'</tbody></table><table class="summary"><tr><td>Základ celkem</td><td class="right">'.$e(Decimal::money((int)$i['subtotal_minor'],$currency)).'</td></tr><tr><td>DPH celkem</td><td class="right">'.$e(Decimal::money((int)$i['tax_minor'],$currency)).'</td></tr><tr class="total"><td>K úhradě</td><td class="right">'.$e(Decimal::money((int)$i['total_minor'],$currency)).'</td></tr></table><div class="bank">Bankovní účet: <strong>'.$e($b['bank_account']).'</strong><br>Variabilní symbol: <strong>'.$e($b['variable_symbol']).'</strong>'.(!empty($b['iban'])?'<br>IBAN: '.$e($b['iban']):'').(!empty($b['bic'])?'<br>BIC/SWIFT: '.$e($b['bic']):'').(!empty($b['constant_symbol'])?'<br>Konstantní symbol: '.$e($b['constant_symbol']):'').(!empty($b['specific_symbol'])?'<br>Specifický symbol: '.$e($b['specific_symbol']):'').'</div><div class="note">'.$e($b['note']).'</div></body></html>';
    }
    public function store(string $key,string $bytes):void
    {
        if(!preg_match('/^[a-f0-9]{48}$/D',$key))throw new \InvalidArgumentException('Invalid PDF key.');
        $path=$this->directory().DIRECTORY_SEPARATOR.$key.'.pdf';$handle=fopen($path,'x+b');
        if(!$handle)throw new \RuntimeException('Cannot archive invoice.');
        try{if(fwrite($handle,$bytes)!==strlen($bytes))throw new \RuntimeException('Incomplete PDF write.');fflush($handle);}catch(\Throwable $e){fclose($handle);unlink($path);throw $e;}
        fclose($handle);
    }
    public function remove(string $key):void {if(preg_match('/^[a-f0-9]{48}$/D',$key)){ $path=$this->directory().DIRECTORY_SEPARATOR.$key.'.pdf';if(is_file($path))unlink($path);}}
    public function read(string $key,string $hash):string
    {
        if(!preg_match('/^[a-f0-9]{48}$/D',$key))throw new \RuntimeException('Missing PDF archive.');
        $path=$this->directory().DIRECTORY_SEPARATOR.$key.'.pdf';$bytes=is_file($path)?file_get_contents($path):false;
        if($bytes===false||!hash_equals($hash,hash('sha256',$bytes)))throw new \RuntimeException('PDF archive integrity check failed.');
        return $bytes;
    }
}
