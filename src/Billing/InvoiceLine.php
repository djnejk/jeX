<?php
declare(strict_types=1);
namespace App\Billing;
use App\Core\{HttpError,Validator as V};
final class InvoiceLine
{
    public static function calculate(array $item,bool $vatPayer):array
    {
        $qty=Decimal::parse($item['quantity']??'1',3,10000000);if(!$qty)throw new HttpError(422,'Množství musí být větší než nula.');
        $price=Decimal::parse($item['unit_price']??'0');$discount=Decimal::parse($item['discount_percent']??'0',2,10000);$vat=Decimal::parse($item['vat_percent']??'0',2,10000);
        if(!in_array($vat,[0,1200,2100],true))throw new HttpError(422,'Podporované sazby DPH jsou 0, 12 a 21 %.');
        if(!$vatPayer&&$vat)throw new HttpError(422,'Neplátce DPH nemůže účtovat DPH.');
        // Round the discounted base only once. Quotient/remainder avoids the overflowing triple product.
        $numerator=$qty*$price;$factor=10000-$discount;$denominator=10000000;
        $base=intdiv($numerator,$denominator)*$factor+Decimal::roundRatio(($numerator%$denominator)*$factor,$denominator);$tax=Decimal::roundRatio($base*$vat,10000);
        return ['title'=>V::text($item['title']??'','title',500),'quantity_milli'=>$qty,'unit'=>V::text($item['unit']??'ks','unit',30),'unit_price_minor'=>$price,'discount_bp'=>$discount,'vat_bp'=>$vat,'base_minor'=>$base,'tax_minor'=>$tax,'total_minor'=>$base+$tax];
    }
    public static function input(array $row):array
    {
        return ['title'=>$row['title'],'quantity'=>Decimal::text((int)$row['quantity_milli'],3),'unit'=>$row['unit'],'unit_price'=>Decimal::text((int)$row['unit_price_minor']),'discount_percent'=>Decimal::text((int)$row['discount_bp']),'vat_percent'=>Decimal::text((int)$row['vat_bp'])];
    }
}
