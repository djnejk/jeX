<?php
declare(strict_types=1);
namespace App\Workspace;

use App\Core\HttpError;
use App\Notifications\{HttpClient,CurlHttpClient};

final class AresService
{
    public function __construct(private HttpClient $http=new CurlHttpClient()){}

    public function lookup(mixed $input,array $user):array
    {
        WorkspaceService::requireOwner($user);
        if(!is_string($input)||!preg_match('/\A[0-9]{1,8}\z/D',trim($input)))throw new HttpError(422,'Zadejte platné české IČO (nejvýše 8 číslic).');
        $ico=str_pad(trim($input),8,'0',STR_PAD_LEFT);$sum=0;
        for($n=0;$n<7;$n++)$sum+=(int)$ico[$n]*(8-$n);
        if($ico==='00000000'||(11-$sum%11)%10!==(int)$ico[7])throw new HttpError(422,'IČO nemá platnou kontrolní číslici.');
        try{$response=$this->http->get('https://ares.gov.cz/ekonomicke-subjekty-v-be/rest/ekonomicke-subjekty/'.$ico,12);}
        catch(\Throwable){throw new HttpError(503,'ARES je momentálně nedostupný. Zkuste to později nebo údaje vyplňte ručně.');}
        if(($response['body']??false)===false||($response['errno']??0)!==0)throw new HttpError(503,'ARES je momentálně nedostupný. Zkuste to později nebo údaje vyplňte ručně.');
        if(($response['status']??0)===404)throw new HttpError(404,'Subjekt s tímto IČO nebyl v ARES nalezen.');
        if(($response['status']??0)!==200)throw new HttpError(503,'ARES nyní nemůže požadavek vyřídit. Zkuste to později.');
        if(!is_string($response['body'])||strlen($response['body'])>1048576)throw new HttpError(502,'ARES vrátil neplatnou odpověď.');
        try{$data=json_decode($response['body'],true,32,JSON_THROW_ON_ERROR);}
        catch(\JsonException){throw new HttpError(502,'ARES vrátil neplatnou odpověď. Údaje nebyly doplněny.');}
        if(!is_array($data)||($data['ico']??null)!==$ico||!is_array($data['sidlo']??[]))throw new HttpError(502,'ARES vrátil neplatnou odpověď. Údaje nebyly doplněny.');
        $title=$this->text($data['obchodniJmeno']??'');if($title==='')throw new HttpError(502,'V odpovědi ARES chybí název subjektu.');
        $a=$data['sidlo']??[];$street=$this->text($a['nazevUlice']??'');
        $house=$this->text($a['cisloDomovni']??'');$orientation=$this->text($a['cisloOrientacni']??'').$this->text($a['cisloOrientacniPismeno']??'');
        $number=($house!==''&&($a['typCisloDomovni']??1)===2?'č. ev. ':'').$house.($orientation!==''?($house!==''?'/':'').$orientation:'');
        if($street==='')$street=$this->text($a['nazevCastiObce']??$a['nazevObce']??'');
        $country=$this->text($a['kodStatu']??'');if($country==='CZE')$country='CZ';if(!preg_match('/^[A-Z]{2}$/D',$country))$country='';
        $postal=$this->text($a['pscTxt']??$a['psc']??'');if($country==='CZ'&&preg_match('/^[0-9]{1,5}$/D',$postal))$postal=str_pad($postal,5,'0',STR_PAD_LEFT);
        return ['company_id'=>$ico,'title'=>$title,'vat_id'=>$this->text($data['dic']??'',30),'street'=>$this->text(trim($street.' '.$number)),'city'=>$this->text($a['nazevObce']??'',100),'postal_code'=>$this->text($postal,20),'country'=>$country];
    }

    private function text(mixed $value,int $max=190):string
    {
        if(!is_string($value)&&!is_int($value))throw new HttpError(502,'ARES vrátil neplatné údaje.');
        $value=trim(preg_replace('/[\x00-\x1F\x7F]/u',' ',(string)$value)??'');
        if(mb_strlen($value)>$max)throw new HttpError(502,'Údaje z ARES překračují délku formuláře. Vyplňte je prosím ručně.');
        return $value;
    }
}
