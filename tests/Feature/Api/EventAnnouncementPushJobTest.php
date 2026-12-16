<?php

declare(strict_types=1);

use App\Enums\EventAnnouncementStatus;
use App\Enums\PushDeliveryStatus;
use App\Enums\UserRole;
use App\Events\EventAnnouncementPublished;
use App\Jobs\SendEventAnnouncementPushJob;
use App\Models\DevicePushToken;
use App\Models\EventAnnouncement;
use App\Models\PushDeliveryLog;
use App\Models\User;
use App\Services\Push\PushMessage;
use App\Services\Push\PushSender;
use App\Services\Push\PushSendResult;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\withToken;

test('publishing an event enqueues push job when push is enabled', function (): void {
    Config::set('push.enabled', true);
    Queue::fake();

    $admin = User::factory()->create([
        'is_active' => true,
        'role' => UserRole::SUPER_ADMIN,
    ]);

    $event = EventAnnouncement::factory()->create([
        'status' => EventAnnouncementStatus::DRAFT,
        'created_by' => $admin->id,
    ]);

    withToken($admin->createToken('web')->plainTextToken)
        ->postJson("/api/events/{$event->id}/publish")
        ->assertOk();

    Queue::assertPushed(SendEventAnnouncementPushJob::class, function (SendEventAnnouncementPushJob $job) use ($event): bool {
        return $job->eventAnnouncementId === $event->id;
    });
});

test('push job sends only to audience tokens and logs failures with invalidation', function (): void {
    Config::set('push.enabled', true);
    Config::set('push.driver', 'log');

    $included = User::factory()->create([
        'is_active' => true,
        'role' => UserRole::MINISTER,
    ]);
    $excluded = User::factory()->create([
        'is_active' => true,
        'role' => UserRole::CHURCH_REPRESENTATIVE,
    ]);

    $goodDevice = DevicePushToken::query()->create([
        'user_id' => $included->id,
        'platform' => 'android',
        'token' => str_repeat('g', 40),
        'token_hash' => DevicePushToken::hashToken(str_repeat('g', 40)),
        'device_key' => 'good',
        'last_seen_at' => now(),
    ]);

    $badDevice = DevicePushToken::query()->create([
        'user_id' => $included->id,
        'platform' => 'ios',
        'token' => str_repeat('h', 40),
        'token_hash' => DevicePushToken::hashToken(str_repeat('h', 40)),
        'device_key' => 'bad',
        'last_seen_at' => now(),
    ]);

    DevicePushToken::query()->create([
        'user_id' => $excluded->id,
        'platform' => 'android',
        'token' => str_repeat('i', 40),
        'token_hash' => DevicePushToken::hashToken(str_repeat('i', 40)),
        'device_key' => 'excluded',
        'last_seen_at' => now(),
    ]);

    $event = EventAnnouncement::factory()->create([
        'status' => EventAnnouncementStatus::PUBLISHED,
        'audience_roles' => [UserRole::MINISTER->value],
        'audience_departments' => null,
        'published_at' => now(),
    ]);

    $this->app->instance(PushSender::class, new class implements PushSender
    {
        public function send(string $deviceToken, PushMessage $message): PushSendResult
        {
            if (str_ends_with($deviceToken, 'hhhhhhhh')) {
                return PushSendResult::failure('fake', 'UNREGISTERED', 'gone', invalidateToken: true);
            }

            return PushSendResult::success('fake');
        }
    });

    (new SendEventAnnouncementPushJob($event->id))->handle(app(PushSender::class));

    expect(PushDeliveryLog::query()->where('event_announcement_id', $event->id)->count())->toBe(2);
    expect(PushDeliveryLog::query()->where('status', PushDeliveryStatus::Sent)->count())->toBe(1);
    expect(PushDeliveryLog::query()->where('status', PushDeliveryStatus::Failed)->count())->toBe(1);
    expect($goodDevice->fresh()?->invalidated_at)->toBeNull();
    expect($badDevice->fresh()?->invalidated_at)->not->toBeNull();
    expect(PushDeliveryLog::query()->where('device_push_token_id', DevicePushToken::query()
        ->where('device_key', 'excluded')->value('id'))->exists())->toBeFalse();
});

test('listener does not enqueue when push is disabled', function (): void {
    Config::set('push.enabled', false);
    Queue::fake();

    $event = EventAnnouncement::factory()->create([
        'status' => EventAnnouncementStatus::PUBLISHED,
    ]);

    EventAnnouncementPublished::dispatch($event);

    Queue::assertNothingPushed();
});
