<?php

declare(strict_types=1);

namespace App\Services\Push;

use Illuminate\Support\Facades\Log;

final class LogPushSender implements PushSender
{
    public function send(string $deviceToken, PushMessage $message): PushSendResult
    {
        Log::info('push.log_driver', [
            'token_suffix' => substr($deviceToken, -8),
            'title' => $message->title,
            'body' => $message->body,
            'data' => $message->data,
        ]);

        return PushSendResult::success('log');
    }
}
