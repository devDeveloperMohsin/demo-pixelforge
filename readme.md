# Pixelforge Image Generation Demo

Laravel + Vue (Inertia) app that submits prompts to the [Pixelforge](https://pixelforge.promptedit.dev) API, tracks async generation status, bills users in nanodollars with a configurable markup, and reconciles usage for admins.

## Screens

### Generate

![Generate screen — prompt form and generation history](public/imgs/generate-screen.png)

### Credits

![Credits screen — balance, buy packages, summary, and transaction history](public/imgs/credits-screen.png)

---

## Database structure

Money is stored as integer **nanodollars** (1e-9 USD). Relationships:

```
User 1──* Generation
User 1──* CreditTransaction
Generation 1──* WebhookEvent
Generation 1──1 CreditTransaction (generation_charge, enforced by unique index)
```

| Table / columns | Purpose |
| --- | --- |
| **users** (`is_admin`, `balance_nano`) | Admin flag and wallet balance. Available balance = balance minus reserved `max_charge_nano` on in-flight generations. |
| **generations** | One image job per row: prompt/size/quality, local `uuid` + Pixelforge `provider_id`, status, estimates vs actual costs, token usage, image URL/path, errors, and sync timestamps (`submitted_at`, `last_synced_at`). |
| **webhook_events** | Raw Pixelforge deliveries keyed by unique `event_id` (dedupe). Links to a generation when known; stores processing errors. |
| **credit_transactions** | Append-only ledger (`purchase` / `generation_charge`). Unique `(generation_id, type)` so a generation is charged at most once. |

### Generation statuses

`submitting` → `queued` → `processing` → `succeeded` | `failed`

`submitting` is local only (not yet accepted by Pixelforge). Status only moves forward.

---

## Models & enums

| Class | Purpose |
| --- | --- |
| `User` | Auth user; owns generations and credit transactions; `availableBalanceNano()`. |
| `Generation` | Image job; scopes for active / succeeded / stale; `isFinal()`. |
| `CreditTransaction` | Ledger row (no `updated_at`). |
| `WebhookEvent` | Stored webhook payload and processing state. |
| `GenerationStatus` | Status enum with `rank()`, `isFinal()`, `active()`. |
| `CreditTransactionType` | `purchase` \| `generation_charge`. |

---

## Billing (`app/Billing`)

| Class | Purpose |
| --- | --- |
| `Money` | Nanodollar helpers: token cost, markup (`markup_bps`), dollar ↔ nano conversion. |
| `CostCalculator` | Provider cost from usage + rates; customer charge with markup; pre-submit estimates. |
| `Estimate` | DTO for estimated / max provider cost and charge. |
| `Credits` | Fake package purchases and exactly-once `chargeForGeneration()`. |

Config: `config/pixelforge.php` (`markup_bps` default **2500** = 25%, credit packages, pricing fallback).

---

## Pixelforge services (`app/Services/Pixelforge`)

Single-responsibility layer used by controllers and jobs.

| Service | Purpose |
| --- | --- |
| `PixelforgeAuthenticator` | Bearer key headers; marks a key revoked after `401` so further calls short-circuit. |
| `PixelforgeClient` | HTTP client; maps Pixelforge error codes to typed exceptions; logs via the `pixelforge` channel. |
| `GenerationService` | Create / retrieve / list generations (`Idempotency-Key` on create). |
| `PricingService` | Public `GET /pricing` with cache; falls back to config rates. |
| `UsageService` | Admin reconciliation via `GET /usage` (max 92 UTC days). |
| `WebhookSignatureVerifier` | HMAC-SHA256 of `{t}.{body}` with timestamp tolerance. |
| `WebhookService` | Verify, decode, `insertOrIgnore` by `event_id`, dispatch processing job. |
| `GenerationSynchronizer` | Single writer for status/cost/charge from create, webhook, or poll; forward-only; charges once on success. |
| `ImageStorageService` | Downloads the signed image before the 24h URL expires. |

**Data DTOs:** `GenerationData`, `CreateGenerationRequest`, `WebhookEventData`.

**Exceptions:** `PixelforgeException` and subclasses (`Authentication`, `RateLimit`, `ServiceUnavailable`, `InvalidRequest`, `InvalidSignature`, `InvalidResponse`) with `isRetryable()` / `retryAfter` where relevant.

---

## Jobs & scheduler

| Job / command | Purpose |
| --- | --- |
| `SubmitGenerationJob` | Posts to Pixelforge with uuid as idempotency key; retries on transient errors; fails locally on policy / daily limit / timeout. |
| `ProcessWebhookEventJob` | Applies a stored webhook event through `GenerationSynchronizer`. |
| `SyncGenerationJob` | Polls Pixelforge when webhooks were lost. |
| `DownloadGenerationImageJob` | Persists the finished image to public disk. |
| `pixelforge:sync` | Every minute: re-queue stale polls, stuck submissions, and unprocessed webhooks. |

---

## HTTP layer

| Class | Purpose |
| --- | --- |
| `GenerationController` | Dashboard list/create/show; pricing for estimates. |
| `CreateGeneration` | Reserves credits, creates the row, dispatches `SubmitGenerationJob`. |
| `CreditController` | Buy packages; transaction history; summary (bought / consumed / without markup). |
| `ReportController` | Admin daily + per-user charged vs provider cost; optional Pixelforge usage reconciliation. |
| `PixelforgeWebhookController` | `POST /webhooks/pixelforge` (CSRF-exempt); signature verification → 204. |

---

## Quick setup notes

1. Set `PIXELFORGE_API_KEY` and `PIXELFORGE_WEBHOOK_SECRET`.
2. Point the Pixelforge webhook URL at `https://<your-host>/webhooks/pixelforge`.
3. Run `php artisan storage:link` for stored images.
4. Keep a queue worker and the scheduler running (`pixelforge:sync`).
5. Behind HTTPS terminators (Laravel Cloud, ngrok), trust proxies so asset/Inertia URLs stay `https://` (`bootstrap/app.php`).
