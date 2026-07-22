<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManagedDomainDocument extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'store_id',
        'managed_domain_id',
        'managed_domain_contact_id',
        'document_type',
        'storage_path',
        'review_status',
        'review_notes',
        'uploaded_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'storage_path' => 'encrypted',
            'review_notes' => 'encrypted',
            'uploaded_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $document): void {
            if ($document->managed_domain_id === null) {
                return;
            }

            $managedDomain = ManagedDomain::query()->findOrFail($document->managed_domain_id);

            $document->forceFill([
                'store_id' => $managedDomain->store_id,
            ]);
        });
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * @return BelongsTo<ManagedDomain, $this>
     */
    public function managedDomain(): BelongsTo
    {
        return $this->belongsTo(ManagedDomain::class);
    }

    /**
     * @return BelongsTo<ManagedDomainContact, $this>
     */
    public function managedDomainContact(): BelongsTo
    {
        return $this->belongsTo(ManagedDomainContact::class);
    }
}
