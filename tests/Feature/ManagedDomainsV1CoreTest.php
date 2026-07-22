<?php

namespace Tests\Feature;

use App\Models\ManagedDomain;
use App\Models\ManagedDomainContact;
use App\Models\ManagedDomainOrder;
use App\Models\Store;
use App\Models\StoreDomain;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class ManagedDomainsV1CoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_managed_domain_purchase_stays_out_of_store_domains_until_activation(): void
    {
        $store = Store::factory()->create([
            'name' => 'Tokoku',
            'handle' => 'tokoku',
        ]);

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => null,
            'lifecycle_status' => 'pending_payment',
            'is_storefront_ready' => false,
        ]);

        $this->assertDatabaseHas('managed_domains', [
            'id' => $managedDomain->id,
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'pending_payment',
        ]);

        $this->assertDatabaseMissing('store_domains', [
            'hostname' => 'brand.com',
        ]);
    }

    public function test_managed_domain_order_syncs_store_and_domain_name_from_linked_managed_domain(): void
    {
        $store = Store::factory()->create([
            'name' => 'Tokoku',
            'handle' => 'tokoku',
        ]);

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => null,
            'lifecycle_status' => 'draft',
            'is_storefront_ready' => false,
        ]);

        $storeCount = Store::query()->count();

        $order = ManagedDomainOrder::factory()->create([
            'store_id' => null,
            'managed_domain_id' => $managedDomain->id,
            'domain_name' => 'wrong-name.test',
        ]);

        $this->assertSame($managedDomain->store_id, $order->store_id);
        $this->assertSame($managedDomain->domain_name, $order->domain_name);
        $this->assertSame($storeCount, Store::query()->count());
        $this->assertDatabaseHas('managed_domain_orders', [
            'id' => $order->id,
            'store_id' => $managedDomain->store_id,
            'managed_domain_id' => $managedDomain->id,
            'domain_name' => $managedDomain->domain_name,
        ]);
    }

    public function test_managed_domain_document_cannot_reference_a_contact_from_another_managed_domain(): void
    {
        $store = Store::factory()->create([
            'name' => 'Tokoku',
            'handle' => 'tokoku',
        ]);

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => null,
            'lifecycle_status' => 'draft',
            'is_storefront_ready' => false,
        ]);

        $otherManagedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'other-brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => null,
            'lifecycle_status' => 'draft',
            'is_storefront_ready' => false,
        ]);

        $contact = ManagedDomainContact::query()->create([
            'store_id' => $store->id,
            'managed_domain_id' => $otherManagedDomain->id,
            'contact_type' => 'registrant',
            'full_name' => 'Other Contact',
            'email' => 'other@example.test',
            'phone' => null,
            'company_name' => null,
            'country_code' => 'ID',
            'address_line_1' => null,
            'address_line_2' => null,
            'city' => null,
            'province' => null,
            'postal_code' => null,
            'identity_document_type' => null,
            'identity_document_number' => null,
            'metadata' => null,
        ]);

        $this->expectException(QueryException::class);

        $managedDomain->documents()->create([
            'store_id' => $store->id,
            'managed_domain_contact_id' => $contact->id,
            'document_type' => 'ktp',
            'storage_path' => 'documents/ktp.jpg',
            'review_status' => 'pending',
            'review_notes' => null,
            'uploaded_at' => now(),
        ]);
    }

    public function test_child_managed_domain_records_inherit_store_id_from_relation_path(): void
    {
        $store = Store::factory()->create([
            'name' => 'Tokoku',
            'handle' => 'tokoku',
        ]);

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => null,
            'lifecycle_status' => 'draft',
            'is_storefront_ready' => false,
        ]);

        $contact = $managedDomain->contacts()->create([
            'contact_type' => 'registrant',
            'full_name' => 'Tokoku Contact',
            'email' => 'contact@example.test',
            'phone' => null,
            'company_name' => null,
            'country_code' => 'ID',
            'address_line_1' => null,
            'address_line_2' => null,
            'city' => null,
            'province' => null,
            'postal_code' => null,
            'identity_document_type' => null,
            'identity_document_number' => null,
            'metadata' => null,
        ]);

        $document = $managedDomain->documents()->create([
            'managed_domain_contact_id' => $contact->id,
            'document_type' => 'ktp',
            'storage_path' => 'documents/ktp.jpg',
            'review_status' => 'pending',
            'review_notes' => null,
            'uploaded_at' => now(),
        ]);

        $event = $managedDomain->events()->create([
            'event_type' => 'created',
            'event_source' => 'test',
            'status_before' => null,
            'status_after' => 'draft',
            'payload' => null,
            'occurred_at' => now(),
        ]);

        $this->assertSame($managedDomain->store_id, $contact->store_id);
        $this->assertSame($managedDomain->store_id, $document->store_id);
        $this->assertSame($managedDomain->store_id, $event->store_id);
        $this->assertDatabaseHas('managed_domain_contacts', [
            'id' => $contact->id,
            'store_id' => $managedDomain->store_id,
        ]);
        $this->assertDatabaseHas('managed_domain_documents', [
            'id' => $document->id,
            'store_id' => $managedDomain->store_id,
        ]);
        $this->assertDatabaseHas('managed_domain_events', [
            'id' => $event->id,
            'store_id' => $managedDomain->store_id,
        ]);
    }

    public function test_managed_domain_contact_and_document_sensitive_fields_are_encrypted_at_rest(): void
    {
        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'secure-brand.com',
            'lifecycle_status' => 'draft',
        ]);

        $contact = $managedDomain->contacts()->create([
            'contact_type' => 'registrant',
            'full_name' => 'Secure Owner',
            'email' => 'secure-owner@example.test',
            'phone' => '08123456789',
            'company_name' => 'Secure Commerce',
            'country_code' => 'ID',
            'address_line_1' => 'Jl. Rahasia 1',
            'address_line_2' => 'Suite 5',
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'postal_code' => '40111',
            'identity_document_type' => 'ktp',
            'identity_document_number' => '3201010101010001',
            'metadata' => [
                'phone_country_code' => '62',
            ],
        ]);

        $document = $managedDomain->documents()->create([
            'managed_domain_contact_id' => $contact->id,
            'document_type' => 'ktp',
            'storage_path' => 'managed-domains/private/ktp.jpg',
            'review_status' => 'pending',
            'review_notes' => 'Contains identity information',
            'uploaded_at' => now(),
        ]);

        $rawContact = $contact->getConnection()
            ->table('managed_domain_contacts')
            ->where('id', $contact->id)
            ->first();

        $rawDocument = $document->getConnection()
            ->table('managed_domain_documents')
            ->where('id', $document->id)
            ->first();

        $this->assertSame('secure-owner@example.test', $contact->fresh()->email);
        $this->assertSame('managed-domains/private/ktp.jpg', $document->fresh()->storage_path);
        $this->assertNotSame('secure-owner@example.test', $rawContact->email);
        $this->assertNotSame('08123456789', $rawContact->phone);
        $this->assertNotSame('Jl. Rahasia 1', $rawContact->address_line_1);
        $this->assertNotSame('3201010101010001', $rawContact->identity_document_number);
        $this->assertNotSame('managed-domains/private/ktp.jpg', $rawDocument->storage_path);
        $this->assertNotSame('Contains identity information', $rawDocument->review_notes);
    }

    public function test_managed_domain_order_factory_aligns_store_with_managed_domain_override(): void
    {
        $store = Store::factory()->create([
            'name' => 'Tokoku',
            'handle' => 'tokoku',
        ]);

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => null,
            'lifecycle_status' => 'draft',
            'is_storefront_ready' => false,
        ]);

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
        ]);

        $this->assertSame($managedDomain->store_id, $order->store_id);
        $this->assertSame($managedDomain->domain_name, $order->domain_name);
        $this->assertDatabaseHas('managed_domain_orders', [
            'id' => $order->id,
            'store_id' => $managedDomain->store_id,
            'managed_domain_id' => $managedDomain->id,
        ]);
    }

    public function test_store_domain_can_link_back_to_managed_domain_without_changing_identity_or_byo_behavior(): void
    {
        $store = Store::factory()->create([
            'name' => 'Tokoku',
            'handle' => 'tokoku',
        ]);

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-123',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => true,
        ]);

        $storeDomain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'brand.com',
            'type' => StoreDomain::TYPE_CUSTOM,
            'managed_domain_id' => $managedDomain->id,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => true,
        ]);

        $identityDomain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'tokoku.localhost',
            'type' => StoreDomain::TYPE_IDENTITY,
            'managed_domain_id' => null,
            'is_primary' => true,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => false,
        ]);

        $byoDomain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'shop.tokoku.test',
            'type' => StoreDomain::TYPE_CUSTOM,
            'managed_domain_id' => null,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_DNS,
            'is_apex' => false,
        ]);

        $this->assertTrue($storeDomain->managedDomain()->exists());
        $this->assertSame('brand.com', $storeDomain->managedDomain?->domain_name);
        $this->assertSame($store->id, $storeDomain->managedDomain?->store_id);
        $this->assertTrue($identityDomain->isIdentityDomain());
        $this->assertFalse($storeDomain->isIdentityDomain());
        $this->assertFalse($byoDomain->isIdentityDomain());
        $this->assertSame('Identity domain', $identityDomain->sourceLabel());
        $this->assertSame('Purchased through Shopindy', $storeDomain->sourceLabel());
        $this->assertSame('Connected external domain', $byoDomain->sourceLabel());
    }

    public function test_store_domain_requires_apex_or_www_hostname_for_managed_domains_and_rejects_cross_store_mismatch(): void
    {
        $store = Store::factory()->create([
            'name' => 'Tokoku',
            'handle' => 'tokoku',
        ]);

        $otherStore = Store::factory()->create([
            'name' => 'Lain',
            'handle' => 'lain',
        ]);

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-123',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => true,
        ]);

        $linkedDomain = StoreDomain::query()->create([
            'store_id' => null,
            'hostname' => 'brand.com',
            'type' => StoreDomain::TYPE_CUSTOM,
            'managed_domain_id' => $managedDomain->id,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => true,
        ]);

        $this->assertSame($store->id, $linkedDomain->store_id);
        $this->assertSame('brand.com', $linkedDomain->hostname);

        try {
            StoreDomain::query()->create([
                'hostname' => 'wrong-host.test',
                'type' => StoreDomain::TYPE_CUSTOM,
                'managed_domain_id' => $managedDomain->id,
                'is_primary' => false,
                'status' => StoreDomain::STATUS_ACTIVE,
                'is_apex' => true,
            ]);

            $this->fail('Expected invalid managed hostname creation to fail.');
        } catch (LogicException $exception) {
            $this->assertSame(
                'Managed domains must use the apex or www hostname for the owning managed domain.',
                $exception->getMessage(),
            );
        }

        try {
            StoreDomain::query()->create([
                'store_id' => $otherStore->id,
                'hostname' => 'brand.com',
                'type' => StoreDomain::TYPE_CUSTOM,
                'managed_domain_id' => $managedDomain->id,
                'is_primary' => false,
                'status' => StoreDomain::STATUS_ACTIVE,
                'is_apex' => true,
            ]);

            $this->fail('Expected cross-store managed hostname creation to fail.');
        } catch (LogicException $exception) {
            $this->assertSame(
                'Managed domains must stay linked to the owning store.',
                $exception->getMessage(),
            );
        }
    }
}
