<?php
declare(strict_types=1);
namespace Tests;
use App\Core\{HttpError,LocalTime};
use PHPUnit\Framework\TestCase;
final class LocalTimeTest extends TestCase
{
    public function testPragueRepeatedHourHasTwoExplicitInstantsAndSpringGapIsRejected():void
    {
        self::assertSame('2030-10-27 00:30:00',LocalTime::utc('2030-10-27T02:30','earlier'));self::assertSame('2030-10-27 01:30:00',LocalTime::utc('2030-10-27T02:30','later'));self::assertSame('2030-01-01 11:30:00',LocalTime::utc('2030-01-01T12:30','later'));
        foreach(['2030-03-31T02:30','2030-02-30T12:00']as$time)try{LocalTime::utc($time);self::fail('Expected invalid local time');}catch(HttpError $e){self::assertSame(422,$e->status);}
    }
}
