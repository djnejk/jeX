<?php
declare(strict_types=1);
namespace Tests;
use App\Workspace\AresService;
use App\Core\HttpError;
use App\Notifications\HttpClient;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
final class AresTest extends TestCase
{
    private const OWNER=['id'=>1,'role'=>'owner'];
    private function error(int $status,callable $call):void
    {
        try{$call();self::fail('Expected '.$status);}catch(HttpError $e){self::assertSame($status,$e->status);}
    }
    public function testMapsRegistryFieldsAndNormalizesShortIcoWithoutGuessingVatStatus():void
    {
        $service=new AresService(new Support\AresHttpFixture());$d=$service->lookup(' 6947 ',self::OWNER);
        self::assertSame(['company_id'=>'00006947','title'=>'Ukázková společnost ARES','vat_id'=>'CZ00006947','street'=>'Ukázková 12/3a','city'=>'Praha','postal_code'=>'11000','country'=>'CZ'],$d);
        self::assertArrayNotHasKey('vat_payer',$d);self::assertArrayNotHasKey('email',$d);
    }
    public static function invalid():array{return [[null],[6947],[''],['00000000'],['12345678'],['6947/'],['https://example.com'],['000069470'],[['00006947']]];}
    #[DataProvider('invalid')]
    public function testInvalidInputNeverCallsUpstream(mixed $input):void
    {
        $http=new class implements HttpClient {public int $calls=0;public function get(string $url,int $timeout):array{$this->calls++;return [];}};
        $this->error(422,fn()=>(new AresService($http))->lookup($input,self::OWNER));self::assertSame(0,$http->calls);
    }
    public function testOwnerGuardRunsBeforeNetworkAndFailuresRemainSafe():void
    {
        $service=new AresService(new Support\AresHttpFixture());$this->error(403,fn()=>$service->lookup('6947',['id'=>2,'role'=>'client']));
        $this->error(404,fn()=>$service->lookup('27082440',self::OWNER));$this->error(503,fn()=>$service->lookup('00000019',self::OWNER));$this->error(502,fn()=>$service->lookup('00000027',self::OWNER));
        $throwing=new class implements HttpClient {public function get(string $url,int $timeout):array{throw new \RuntimeException('private upstream details');}};
        $this->error(503,fn()=>(new AresService($throwing))->lookup('6947',self::OWNER));
    }
    public function testVillageAddressMissingDicAndPostalLeadingZero():void
    {
        $http=new class implements HttpClient {public function get(string $url,int $timeout):array{
            if($url!=='https://ares.gov.cz/ekonomicke-subjekty-v-be/rest/ekonomicke-subjekty/00006947'||$timeout!==12)throw new \RuntimeException('Unexpected request');
            return ['status'=>200,'body'=>json_encode(['ico'=>'00006947','obchodniJmeno'=>'Ukázkový podnikatel','sidlo'=>['nazevCastiObce'=>'Vesnice','cisloDomovni'=>7,'typCisloDomovni'=>2,'nazevObce'=>'Obec','psc'=>1234,'kodStatu'=>'CZ']])];
        }};$d=(new AresService($http))->lookup('6947',self::OWNER);self::assertSame('Vesnice č. ev. 7',$d['street']);self::assertSame('01234',$d['postal_code']);self::assertSame('',$d['vat_id']);
    }
    public function testWrongIdentityAndMalformedOrOversizedFieldsAreRejected():void
    {
        foreach([['ico'=>'27082440','obchodniJmeno'=>'Wrong'],['ico'=>'00006947','obchodniJmeno'=>['invalid']],['ico'=>'00006947','obchodniJmeno'=>str_repeat('x',191)]]as$data){
            $http=new class($data) implements HttpClient {public function __construct(private array $data){}public function get(string $url,int $timeout):array{return ['status'=>200,'body'=>json_encode($this->data)];}};
            $this->error(502,fn()=>(new AresService($http))->lookup('6947',self::OWNER));
        }
    }
}
