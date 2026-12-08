<?php
declare(strict_types=1);
namespace App\Billing;
use App\Core\{HttpError,Validator as V};
final class ExchangeRate
{
    public static function settings(array $input,array $existing=[]):?array
    {
        $raw=$input['exchange_rate']??(isset($existing['exchange_rate_micros'])?Decimal::text((int)$existing['exchange_rate_micros'],6):'');if($raw===''||$raw===null)return null;
        $rate=Decimal::parse($raw,6,999999999);if(!$rate)throw new HttpError(422,'Kurz musí být kladný.');$date=V::date($input['exchange_rate_date']??$existing['exchange_rate_date']??null,'exchange_rate_date')??throw new HttpError(422,'Vyplňte datum platnosti použitého kurzu.');$until=V::date($input['exchange_rate_valid_until']??$existing['exchange_rate_valid_until']??null,'exchange_rate_valid_until');if($until&&$until<$date)throw new HttpError(422,'Platnost kurzu nesmí končit před začátkem.');$source=V::text($input['exchange_rate_source']??$existing['exchange_rate_source']??'','exchange_rate_source',120);
        return ['exchange_rate_micros'=>$rate,'exchange_rate_date'=>$date,'exchange_rate_valid_until'=>$until,'exchange_rate_source'=>$source];
    }
    public static function convert(int $minor,int $rate):int
    {
        if($minor<0||$rate<1||$rate>999999999)throw new \InvalidArgumentException('Invalid conversion.');$whole=intdiv($minor,1000000);if($whole>intdiv(PHP_INT_MAX,$rate))throw new HttpError(422,'Přepočtená částka překračuje limit.');$base=$whole*$rate;$rest=Decimal::roundRatio(($minor%1000000)*$rate,1000000);if($base>PHP_INT_MAX-$rest)throw new HttpError(422,'Přepočtená částka překračuje limit.');return $base+$rest;
    }
    public static function requireValid(?array $settings,string $date):void
    {
        if(!$settings||$settings['exchange_rate_date']>$date||($settings['exchange_rate_valid_until']&&$settings['exchange_rate_valid_until']<$date))throw new HttpError(422,'Pro DUZP vyplňte platný kurz CZK za 1 jednotku měny, datum platnosti a zdroj.');
    }
    public static function input(array $settings):array{return ['exchange_rate'=>Decimal::text((int)$settings['exchange_rate_micros'],6)]+array_intersect_key($settings,array_flip(['exchange_rate_date','exchange_rate_valid_until','exchange_rate_source']));}
}
