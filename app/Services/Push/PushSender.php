<?php

declare(strict_types=1);

namespace App\Services\Push;

interface PushSender
{
    public function send(string $deviceToken, PushMessage $message): PushSendResult;
}
