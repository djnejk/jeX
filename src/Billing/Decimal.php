<?php
declare(strict_types=1);
namespace App\Billing;
use App\Core\HttpError;
final class Decimal
{
    public static function minor(mixed $value):int
    {
        if(!is_int($value)&&(!is_string($value)||!preg_match('/^-?[0-9]+$/D',$value)))throw new \OverflowException('Money aggregate is not an integer.');
        $result=filter_var($value,FILTER_VALIDATE_INT);
        if($result===false)throw new \OverflowException('Money aggregate exceeds the supported integer range.');
        return $result;
    }
    // JavaScript JSON numbers cannot preserve integers beyond 2^53-1. Keep their exact digits.
    public static function jsonMoney(array $data):array
    {
        foreach($data as$key=>$value){
            if(is_array($value))$data[$key]=self::jsonMoney($value);
            elseif(is_string($key)&&str_ends_with($key,'_minor')&&is_int($value)&&($value>9007199254740991||$value< -9007199254740991))$data[$key]=(string)$value;
        }
        return $data;
    }
    public static function parse(mixed $value,int $scale=2,int $maximum=999999999):int
    {
        if(!is_string($value)&&!is_int($value))throw new HttpError(422,'Částku nebo množství zadejte jako desetinný text.');
        $text=str_replace(',','.',trim((string)$value));
        if(!preg_match('/^([0-9]{1,16})(?:\.([0-9]{1,'.$scale.'}))?$/D',$text,$m))throw new HttpError(422,'Neplatná desetinná hodnota.');
        $factor=10**$scale;$whole=(int)$m[1];$fraction=(int)str_pad($m[2]??'',$scale,'0');if($whole>intdiv($maximum,$factor))throw new HttpError(422,'Částka nebo množství překračuje povolený limit.');$base=$whole*$factor;if($fraction>$maximum-$base)throw new HttpError(422,'Částka nebo množství překračuje povolený limit.');$result=$base+$fraction;
        if($result>$maximum)throw new HttpError(422,'Částka nebo množství překračuje povolený limit.');
        return $result;
    }
    public static function roundRatio(int $numerator,int $denominator):int
    {
        if($numerator<0||$denominator<=0)throw new \InvalidArgumentException('Positive rational required.');
        return intdiv($numerator+intdiv($denominator,2),$denominator);
    }
    public static function text(int $value,int $scale=2):string
    {
        $factor=10**$scale;return intdiv($value,$factor).'.'.str_pad((string)($value%$factor),$scale,'0',STR_PAD_LEFT);
    }
    public static function money(int $value,string $currency='CZK'):string
    {
        $negative=$value<0;$value=abs($value);$whole=preg_replace('/\B(?=(\d{3})+(?!\d))/',' ',(string)intdiv($value,100));
        return ($negative?'-':'').$whole.','.str_pad((string)($value%100),2,'0',STR_PAD_LEFT).' '.($currency==='CZK'?'Kč':$currency);
    }
}
