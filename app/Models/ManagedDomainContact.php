<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManagedDomainContact extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'store_id',
        'managed_domain_id',
        'contact_type',
        'registrar_contact_id',
        'full_name',
        'email',
        'phone',
        'company_name',
        'country_code',
        'address_line_1',
        'address_line_2',
        'city',
        'province',
        'postal_code',
        'identity_document_type',
        'identity_document_number',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'full_name' => 'encrypted',
            'email' => 'encrypted',
            'phone' => 'encrypted',
            'company_name' => 'encrypted',
            'country_code' => 'encrypted',
            'address_line_1' => 'encrypted',
            'address_line_2' => 'encrypted',
            'city' => 'encrypted',
            'province' => 'encrypted',
            'postal_code' => 'encrypted',
            'identity_document_type' => 'encrypted',
            'identity_document_number' => 'encrypted',
            'metadata' => 'encrypted:array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $contact): void {
            if ($contact->managed_domain_id === null) {
                return;
            }

            $managedDomain = ManagedDomain::query()->findOrFail($contact->managed_domain_id);

            $contact->forceFill([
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
}
