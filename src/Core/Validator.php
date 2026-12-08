<?php
declare(strict_types=1);
namespace App\Core;

final class Validator
{
    public static function secret(mixed $value,string $field,int $max=1024):string
    {
        if(!is_string($value)||$value===''||strlen($value)>$max||str_contains($value,"\0"))throw new HttpError(422,'Neplatná délka hesla.',[$field=>'Zkontrolujte heslo.']);
        return $value;
    }
    public static function text(mixed $value, string $field, int $max = 190, bool $required = true): string
    {
        if (!is_string($value)) throw new HttpError(422, 'Zkontrolujte vyplněné údaje.', [$field => 'Očekáván text.']);
        $value = trim($value);
        if (($required && $value === '') || mb_strlen($value) > $max || str_contains($value, "\0")) throw new HttpError(422, 'Zkontrolujte vyplněné údaje.', [$field => "Vyplňte nejvýše $max znaků."]);
        return $value;
    }
    public static function date(mixed $value, string $field): ?string
    {
        if ($value === null || $value === '') return null;
        if (!is_string($value)) throw new HttpError(422, 'Neplatné datum.', [$field => 'Použijte datum RRRR-MM-DD.']);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) throw new HttpError(422, 'Neplatné datum.', [$field => 'Datum neexistuje.']);
        return $value;
    }
    public static function choice(mixed $value, array $choices, string $field): string
    {
        if (!is_string($value) || !in_array($value, $choices, true)) throw new HttpError(422, 'Neplatná hodnota.', [$field => 'Vyberte některou z dostupných možností.']);
        return $value;
    }
    public static function integer(mixed $value, string $field, int $min, int $max): int
    {
        $result = filter_var($value, FILTER_VALIDATE_INT);
        if ($result === false || $result < $min || $result > $max) throw new HttpError(422, 'Neplatné číslo.', [$field => "Zadejte celé číslo {$min}–{$max}."]);
        return $result;
    }
}
