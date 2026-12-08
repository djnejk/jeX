<?php
declare(strict_types=1);
namespace App\Core;
final class LocalTime
{
    public static function utc(string $value,string $occurrence='earlier'):string
    {
        Validator::choice($occurrence,['earlier','later'],'occurrence');$utc=new \DateTimeZone('UTC');$zone=new \DateTimeZone('Europe/Prague');
        $wall=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value,$utc);if(!$wall||$wall->format('Y-m-d\TH:i')!==$value)throw new HttpError(422,'Místní datum a čas není platný.');
        $stamp=$wall->getTimestamp();$offsets=array_unique(array_column($zone->getTransitions($stamp-86400,$stamp+86400),'offset'));$candidates=[];
        foreach($offsets as$offset){$candidate=(new \DateTimeImmutable('@'.($stamp-$offset)))->setTimezone($zone);if($candidate->format('Y-m-d\TH:i')===$value)$candidates[]=$stamp-$offset;}
        if(!$candidates)throw new HttpError(422,'Zadaný místní čas při změně času neexistuje.');sort($candidates,SORT_NUMERIC);return gmdate('Y-m-d H:i:s',$occurrence==='later'?end($candidates):$candidates[0]);
    }
}
