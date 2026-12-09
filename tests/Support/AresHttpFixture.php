<?php
declare(strict_types=1);
namespace Tests\Support;
use App\Notifications\HttpClient;
final class AresHttpFixture implements HttpClient
{
    public function get(string $url,int $timeout):array
    {
        $ico=basename($url);
        if($ico==='00000019')return ['status'=>0,'body'=>false,'errno'=>28];
        if($ico==='00000027')return ['status'=>200,'body'=>'not-json','errno'=>0];
        if($ico!=='00006947')return ['status'=>404,'body'=>'{}','errno'=>0];
        return ['status'=>200,'errno'=>0,'body'=>json_encode(['ico'=>$ico,'obchodniJmeno'=>'Ukázková společnost ARES','dic'=>'CZ00006947','sidlo'=>['nazevUlice'=>'Ukázková','cisloDomovni'=>12,'cisloOrientacni'=>3,'cisloOrientacniPismeno'=>'a','nazevObce'=>'Praha','psc'=>11000,'kodStatu'=>'CZ']],JSON_THROW_ON_ERROR)];
    }
}
