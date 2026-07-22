<?php

namespace App\Services\Platform;

use App\Models\Store;
use App\Models\StoreSupportNote;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class PlatformSupportNoteService
{
    public function create(Store $store, User $platformAdmin, array $attributes): StoreSupportNote
    {
        return StoreSupportNote::query()->create([
            'store_id' => $store->id,
            'platform_admin_user_id' => $platformAdmin->id,
            'body' => trim((string) ($attributes['body'] ?? '')),
            'tags_json' => $this->normalizeTags($attributes['tags'] ?? null),
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters = []): LengthAwarePaginator
    {
        $query = StoreSupportNote::query()
            ->with(['store', 'platformAdmin'])
            ->latest('created_at');

        if (filled($filters['store'] ?? null)) {
            $query->where('store_id', (int) $filters['store']);
        }

        if (filled($filters['search'] ?? null)) {
            $search = trim((string) $filters['search']);
            $query->where(function ($nested) use ($search): void {
                $nested->where('body', 'like', '%'.$search.'%')
                    ->orWhereHas('store', fn ($storeQuery) => $storeQuery->where('name', 'like', '%'.$search.'%')->orWhere('handle', 'like', '%'.$search.'%'));
            });
        }

        if (filled($filters['tag'] ?? null)) {
            $query->whereJsonContains('tags_json', trim((string) $filters['tag']));
        }

        if (filled($filters['timeframe'] ?? null)) {
            $query->where('created_at', '>=', now()->subDays((int) $filters['timeframe']));
        }

        return $query->paginate(15)->withQueryString();
    }

    /**
     * @return list<string>
     */
    private function normalizeTags(mixed $tags): array
    {
        if (! is_string($tags) || trim($tags) === '') {
            return [];
        }

        return collect(explode(',', $tags))
            ->map(fn (string $tag): string => trim($tag))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
