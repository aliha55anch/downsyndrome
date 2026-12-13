# Workflow and stability re-audit — 13 December 2026

## Decision

The tested local workflows pass after the corrections below. **Production launch is still not approved**: live provider tests, real-browser acceptance and target-infrastructure capacity checks remain unverified. Nothing was deployed or pushed during this pass.

## Review and test coverage

Reviewed appointment/hold creation and conversion, availability, payment initialization and callbacks, consultation request submission and admin changes, refunds, expiry jobs and chatbot request recovery. Ran the entire regression suite covering doctor verification, patient/doctor/admin permissions and dashboards, bookings/cancellations/rescheduling, Safepay signed events, patient history/prescriptions, activities/lessons/progress, notifications, account security and chatbot restrictions.

Tests use isolated records and mocked payment-provider responses; the local HTTP smoke test reads the actual running application. No test records were added to the user's local application database. The new schema migration was applied locally.

## Findings and implemented fixes

| Reproduced or identified weakness | Correction and verification |
| --- | --- |
| Duplicate consultation submissions could create multiple requests and payment attempts | Hidden per-form UUID; required UUID validation; patient-scoped unique database constraint; creation of request/payment in one transaction under patient lock. Repeated submission test asserts one request, one payment and exactly two provider HTTP calls (tracker plus auth), not two checkouts. |
| Calling payment initialization again could create another provider tracker | Cache lock serializes initialization and fresh persisted state prevents reopening an initialized/terminal payment. Duplicate initialization test verifies no extra provider call. |
| Consultation return always implied verification was pending unless paid | Explicit failed, not-required, partial-refund and full-refund messages. A browser return still cannot mark payment paid. |
| Consultation refund webhook branch was unsupported | Shared verified refund accounting for both appointment and consultation payments. Reject invalid amounts/currency and cumulative over-refunds; preserve event idempotency; synchronize request/payment status. Full refunds cancel unfinished consultations, while completed history is retained. Admin options display refund states but cannot manually alter card-payment status. |
| Six simultaneous booking processes caused SQLite lock errors for losing requests | Enabled WAL, a bounded 10-second busy timeout and immediate transactions. Repeated multi-process test now produces exactly one successful booking and five normal unavailable responses, with one appointment in the database. Laravel's immediate transaction option is effective on the tested PHP 8.5 runtime (requires PHP 8.4+); other runtime/database combinations require their own test run. |
| Expiry scan materialized every overdue appointment ID | Replaced full ID collection with batches of 100, retaining locked state rechecks and transactional release behavior. Existing expiry tests pass. |
| A stalled chatbot network request could leave controls loading indefinitely | 35-second AbortController timeout, friendly error and guaranteed control restoration. JavaScript test simulates a never-resolving request, aborts it and verifies loading/input/button recovery. |

## Test results

- Full PHPUnit suite: **213 tests, 1,823 assertions passed** (followed by a targeted admin refund-note regression check). Includes a real six-process race against a shared, isolated SQLite database, not six sequential mocked calls.
- Focused appointment/payment suite after refund changes: **31 tests, 263 assertions passed**.
- JavaScript: **8 tests passed**, including stalled-request recovery, lesson controls and mail-signature/idempotency checks.
- Local HTTP smoke: **120 requests, 8 concurrent clients, zero failures**, across `/`, `/doctors`, `/activities`, `/login`, `/register`, `/appointments`, `/api/health` and `/about`.
- HTTP elapsed **8.39 seconds**, p50 **428 ms**, p95 **1,625 ms**, maximum **2,436 ms**. Client concurrency does not turn PHP's local development server into a production worker pool. The dataset is small; these numbers are not a production capacity guarantee.
- Blade compilation, chatbot JavaScript syntax and authored diff whitespace checks passed.

## Operational requirements and limitations

1. Apply `php artisan migrate` when releasing the new code. Existing records receive null submission keys; old open forms must be refreshed to receive a key. No historical records are removed.
2. Every application node must use the same persistent atomic-lock-capable default cache for payment initialization, as well as the chatbot's configured shared cache. A local file cache is suitable only for a single-node instance.
3. Safepay success/decline/cancel/refund/delayed webhook tests still need actual sandbox credentials and a public HTTPS callback. New consultation refund support resolves the earlier code gap; it still needs merchant sandbox verification. No real charge or refund was made.
4. Real Gemini responses and real mail/queue delivery were not tested. Existing mocked failure/retry and permission tests passed. Confirm scheduler/queue supervision and monitoring before release.
5. Repeat independent-process booking, payment/expiry and rescheduling races on the selected production database/runtime. This pass demonstrates one-slot contention on local SQLite/PHP 8.5, not every concurrency interleaving or production database engine.
6. Run sustained production-like load with representative data, monitor worker/database memory and connection usage, and exercise backups/restoration. The smoke test does not establish heavy-traffic capacity, absence of memory leaks or guaranteed crash-free operation.
7. Real-browser mobile/desktop acceptance, external video/PowerPoint playback and payment redirect UI remain unverified in this environment. HTTP responses and DOM-control tests are not a substitute for those checks.

No automated failure remains in the completed test runs. The gates above are unverified external/environment checks, not a claim of production readiness.
