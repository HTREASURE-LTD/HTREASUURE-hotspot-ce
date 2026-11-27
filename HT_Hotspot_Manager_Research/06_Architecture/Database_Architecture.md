# HT Hotspot Manager — Database Architecture

**Status:** Proposed (Phase 0). **Date:** 2026-11-26. **Engine:** PostgreSQL (current major, 16+), on both cloud and edge.

## 1. Principles

1. **Two ownership domains, one database cluster.**
   - **Business data** (organisations, sites, products, vouchers, payments, resellers, audit) is owned by the HT application. Only the application writes it.
   - **RADIUS policy and accounting data** (`rad*` tables, `nas`) are in the standard FreeRADIUS schema. They live in a separate PostgreSQL schema (`radius`). The HT *policy compiler* writes to them, FreeRADIUS reads them, and FreeRADIUS writes `radacct`/`radpostauth`.
2. **Standard FreeRADIUS SQL tables are kept unmodified** (columns may be added, never removed). This preserves compatibility with FreeRADIUS docs, tooling and GRASE migration.
3. **Tenant isolation** through `tenant_id` on every business row, enforced by PostgreSQL Row-Level Security (RLS) using a `SET app.tenant_id` session variable. RADIUS tables are scoped by `nas` → `site` → `tenant`.
4. **Least privilege DB roles:** `ht_app` (business read/write), `ht_policy` (write `radius.radcheck/radreply/radgroup*/radusergroup`), `ht_radius` (FreeRADIUS: read policy, insert/update `radacct`, insert `radpostauth`), `ht_report` (read-only replica).
5. **Same schema at the edge and in the cloud**, so the edge can operate offline. Rows carry `origin_node_id` and a ULID primary key for conflict-free sync.

## 2. Schemas

```
ht        — business domain (application-owned)
radius    — FreeRADIUS standard tables (policy + accounting)
sync      — edge↔cloud replication journal
audit     — append-only audit log (partitioned by month)
```

## 3. Business data model (`ht` schema)

| Table | Key columns | Notes |
|---|---|---|
| `organisation` | id, name, type (operator/MSP/reseller/enterprise), country, currency, billing_plan_id, status | The top-level tenant (= HT "customer") |
| `tenant_membership` | org_id, parent_org_id | MSP → client organisations hierarchy |
| `app_user` | id, org_id, email, phone, password_hash (Argon2id), mfa_secret_enc, status | Admin/staff/reseller/cashier logins |
| `role_assignment` | user_id, org_id, site_id NULL, role | RBAC: platform_admin, org_admin, site_manager, wisp_operator, reseller, cashier, support |
| `site` | id, org_id, name, timezone, country, address, offline_policy_id | Physical location |
| `gateway` (NAS device) | id, site_id, vendor (mikrotik/openwrt/omada/unifi/linux), model, firmware_version, adapter_version, nas_identifier, radius_secret_enc, wg_pubkey, mgmt_endpoint, capabilities JSONB, last_seen_at | Maps 1:1 to `radius.nas` |
| `product` (plan) | id, org_id, name, price_minor, currency, validity_type (fixed/first_use), validity_seconds, time_quota_s, data_quota_bytes, rate_up_kbps, rate_down_kbps, max_devices, idle_timeout_s, site_scope | A sellable access plan |
| `policy` | id, org_id, product_id, vendor_overrides JSONB | A vendor-neutral policy, compiled to VSAs per gateway vendor |
| `end_customer` | id, org_id, phone, email, name, consent_flags, created_via | Hotspot subscriber (optional for vouchers) |
| `subscription` | id, end_customer_id, product_id, status, starts_at, ends_at, auto_renew | Recurring access |
| `voucher_batch` | id, org_id, product_id, reseller_id NULL, qty, serial_prefix, created_by, printed_at, expires_at | |
| `voucher` | id, batch_id, serial_no, code_hash, code_last4, status (new/sold/active/exhausted/expired/cancelled), sold_at, first_used_at, expires_at, site_scope, sig | `code_hash` = HMAC-SHA256(code, org key). The plaintext code is shown once and printed. `sig` = Ed25519 signature for offline validation. |
| `access_account` | id, org_id, username, secret_hash, source (voucher/subscription/staff/guest), source_id, device_limit, status | The authenticating identity. It is compiled into `radius.radcheck`. |
| `payment` | id, org_id, end_customer_id, amount_minor, currency, provider (paystack/flutterwave/mpesa/stripe/cash/bank), provider_ref UNIQUE, status, raw_event_id, settled_to (operator_merchant) | HT never stores card data. Idempotency comes from `provider_ref`. |
| `payment_event` | id, provider, event_id UNIQUE, signature_valid, payload JSONB (redacted), received_at | Webhook journal |
| `reseller` | id, org_id, user_id, commission_pct, credit_balance_minor, status | Agents/shops |
| `reseller_ledger` | id, reseller_id, type (topup/sale/commission/adjustment), amount_minor, voucher_id NULL, balance_after | Double-entry style, append-only |
| `usage_policy` | id, org_id, fair_use_rules JSONB | Speed after quota, night bundles, and so on |
| `hotspot_session` | id, org_id, site_id, gateway_id, access_account_id, acct_unique_id, mac_hash, ip, started_at, stopped_at, octets_in, octets_out, terminate_cause | Business view, derived from `radacct` by the reconciler |
| `usage_counter` | access_account_id, period, seconds_used, bytes_used, updated_at | Fast quota checks, updated by the reconciler |
| `notification` | id, org_id, channel (sms/email/whatsapp/push), template, to_hash, status, provider_ref | |
| `billing_account` / `invoice` | HT's own SaaS billing for organisations | Separate from end-user payments |
| `offline_policy` | id, max_offline_hours, max_offline_redemptions, allow_new_sales_offline, allowed_products | Limits for edge autonomy |

## 4. RADIUS data (`radius` schema — standard FreeRADIUS 3.2 PostgreSQL schema)

| Table | Writer | Reader | HT usage |
|---|---|---|---|
| `radcheck` | policy compiler | FreeRADIUS | `Cleartext-Password` or `Password-With-Header` / `Crypt-Password` per access account; `Simultaneous-Use`; `Expiration` |
| `radreply` | policy compiler | FreeRADIUS | Per-user overrides (rare) |
| `radgroupcheck` / `radgroupreply` | policy compiler | FreeRADIUS | One group per (product × vendor). Holds vendor VSAs, for example `Mikrotik-Rate-Limit`, `Session-Timeout`, `Acct-Interim-Interval` |
| `radusergroup` | policy compiler | FreeRADIUS | access_account → product group |
| `radacct` | FreeRADIUS | reconciler, reports | Accounting. Partitioned monthly. Unique `acctuniqueid`. |
| `radpostauth` | FreeRADIUS | security analytics | Auth results. Retained 90 days. |
| `nas` | gateway service | FreeRADIUS (`read_clients = yes`) | `nasname`, `shortname`, `secret`, `type`, plus added column `ht_gateway_id` |

**Usernames are globally unique** by prefixing `<site_or_org_shortcode>-<code>`, or by realm (`code@orgshort`). This prevents voucher collisions across tenants sharing one RADIUS server.

## 5. Indexing (initial)

- `radius.radacct`: `(acctuniqueid) UNIQUE`, `(username, acctstarttime DESC)`, `(nasipaddress, acctstoptime) WHERE acctstoptime IS NULL` (active sessions), `(acctstarttime)` BRIN on partitions.
- `radius.radcheck/radreply`: `(username, attribute)`. `radusergroup (username, priority)`.
- `ht.voucher`: `(code_hash) UNIQUE`, `(batch_id, serial_no) UNIQUE`, `(org_id, status)`.
- `ht.payment`: `(provider, provider_ref) UNIQUE`.
- `ht.hotspot_session`: `(org_id, started_at DESC)`, `(access_account_id, started_at DESC)`.
- All `ht.*` tables: `(tenant_id/org_id)` leading column on composite indexes to support RLS.

## 6. Retention (defaults; configurable per organisation; aligned with data-minimisation)

| Data | Default retention | Rationale |
|---|---|---|
| `radacct` raw rows | 12 months, then aggregated to daily `usage_daily` | Billing disputes, legal requests. Configurable 3–24 months. |
| `radpostauth` | 90 days | Security forensics |
| Payment records | 7 years (UK) / per local tax law | Statutory accounting. Covered by legal-advice item. |
| End-customer PII | Until account deletion + 30 days, or 24 months of inactivity | NDPA/GDPR storage limitation |
| MAC addresses | Stored only as salted hash, except while a session is active | Minimisation |
| Browsing / URL history | **Never collected** | Privacy by design |
| Audit log | 3 years, append-only | Accountability |

## 7. Edge ↔ cloud synchronisation (`sync` schema)

- Each row change in replicated `ht` tables writes to `sync.outbox (ulid, table, pk, op, payload, origin_node, lamport_ts)` in the same transaction.
- The edge pushes its outbox to the cloud over the WireGuard tunnel (HTTPS + mTLS) when online. The cloud pushes the changes each edge is entitled to (its site's products, vouchers and policies).
- **Conflict rules:**
  - Vouchers use a state machine with monotonic transitions (`new→sold→active→exhausted`). The highest state wins, and the earliest `first_used_at` wins.
  - Counters are merged by summing deltas (CRDT-style G-counter per node).
  - Payments are cloud-authoritative. An edge can record only *cash/agent* sales offline.
  - Configuration (products, policies) is cloud-authoritative, with last-writer-wins per field plus an audit entry.
- **Idempotency:** every message carries a ULID. The receiver keeps `sync.inbox_seen` to drop duplicates.
- Accounting rows (`radacct`) are forwarded from the edge to the cloud as append-only batches, keyed by `acctuniqueid`.

## 8. Backup and recovery

- Edge: nightly `pg_dump` (encrypted with age/GPG) to local disk and to the cloud when online. WAL archiving is optional.
- Cloud: continuous WAL archiving plus daily base backups to object storage in a second region. Point-in-time recovery for 14 days. Quarterly restore drills.
- Recovery after a power loss at the edge: PostgreSQL crash recovery plus a reconciler job that closes stale sessions (`acctstoptime IS NULL` with no interim update for 3 × the interim interval).

## 9. GRASE migration mapping (summary)

| GRASE | HT |
|---|---|
| `radcheck` Cleartext-Password, `radusergroup` | `access_account` + `voucher` (source = imported) |
| GRASE groups and `groupattribute` (time/data/expiry) | `product` + `policy` |
| `radusercomment` | `access_account.notes` |
| `radacct` / `mtotacct` | `usage_daily` (optional import) |
| Admin users (SHA-1 salted) | `app_user` with a forced password reset |
| Settings | `site`/`organisation` settings |
