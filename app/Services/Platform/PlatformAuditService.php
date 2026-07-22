<?php

namespace App\Services\Platform;

use App\Models\MerchantAuditLog;
use App\Models\PayoutRequest;
use App\Models\PlatformAuditLog;
use App\Models\Store;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Collection;

class PlatformAuditService
{
    public function logMerchantRequest(Request $request, ?Store $store, ?Authenticatable $actor): void
    {
        if (! $store instanceof Store) {
            return;
        }

        MerchantAuditLog::query()->create([
            'store_id' => $store->id,
            'actor_user_id' => $actor?->getAuthIdentifier(),
            'action' => $request->route()?->getName() ?? $request->method().' '.$request->path(),
            'entity_type' => $this->resolvedEntityType($request),
            'entity_id' => $this->resolvedEntityId($request),
            'route_name' => $request->route()?->getName(),
            'method' => $request->method(),
            'details_json' => $this->details($request),
        ]);
    }

    public function logPlatformRequest(Request $request, ?Authenticatable $actor): void
    {
        PlatformAuditLog::query()->create([
            'store_id' => $this->resolvedStoreId($request),
            'actor_user_id' => $actor?->getAuthIdentifier(),
            'action' => $request->route()?->getName() ?? $request->method().' '.$request->path(),
            'entity_type' => $this->resolvedEntityType($request),
            'entity_id' => $this->resolvedEntityId($request),
            'route_name' => $request->route()?->getName(),
            'method' => $request->method(),
            'details_json' => $this->details($request),
        ]);
    }

    /**
     * @param  array<string, mixed>  $details
     */
    public function logSystemSettingsUpdated(User $actor, array $details): void
    {
        $this->markExplicitAuditHandled();

        PlatformAuditLog::query()->create([
            'store_id' => null,
            'actor_user_id' => $actor->id,
            'action' => 'platform.system_settings.updated',
            'entity_type' => 'SystemSetting',
            'entity_id' => 'system_settings',
            'route_name' => request()->route()?->getName(),
            'method' => request()->method(),
            'details_json' => [
                'path' => request()->path(),
                'method' => request()->method(),
                'route_name' => request()->route()?->getName(),
                ...$details,
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $details
     */
    public function logRiskStateRecalculated(Store $store, array $details): void
    {
        $this->markExplicitAuditHandled();

        PlatformAuditLog::query()->create([
            'store_id' => $store->id,
            'actor_user_id' => $details['actor_user_id'] ?? auth()->id(),
            'action' => 'risk.state.recalculated',
            'entity_type' => 'StoreRiskState',
            'entity_id' => (string) $store->id,
            'route_name' => request()->route()?->getName(),
            'method' => request()->method(),
            'details_json' => [
                'path' => request()->path(),
                'method' => request()->method(),
                'route_name' => request()->route()?->getName(),
                ...$details,
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $details
     */
    public function logRiskOperatorStateUpdated(Store $store, User $actor, array $details): void
    {
        $this->markExplicitAuditHandled();

        PlatformAuditLog::query()->create([
            'store_id' => $store->id,
            'actor_user_id' => $actor->id,
            'action' => 'risk.operator_state.updated',
            'entity_type' => 'StoreRiskState',
            'entity_id' => (string) $store->id,
            'route_name' => request()->route()?->getName(),
            'method' => request()->method(),
            'details_json' => [
                'path' => request()->path(),
                'method' => request()->method(),
                'route_name' => request()->route()?->getName(),
                ...$details,
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $details
     */
    public function logRiskNoteAdded(Store $store, User $actor, array $details): void
    {
        $this->markExplicitAuditHandled();

        PlatformAuditLog::query()->create([
            'store_id' => $store->id,
            'actor_user_id' => $actor->id,
            'action' => 'risk.note.added',
            'entity_type' => 'StoreRiskNote',
            'entity_id' => isset($details['note_id']) ? (string) $details['note_id'] : (string) $store->id,
            'route_name' => request()->route()?->getName(),
            'method' => request()->method(),
            'details_json' => [
                'path' => request()->path(),
                'method' => request()->method(),
                'route_name' => request()->route()?->getName(),
                ...$details,
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $details
     */
    public function logCmsMutation(User $actor, string $action, string $entityType, string $entityId, array $details = []): void
    {
        $this->markExplicitAuditHandled();

        PlatformAuditLog::query()->create([
            'store_id' => null,
            'actor_user_id' => $actor->id,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'route_name' => request()->route()?->getName(),
            'method' => request()->method(),
            'details_json' => [
                'path' => request()->path(),
                'method' => request()->method(),
                'route_name' => request()->route()?->getName(),
                ...$details,
            ],
        ]);
    }

    public function recentMerchant(Store $store, int $limit = 5): Collection
    {
        return MerchantAuditLog::query()
            ->with('actor')
            ->where('store_id', $store->id)
            ->latest('created_at')
            ->limit($limit)
            ->get();
    }

    public function recentPlatform(Store $store, int $limit = 5): Collection
    {
        return PlatformAuditLog::query()
            ->with('actor')
            ->where('store_id', $store->id)
            ->latest('created_at')
            ->limit($limit)
            ->get();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters = []): LengthAwarePaginator
    {
        $merchant = MerchantAuditLog::query()->with(['store', 'actor'])
            ->when(filled($filters['store'] ?? null), fn ($query) => $query->where('store_id', (int) $filters['store']))
            ->when(filled($filters['actor'] ?? null), fn ($query) => $query->where('actor_user_id', (int) $filters['actor']))
            ->when(filled($filters['action'] ?? null), fn ($query) => $query->where('action', 'like', '%'.trim((string) $filters['action']).'%'))
            ->when(filled($filters['search'] ?? null), function ($query) use ($filters) {
                $search = trim((string) $filters['search']);
                $query->where(function ($nested) use ($search): void {
                    $nested->where('action', 'like', '%'.$search.'%')
                        ->orWhere('entity_type', 'like', '%'.$search.'%')
                        ->orWhere('entity_id', 'like', '%'.$search.'%');
                });
            })
            ->when(filled($filters['timeframe'] ?? null), fn ($query) => $query->where('created_at', '>=', now()->subDays((int) $filters['timeframe'])))
            ->get()
            ->map(fn (MerchantAuditLog $log): array => $this->normalizeRow('merchant', $log));

        $platform = PlatformAuditLog::query()->with(['store', 'actor'])
            ->when(filled($filters['store'] ?? null), fn ($query) => $query->where('store_id', (int) $filters['store']))
            ->when(filled($filters['actor'] ?? null), fn ($query) => $query->where('actor_user_id', (int) $filters['actor']))
            ->when(filled($filters['action'] ?? null), fn ($query) => $query->where('action', 'like', '%'.trim((string) $filters['action']).'%'))
            ->when(filled($filters['search'] ?? null), function ($query) use ($filters) {
                $search = trim((string) $filters['search']);
                $query->where(function ($nested) use ($search): void {
                    $nested->where('action', 'like', '%'.$search.'%')
                        ->orWhere('entity_type', 'like', '%'.$search.'%')
                        ->orWhere('entity_id', 'like', '%'.$search.'%');
                });
            })
            ->when(filled($filters['timeframe'] ?? null), fn ($query) => $query->where('created_at', '>=', now()->subDays((int) $filters['timeframe'])))
            ->get()
            ->map(fn (PlatformAuditLog $log): array => $this->normalizeRow('platform', $log));

        $rows = $merchant->concat($platform)
            ->when(($filters['log_type'] ?? 'all') !== 'all', fn (Collection $rows) => $rows->where('log_type', $filters['log_type'])->values())
            ->sortByDesc('created_at')
            ->values();

        return $this->paginateCollection($rows, 20);
    }

    private function normalizeRow(string $type, MerchantAuditLog|PlatformAuditLog $log): array
    {
        return [
            'log_type' => $type,
            'store' => $log->store,
            'actor' => $log->actor,
            'action' => $log->action,
            'entity' => trim(collect([$log->entity_type, $log->entity_id])->filter()->implode(' #')),
            'details' => collect($log->details_json ?? [])->map(fn ($value, $key) => $key.': '.(is_scalar($value) ? $value : json_encode($value)))->implode(' | '),
            'created_at' => $log->created_at,
        ];
    }

    private function resolvedStoreId(Request $request): ?int
    {
        foreach ($request->route()?->parameters() ?? [] as $parameter) {
            if ($parameter instanceof Store) {
                return $parameter->id;
            }

            if ($parameter instanceof PayoutRequest) {
                return $parameter->store_id;
            }

            if ($parameter instanceof Model && isset($parameter->store_id)) {
                return (int) $parameter->store_id;
            }
        }

        return null;
    }

    private function resolvedEntityType(Request $request): ?string
    {
        foreach ($request->route()?->parameters() ?? [] as $parameter) {
            if ($parameter instanceof Model) {
                return class_basename($parameter);
            }
        }

        foreach (array_keys($request->route()?->parameters() ?? []) as $key) {
            return ucfirst((string) $key);
        }

        return null;
    }

    private function resolvedEntityId(Request $request): ?string
    {
        foreach ($request->route()?->parameters() ?? [] as $parameter) {
            if ($parameter instanceof Model) {
                return (string) $parameter->getKey();
            }

            if (is_scalar($parameter)) {
                return (string) $parameter;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function details(Request $request): array
    {
        return [
            'path' => $request->path(),
            'method' => $request->method(),
            'route_name' => $request->route()?->getName(),
        ];
    }

    private function paginateCollection(Collection $rows, int $perPage): LengthAwarePaginator
    {
        $page = max(1, (int) request()->integer('page', 1));
        $slice = $rows->forPage($page, $perPage)->values();

        return new Paginator(
            $slice,
            $rows->count(),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );
    }

    private function markExplicitAuditHandled(): void
    {
        request()->attributes->set('platform_audit_logged', true);
    }
}
