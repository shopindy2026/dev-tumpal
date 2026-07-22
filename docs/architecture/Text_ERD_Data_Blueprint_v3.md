# Text ERD Data Blueprint v3

## Purpose
This document is the current logical ERD/data blueprint for the Shopindy MVP and near-term architecture.

It includes:
- multi-tenant/store domain
- admin-side identity domain
- storefront customer domain
- catalog and content domain
- storefront theme domain
- order domain
- payment core domain

This version supersedes earlier simplified payment assumptions.

---

# Identity and Tenancy Domain

## stores
Represents one merchant storefront/tenant.

Important fields:
- `id`
- `name`
- `handle`
- `status` (`coming_soon`, `published`, `suspended`)
- `storefront_mode`
- `hero_product_id` nullable
- timestamps

Relationships:
- has many `store_domains`
- has many `store_users`
- has many `customers`
- has many `products`
- has many `collections`
- has many `menus`
- has many `store_pages`
- has one `store_theme`
- has many `orders`
- has one `merchant_wallet`
- has many `payment_provider_accounts`
- has many `transactions`
- has many `payout_requests`
- has many `wallet_ledger_entries`
- has one `store_payment_fee_profile`
- has one `store_wallet_policy`

---

## store_domains
Maps domains/hostnames to stores.

Important fields:
- `id`
- `store_id`
- `hostname`
- `type` (`identity`, `custom`)
- `status`
- `is_primary`
- timestamps

---

## users
Auth identities for all admin-side actors only.

This includes:
- platform owner
- platform staff
- merchant owner
- merchant staff

Important fields:
- `id`
- `name`
- `email`
- `password`
- `remember_token`
- timestamps
- platform role/flag fields if used

Important rule:
- storefront customer auth must not use `users`

---

## store_users
Links admin-side users to stores.

Important fields:
- `id`
- `store_id`
- `user_id`
- `role`
- permissions payload or related permissions later
- timestamps

---

## customers
Storefront shopper identities.

Important fields:
- `id`
- `store_id`
- `user_id` nullable transitional compatibility only if still present
- `name`
- `email`
- `email_verified_at` nullable
- `phone`
- `phone_normalized`
- `password`
- `remember_token`
- timestamps

Important rules:
- storefront customer auth uses `customers`
- email uniqueness per store where present
- normalized phone uniqueness per store where present
- `customers.user_id` is transitional compatibility only, not auth dependency

---

# Catalog Domain

## products
Important fields:
- `id`
- `store_id`
- `title`
- `handle`
- `description`
- `status`
- `product_type`
- `has_variants`
- `price`
- `compare_at_price`
- `track_inventory`
- `weight`
- timestamps

---

## product_variants
Important fields:
- `id`
- `product_id`
- `sku`
- option columns/value columns
- `price_override`
- `stock_on_hand`
- timestamps

Important rule:
- max 2 variant dimensions in MVP

---

## product_images
Important fields:
- `id`
- `product_id`
- `image_url` or media pointer
- `position`
- `is_primary`
- timestamps

---

## variant_images
Important fields:
- `id`
- `variant_id`
- `image_url` or media pointer
- `position`
- `is_primary`
- timestamps

---

## product_attributes
Important fields:
- `id`
- `product_id`
- `key`
- `value`
- grouping/category fields if needed
- timestamps

---

## collections
Important fields:
- `id`
- `store_id`
- `name`
- `handle`
- `description`
- `status`
- `image_url`
- `rules_json` nullable
- timestamps

Rule:
- manual collections only in current MVP UI

---

## collection_products
Important fields:
- `id`
- `collection_id`
- `product_id`
- `position`

---

# Storefront Content / Theme Domain

## menus
Important fields:
- `id`
- `store_id`
- `key` (`main`, `footer`)
- timestamps

---

## menu_items
Important fields:
- `id`
- `menu_id`
- `parent_id` nullable
- `position`
- `label`
- `link_type` (`home`, `collection`, `product`, `page`, `custom_url`)
- `link_ref_id` nullable
- `url` nullable
- `open_new_tab`
- timestamps optional per implementation

Rule:
- single-level UI in MVP even though `parent_id` exists

---

## store_pages
Important fields:
- `id`
- `store_id`
- `type`
- `title`
- `content_html`
- `is_enabled`
- `updated_at`

Used for:
- policy pages
- menu Page targets
- storefront `/pages/{slug}` rendering

---

## store_themes
Important fields:
- `id`
- `store_id`
- `preset_key`
- `draft_settings_json`
- `published_settings_json`
- `global_settings_json`
- timestamps

Rules:
- draft vs published homepage settings are separate
- global settings remain one shared JSON blob for now

---

# Order Domain

## orders
Important fields:
- `id`
- `store_id`
- `customer_id` nullable or present depending on flow
- `order_number`
- `status`
- `payment_status` projection only
- currency/totals/discount snapshot fields
- order email snapshot
- order phone snapshot
- timestamps

Important rule:
- `orders.payment_status` is projection only; payment source of truth lives in payment tables

Relationships:
- belongs to `store`
- belongs to `customer`
- has many `order_items`
- has many `transactions`
- has one `payment_intent`
- has shipping/address snapshots

---

## order_items
Important fields:
- `id`
- `order_id`
- `product_id` nullable snapshot link
- `variant_id` nullable snapshot link
- `title_snapshot`
- `variant_snapshot`
- `sku_snapshot`
- `quantity`
- `unit_price_snapshot`
- `line_total_snapshot`
- timestamps

---

## order_addresses
Important fields:
- `id`
- `order_id`
- `type`
- name/contact/address snapshot columns
- timestamps

---

## order_shipping_lines
Important fields:
- `id`
- `order_id`
- method/service/cost snapshot fields
- timestamps

---

## order_shipments
Important fields:
- `id`
- `order_id`
- `status`
- `courier_name`
- `tracking_number`
- `shipped_at`
- timestamps

---

# Payment Core Domain

## payment_provider_accounts
Important fields:
- `id`
- `store_id`
- `provider_code`
- `provider_account_id`
- `status`
- metadata JSON
- timestamps

Relationships:
- belongs to store
- has many payment attempts

---

## store_payment_fee_profiles
Important fields:
- `id`
- `store_id`
- `provider_code`
- `platform_fee_mode`
- `percentage_fee_bps`
- `fixed_fee`
- `minimum_fee`
- `maximum_fee`
- `absorbs_provider_fee`
- `currency`
- `version`
- `effective_from`
- timestamps

Relationships:
- belongs to store

Rule:
- configuration only; transactions keep snapped fee values

---

## store_wallet_policies
Important fields:
- `id`
- `store_id`
- `release_mode` (`delay_days`, `manual_review`)
- `release_delay_days` nullable integer
- `payout_mode` (`manual` in MVP, later `auto`)
- `risk_level` (`low`, `medium`, `high`)
- `requires_manual_review_on_stale_paid_attempt` boolean
- `is_active` boolean
- `notes` nullable text
- timestamps

Relationships:
- belongs to store

Rules:
- stores current active wallet/release policy
- must not be sole historical source for already-posted transactions
- historical release behavior is preserved by transaction snapshot fields

---

## payment_intents
Important fields:
- `id`
- `store_id`
- `order_id`
- `customer_id` nullable
- `intent_number`
- `amount`
- `currency`
- `status`
- `expires_at`
- `paid_at`
- `canceled_at`
- `metadata_json`
- timestamps

Relationships:
- belongs to store
- belongs to order
- belongs to customer nullable
- has many payment attempts
- has many transactions logically through successful attempt/finalization

Rule:
- one order usually has one payment intent in standard checkout flow

---

## payment_attempts
Important fields:
- `id`
- `payment_intent_id`
- `payment_provider_account_id`
- `attempt_number`
- `provider_code`
- `payment_method_code`
- `provider_reference_id`
- `provider_payment_request_id`
- `provider_checkout_url`
- `status`
- `requested_amount`
- `currency`
- `expires_at`
- `paid_at`
- `expired_at`
- `failed_at`
- `request_payload_json`
- `raw_response_json`
- timestamps

Relationships:
- belongs to payment intent
- belongs to payment provider account
- has one transaction on successful finalization
- has many logical webhook event links via provider references
- has many refunds

Locked rules:
- one active payable attempt at a time per intent
- new payment link supersedes previous active payable attempt
- stale success on superseded attempt goes to manual review
- storefront shows latest customer-visible active attempt only

---

## transactions
Important fields:
- `id`
- `store_id`
- `order_id`
- `payment_intent_id`
- `payment_attempt_id`
- `transaction_number`
- `provider_code`
- `provider_reference_id`
- `provider_payment_request_id`
- `payment_method_code`
- `gross_amount`
- `provider_fee_amount`
- `platform_fee_amount`
- `net_amount`
- `currency`
- `fee_rule_version`
- `status`
- `release_mode_snapshot`
- `release_delay_days_snapshot`
- `requires_manual_review_snapshot`
- `release_status` (`pending_release`, `available`, `on_hold`, `manual_review`)
- `expected_release_at`
- `released_to_available_at`
- `paid_at`
- `settled_at`
- `metadata_json`
- timestamps

Relationships:
- belongs to store
- belongs to order
- belongs to payment_intent
- belongs to payment_attempt
- has many refunds
- has many wallet ledger entries

Rules:
- finalized accounting object
- paid confirmation posts merchant net amount to pending balance
- settlement is reconciliation metadata
- old transactions keep snapped fee values
- release behavior is determined from snapshot fields, not current live policy

---

## refunds
Important fields:
- `id`
- `store_id`
- `transaction_id`
- `payment_attempt_id`
- `refund_number`
- `provider_code`
- `provider_refund_id`
- `requested_amount`
- `approved_amount`
- `succeeded_amount`
- `currency`
- `status`
- `reason`
- `notes`
- `requested_at`
- `processed_at`
- `failed_at`
- `request_payload_json`
- `raw_response_json`
- timestamps

Relationships:
- belongs to store
- belongs to transaction
- belongs to payment_attempt

Rules:
- merchant/store admin can request
- platform admin final approver/executor in MVP

---

## merchant_wallets
Important fields:
- `id`
- `store_id`
- `pending_balance`
- `available_balance`
- `on_hold_balance`
- `withdrawn_balance`
- `net_balance`
- timestamps

Relationships:
- belongs to store
- has many wallet ledger entries
- has many payout requests

Rules:
- snapshot/cache only
- `net_balance` can go negative after refund/adjustment
- not authoritative over ledger

---

## wallet_ledger_entries
Important fields:
- `id`
- `store_id`
- `merchant_wallet_id`
- `entry_number`
- `type`
- `direction`
- `from_bucket`
- `to_bucket`
- `amount`
- polymorphic `reference`
- `provider_reference_id`
- `notes`
- `metadata_json`
- timestamps

Relationships:
- belongs to store
- belongs to merchant wallet
- polymorphic reference to transaction / refund / payout_request / adjustment

Rules:
- immutable source of truth
- wallet snapshot must be rebuildable from ledger

---

## payout_requests
Important fields:
- `id`
- `store_id`
- `merchant_wallet_id`
- `payout_number`
- `provider_code`
- `provider_payout_id`
- `amount`
- `currency`
- `reserved_amount`
- `status`
- `bank_code`
- `bank_account_name`
- `bank_account_number`
- `requested_at`
- `approved_at`
- `processing_at`
- `completed_at`
- `failed_at`
- `failure_reason`
- `request_payload_json`
- `raw_response_json`
- timestamps

Relationships:
- belongs to store
- belongs to merchant wallet

Rules:
- merchant/store admin can request
- platform admin final approver/executor in MVP

---

## webhook_events
Important fields:
- `id`
- `provider_code`
- `event_type`
- `event_key`
- `status`
- `headers_json`
- `payload_json`
- `failure_reason`
- `received_at`
- `processed_at`
- timestamps

Rule:
- provider-level inbox table
- later mapped to payment attempt / refund / payout request by provider references

---

# Logical Relationship Summary

## stores
- has one `merchant_wallet`
- has many `payment_provider_accounts`
- has many `orders`
- has many `transactions`
- has many `payout_requests`
- has many `wallet_ledger_entries`
- has one `store_payment_fee_profile`
- has one `store_wallet_policy`

## payment_provider_accounts
- belongs to store
- has many payment attempts

## orders
- belongs to store
- has one payment intent
- has many transactions

## payment_intents
- belongs to store
- belongs to order
- belongs to customer nullable
- has many payment attempts
- has many refunds logically through transaction/payment attempt reference

## payment_attempts
- belongs to payment_intent
- belongs to payment_provider_account
- has one transaction on successful finalization
- has many refunds

## transactions
- belongs to store
- belongs to order
- belongs to payment_intent
- belongs to payment_attempt
- has many refunds
- has many wallet_ledger_entries

## refunds
- belongs to store
- belongs to transaction
- belongs to payment_attempt

## merchant_wallets
- belongs to store
- has many wallet_ledger_entries
- has many payout_requests

## wallet_ledger_entries
- belongs to store
- belongs to merchant_wallet
- polymorphic reference to transaction / refund / payout_request / adjustment

## payout_requests
- belongs to store
- belongs to merchant_wallet

## webhook_events
- provider-level inbox table
- later mapped to payment_attempt / refund / payout_request by provider references

---

# Projection / Snapshot Rules

## orders.payment_status
Projection only.
Do not use as deep payment source of truth.

## Historical order snapshots
Remain authoritative for historical order display and guest tracking.

## Transaction fee snapshots
Transactions preserve historical fee values.

## Transaction release snapshots
Transactions preserve historical wallet release behavior through:
- `release_mode_snapshot`
- `release_delay_days_snapshot`
- `requires_manual_review_snapshot`
- `expected_release_at`
- `released_to_available_at`
- `release_status`

---

# Final Modeling Rule
Do not implement payment as a thin direct order-to-provider shortcut.

Implement:
- payment core first
- provider adapter second
- wallet / payout / finance layer on top
