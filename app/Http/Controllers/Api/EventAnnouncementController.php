<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\EventAnnouncementDepartment;
use App\Enums\EventAnnouncementKind;
use App\Enums\EventAnnouncementStatus;
use App\Events\EventAnnouncementPublished;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Events\StoreEventAnnouncementRequest;
use App\Http\Requests\Api\Events\UpdateEventAnnouncementRequest;
use App\Http\Resources\Api\EventAnnouncementResource;
use App\Models\EventAnnouncement;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class EventAnnouncementController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', EventAnnouncement::class);

        $query = EventAnnouncement::query()->visibleTo($user);

        $kind = EventAnnouncementKind::tryFrom((string) $request->query('kind', ''));
        if ($kind !== null) {
            $query->where('kind', $kind->value);
        }

        $department = EventAnnouncementDepartment::tryFrom((string) $request->query('department', ''));
        if ($department !== null) {
            $query->where('department', $department->value);
        }

        if ($user->role->hasAdminPanelAccess()) {
            $statusParam = (string) $request->query('status', 'all');
            if ($statusParam !== 'all') {
                $status = EventAnnouncementStatus::tryFrom($statusParam);
                if ($status !== null) {
                    $query->where('status', $status->value);
                }
            }
        }

        if ($request->boolean('upcoming')) {
            $query->whereNotNull('starts_at')->where('starts_at', '>=', now());
        }

        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(static function (Builder $q) use ($like): void {
                $q->where('title', 'like', $like)
                    ->orWhere('summary', 'like', $like);
            });
        }

        $perPage = min(50, max(1, $request->integer('per_page', 15)));

        $paginator = $query
            ->orderByDesc('published_at')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        $items = array_map(
            static fn (EventAnnouncement $item): array => EventAnnouncementResource::make($item)->toArray($request),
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

    public function show(Request $request, EventAnnouncement $event): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('view', $event);

        return response()->json([
            'event' => EventAnnouncementResource::make($event)->toArray($request),
        ]);
    }

    public function store(StoreEventAnnouncementRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('create', EventAnnouncement::class);

        $validated = $request->validated();

        $event = EventAnnouncement::create([
            ...$validated,
            'status' => EventAnnouncementStatus::DRAFT,
            'is_public' => (bool) ($validated['is_public'] ?? false),
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        return response()->json([
            'event' => EventAnnouncementResource::make($event)->toArray($request),
        ], Response::HTTP_CREATED);
    }

    public function update(UpdateEventAnnouncementRequest $request, EventAnnouncement $event): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $event);

        if ($event->status === EventAnnouncementStatus::ARCHIVED) {
            return $this->invalidStatusTransition('Itens arquivados não podem ser editados.');
        }

        $validated = $request->validated();
        $event->fill($validated);
        $event->updated_by = $user->id;
        $event->save();

        return response()->json([
            'event' => EventAnnouncementResource::make($event)->toArray($request),
        ]);
    }

    public function publish(Request $request, EventAnnouncement $event): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('publish', $event);

        if ($event->status !== EventAnnouncementStatus::DRAFT) {
            return $this->invalidStatusTransition('Apenas itens em rascunho podem ser publicados.');
        }

        $event->forceFill([
            'status' => EventAnnouncementStatus::PUBLISHED,
            'published_at' => now(),
            'published_by' => $user->id,
            'updated_by' => $user->id,
        ])->save();

        EventAnnouncementPublished::dispatch($event);

        return response()->json([
            'event' => EventAnnouncementResource::make($event)->toArray($request),
        ]);
    }

    public function archive(Request $request, EventAnnouncement $event): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('archive', $event);

        if ($event->status === EventAnnouncementStatus::ARCHIVED) {
            return $this->invalidStatusTransition('Este item já está arquivado.');
        }

        $event->forceFill([
            'status' => EventAnnouncementStatus::ARCHIVED,
            'archived_at' => now(),
            'updated_by' => $user->id,
        ])->save();

        return response()->json([
            'event' => EventAnnouncementResource::make($event)->toArray($request),
        ]);
    }

    public function destroy(Request $request, EventAnnouncement $event): JsonResponse|Response
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('delete', $event);

        if ($event->status !== EventAnnouncementStatus::DRAFT) {
            return $this->invalidStatusTransition('Apenas rascunhos podem ser excluídos. Arquive itens já publicados.');
        }

        $event->delete();

        return response()->noContent();
    }

    private function invalidStatusTransition(string $message): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'code' => 'invalid_status_transition',
        ], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
