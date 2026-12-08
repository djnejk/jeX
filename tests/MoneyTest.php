<?php
declare(strict_types=1);
namespace Tests;
use App\Billing\{Decimal,InvoiceLine};
use App\Core\{Database,HttpError,Migrator};
use PHPUnit\Framework\TestCase;
final class MoneyTest extends TestCase
{
    public function testExactCentsParsingAdditionAndLineRounding():void
    {
        self::assertSame(12345,Decimal::parse('123,45'));self::assertSame(29,Decimal::parse('0.29'));self::assertSame(30,Decimal::parse('0.10')+Decimal::parse('0.20'));self::assertSame(100001,Decimal::parse('1000.01'));
        $line=InvoiceLine::calculate(['title'=>'Cents','quantity'=>'3','unit_price'=>'0.10'],false);self::assertSame(30,$line['total_minor']);self::assertIsInt($line['total_minor']);
        $half=InvoiceLine::calculate(['title'=>'Half cent','quantity'=>'0.5','unit_price'=>'0.01'],false);self::assertSame(1,$half['base_minor']);
        $vat=InvoiceLine::calculate(['title'=>'VAT','quantity'=>'1','unit_price'=>'100.01','discount_percent'=>'10','vat_percent'=>'21'],true);self::assertSame(9001,$vat['base_minor']);self::assertSame(1890,$vat['tax_minor']);self::assertSame(10891,$vat['total_minor']);
        foreach([0.29,'0.001','1e2','1.2.3','-1.00']as$input){try{Decimal::parse($input);self::fail('Unsafe money input');}catch(HttpError $e){self::assertSame(422,$e->status);}}
    }
    public function testMaximumLineAndInvoiceRemainIntegerWithoutFloatOverflow():void
    {
        $line=InvoiceLine::calculate(['title'=>'Boundary','quantity'=>'10000','unit_price'=>'9999999.99','vat_percent'=>'21'],true);self::assertSame(9999999990000,$line['base_minor']);self::assertSame(2099999997900,$line['tax_minor']);self::assertSame(12099999987900,$line['total_minor']);$total=array_sum(array_fill(0,200,$line['total_minor']));self::assertIsInt($total);self::assertSame(2419999997580000,$total);
    }
    public function testFractionalQuantityAndDiscountRoundOnceWithoutCreatingExtraCent():void
    {
        $a=InvoiceLine::calculate(['title'=>'2.5 × 1 cent at 50%','quantity'=>'2.5','unit_price'=>'0.01','discount_percent'=>'50'],false);self::assertSame(1,$a['base_minor']);
        $b=InvoiceLine::calculate(['title'=>'1.5 × 1 cent at 90%','quantity'=>'1.5','unit_price'=>'0.01','discount_percent'=>'10'],false);self::assertSame(1,$b['base_minor']);
        $c=InvoiceLine::calculate(['title'=>'Exact half','quantity'=>'3','unit_price'=>'0.01','discount_percent'=>'50'],false);self::assertSame(2,$c['base_minor']);
    }
    public function testLargeJsonMoneyPreservesEveryCentAndAggregateOverflowFailsExplicitly():void
    {
        $data=Decimal::jsonMoney(['data'=>['total_minor'=>9007199254740993,'small_minor'=>29,'title'=>'Test'],'amount_minor'=>'12345']);self::assertSame('9007199254740993',$data['data']['total_minor']);self::assertSame(29,$data['data']['small_minor']);self::assertSame('12345',$data['amount_minor']);self::assertStringContainsString('"9007199254740993"',json_encode($data));self::assertSame(9007199254740993,Decimal::minor('9007199254740993'));
        try{Decimal::minor('9223372036854775808');self::fail('Aggregate overflow');}catch(\OverflowException $e){self::assertStringContainsString('range',$e->getMessage());}
    }
    public function testEveryMoneyColumnUsesIntegerStorageAndNoDecimalOrFloatSchema():void
    {
        $db=new Database(['driver'=>'sqlite','sqlite_path'=>':memory:']);(new Migrator($db,dirname(__DIR__).'/database/migrations'))->migrate();$count=0;$invalid=[];
        foreach($db->all("SELECT name FROM sqlite_master WHERE type='table'")as$t)foreach($db->all('PRAGMA table_info('.$t['name'].')')as$c){if(preg_match('/float|double|decimal|numeric|real/i',$c['type']))$invalid[]=$t['name'].'.'.$c['name'];if(str_ends_with($c['name'],'_minor')){if(strtoupper($c['type'])!=='BIGINT')$invalid[]=$t['name'].'.'.$c['name'];$count++;}}
        self::assertSame([],$invalid);self::assertSame(24,$count);
    }
}
