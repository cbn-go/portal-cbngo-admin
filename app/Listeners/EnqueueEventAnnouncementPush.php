<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\EventAnnouncementPublished;
use App\Jobs\SendEventAnnouncementPushJob;

final class EnqueueEventAnnouncementPush
{
    public function handle(EventAnnouncementPublished $event): void
    {
        if (! (bool) config('push.enabled', false)) {
            return;
        }

        SendEventAnnouncementPushJob::dispatch($event->eventAnnouncement->id);
    }
}
