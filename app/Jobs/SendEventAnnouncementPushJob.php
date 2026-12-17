<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\PushDeliveryStatus;
use App\Models\DevicePushToken;
use App\Models\EventAnnouncement;
use App\Models\PushDeliveryLog;
use App\Models\User;
use App\Services\Push\PushMessage;
use App\Services\Push\PushSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;

class SendEventAnnouncementPushJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $eventAnnouncementId,
    ) {}

    public function handle(PushSender $sender): void
    {
        if (! (bool) config('push.enabled', false)) {
            return;
        }

        $event = EventAnnouncement::query()->find($this->eventAnnouncementId);
        if ($event === null) {
            return;
        }

        $title = $event->title;
        $body = $event->summary ?: mb_substr(strip_tags($event->body), 0, 180);
        $deepLinkBase = rtrim((string) config('push.deep_link_base', 'cbngo://eventos'), '/');
        $deepLink = $deepLinkBase.'/'.$event->slug;

        $message = new PushMessage(
            title: $title,
            body: $body,
            data: [
                'type' => 'event_announcement',
                'event_uuid' => $event->uuid,
                'slug' => $event->slug,
                'deep_link' => $deepLink,
            ],
        );

        $payloadSummary = [
            'title' => $title,
            'slug' => $event->slug,
            'deep_link' => $deepLink,
        ];

        User::query()
            ->where('is_active', true)
            ->with('notificationPreference')
            ->orderBy('id')
            ->chunkById(200, function (Collection $users) use ($event, $sender, $message, $payloadSummary): void {
                $matchedIds = $users
                    ->filter(fn (User $user): bool => $event->matchesAudience($user) && $user->allowsPushFor($event))
                    ->pluck('id')
                    ->all();

                if ($matchedIds === []) {
                    return;
                }

                $tokens = DevicePushToken::query()
                    ->valid()
                    ->whereIn('user_id', $matchedIds)
                    ->orderBy('id')
                    ->get();

                foreach ($tokens as $device) {
                    $result = $sender->send($device->token, $message);

                    PushDeliveryLog::query()->create([
                        'event_announcement_id' => $event->id,
                        'device_push_token_id' => $device->id,
                        'status' => $result->ok ? PushDeliveryStatus::Sent : PushDeliveryStatus::Failed,
                        'provider' => $result->provider,
                        'error_code' => $result->errorCode,
                        'error_message' => $result->errorMessage,
                        'payload_summary' => $payloadSummary,
                    ]);

                    if ($result->invalidateToken) {
                        $device->markInvalidated();
                    }
                }
            });
    }
}
