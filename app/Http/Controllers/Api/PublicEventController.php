<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\EventAnnouncementDepartment;
use App\Enums\EventAnnouncementKind;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\EventAnnouncementResource;
use App\Models\EventAnnouncement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PublicEventController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = EventAnnouncement::query()->publishedPublic();

        $kind = EventAnnouncementKind::tryFrom((string) $request->query('kind', ''));
        if ($kind !== null) {
            $query->where('kind', $kind->value);
        }

        $department = EventAnnouncementDepartment::tryFrom((string) $request->query('department', ''));
        if ($department !== null) {
            $query->where('department', $department->value);
        }

        if ($request->boolean('upcoming')) {
            $query->whereNotNull('starts_at')->where('starts_at', '>=', now());
        }

        $perPage = min(50, max(1, $request->integer('per_page', 15)));

        $paginator = $query
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        $items = array_map(
            static fn (EventAnnouncement $item): array => EventAnnouncementResource::make($item)->forPublic()->toArray($request),
            $paginator->items(),
        );

        return response()->json([
            'data' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $event = EventAnnouncement::query()
            ->publishedPublic()
            ->where('slug', $slug)
            ->first();

        if (! $event instanceof EventAnnouncement) {
            abort(Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'event' => EventAnnouncementResource::make($event)->forPublic()->toArray($request),
        ]);
    }
}
