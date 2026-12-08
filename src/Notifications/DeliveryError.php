<?php
declare(strict_types=1);
namespace App\Notifications;
final class DeliveryError extends \RuntimeException
{
    public function __construct(public readonly string $safeCode,public readonly bool $retryable=true){parent::__construct($safeCode);}
}
