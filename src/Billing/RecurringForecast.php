<?php
declare(strict_types=1);
namespace App\Billing;
final class RecurringForecast
{
    /** Read-only projection of unprocessed periods; never creates an invoice or advances a cursor. */
    public static function dates(array $service,array $pauses,string $from,string $to,int $limit=735):array
    {
        if($service['status']!=='active')return [];
        $index=max((int)$service['next_index'],Recurrence::indexOnOrAfter($service['anchor_date'],$service['interval_unit'],(int)$service['interval_count'],$from));$out=[];
        for($step=0;$step<max(1,$limit)+count($pauses)+2;$step++){
            try{$date=Recurrence::date($service['anchor_date'],$service['interval_unit'],(int)$service['interval_count'],$index);}catch(\App\Core\HttpError){break;}
            if($date>=$to||($service['end_date']&&$date>$service['end_date']))break;
            $paused=false;foreach($pauses as$p)if($p['starts_on']<=$date&&(!$p['ends_on']||$p['ends_on']>$date)){
                if(!$p['ends_on'])return $out;
                $index=max($index+1,Recurrence::indexOnOrAfter($service['anchor_date'],$service['interval_unit'],(int)$service['interval_count'],$p['ends_on']));$paused=true;break;
            }
            if($paused)continue;$out[]=$date;if(count($out)>=$limit)break;$index++;
        }
        return $out;
    }
}
