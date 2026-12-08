<?php
declare(strict_types=1);
namespace App\Notifications;
interface Transport { public function send(array $payload): void; }
