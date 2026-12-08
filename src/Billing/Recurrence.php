<?php
declare(strict_types=1);
namespace App\Billing;
use App\Core\{HttpError,Validator};
final class Recurrence
{
    public static function indexOnOrAfter(string $anchor,string $unit,int $count,string $target):int
    {
        Validator::date($target,'target');self::date($anchor,$unit,$count,0);$a=new \DateTimeImmutable($anchor);$t=new \DateTimeImmutable($target);
        if($target<=$anchor)return 0;
        $distance=in_array($unit,['month','year'],true)?((int)$t->format('Y')-(int)$a->format('Y'))*12+(int)$t->format('n')-(int)$a->format('n'):(int)$a->diff($t)->format('%a');
        $factor=$count*match($unit){'week'=>7,'year'=>12,default=>1};$index=intdiv($distance,$factor);
        return self::date($anchor,$unit,$count,$index)<$target?$index+1:$index;
    }
    public static function date(string $anchor,string $unit,int $count,int $index):string
    {
        Validator::date($anchor,'anchor');Validator::choice($unit,['day','week','month','year'],'unit');
        if($count<1||$count>120||$index<0||$index>1000000)throw new HttpError(422,'Interval nebo pořadí období je mimo podporovaný rozsah.');
        $start=new \DateTimeImmutable($anchor,new \DateTimeZone('UTC'));
        if(in_array($unit,['day','week'],true))$date=$start->modify('+'.($count*$index*($unit==='week'?7:1)).' days')->format('Y-m-d');
        else{
            $months=((int)$start->format('Y'))*12+(int)$start->format('n')-1+$count*$index*($unit==='year'?12:1);$year=intdiv($months,12);$month=$months%12+1;
            if($year<1||$year>9999)throw new HttpError(422,'Datum dalšího období je mimo podporovaný rozsah.');
            $first=sprintf('%04d-%02d-01',$year,$month);$day=min((int)$start->format('j'),(int)(new \DateTimeImmutable($first))->format('t'));$date=sprintf('%04d-%02d-%02d',$year,$month,$day);
        }
        if(strlen($date)!==10)throw new HttpError(422,'Datum dalšího období je mimo podporovaný rozsah.');return $date;
    }
}
