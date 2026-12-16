<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\EventAnnouncement;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class EventAnnouncementPublished
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly EventAnnouncement $eventAnnouncement,
    ) {}
}
