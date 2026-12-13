# Downstream pre-launch review — 12 December 2026

## Launch decision

**Not yet approved for production launch.** Repository fixes and automated checks are complete for this pass, but live integrations, target-database concurrency, browser acceptance and infrastructure readiness have not been verified. Nothing was deployed. This report does not certify that every possible defect or vulnerability has been eliminated.

## Scope and evidence

Reviewed route/middleware boundaries; authentication and account settings; doctor verification and private documents; public profiles and scheduling; patient booking, holds, payment, cancellation and rescheduling; doctor/patient/admin dashboards; prescriptions; staff permissions; activity and lesson access; chatbot projections/limits; payment and email services; database constraints; scheduled expiry/reminders; dependency manifests and compiled frontend assets.

Existing appointment, Safepay and lesson corrections were preserved and regression-tested. Detailed earlier findings remain in BUSINESS_LOGIC_REVIEW.md and CHATBOT_AND_LESSON_REVIEW.md. Those reports' historical test counts and chatbot defaults are superseded by this report.

## Problems fixed in this pass

| Finding | Correction |
| --- | --- |
| 40 PHP dependency advisories affecting six locked packages | Updated compatible Composer dependencies, retaining Laravel 12. Framework is now 12.77.0. Updated lockfile; final Composer audit reports no known advisories. |
| Four frontend advisories, including high-severity transitive vulnerabilities | Updated compatible viewer dependency tree, including viewer 3.80.0, and rebuilt the shipped JS/CSS. Final pnpm audit reports zero advisories. Explicitly disabled unneeded dependency lifecycle scripts; the existing build script locates the installed esbuild binary. |
| Old authenticated sessions were not checked after a password change/reset | Enabled Laravel AuthenticateSession middleware. Added a test proving a session with the previous password hash is rejected. Test actor switching now clears the previous actor's hash to model a real logout/login, without disabling middleware. |
| Visiting an email deletion URL immediately deleted the account | GET now renders an explicit confirmation using the existing auth design; deletion requires a signed, CSRF-protected POST. Added replay/unsigned request tests and retained doctor/audit history checks. Current-session deletion invalidates session and CSRF state. |
| Email change confirmation could fail with a database error if another account registered the address after issuance | Revalidates address ownership before applying the signed email change; tested that the original address is retained. Database uniqueness remains the final concurrency safeguard. |
| Private JSON/files did not receive the same cache protection as authenticated HTML | Apply private/no-store headers to authenticated responses and signed settings links, including downloads and JSON. |
| Safepay credential-bearing requests could follow redirects | Disabled redirects and bounded connection timeouts. Removed free-form provider messages from gateway diagnostic logs; retained status/error-code diagnostics. |
| Reminder scan loaded all appointments in its window into memory | Iterate in batches of 100 while preserving existing claim/idempotency behavior. |
| Chatbot allowance differed from the requested launch policy | Backend defaults and environment example now allow 30 messages per minute and 100 per 24-hour period. Added boundary/reset/session-change tests. |

The account-deletion confirmation is a necessary functional correction, not an application redesign. No placeholder records, mock production integrations, or production data changes were introduced. Test fixtures and mocked HTTP calls are isolated test inputs only.

## Chatbot launch policy

`CHATBOT_BURST_LIMIT=30`, `CHATBOT_BURST_SECONDS=60`, `CHATBOT_MESSAGE_LIMIT=100`, `CHATBOT_WINDOW_SECONDS=86400`. Windows start on first use and expire automatically; the daily reset is not a calendar-midnight reset. Both authenticated account and network budgets apply, so clearing cookies or changing sessions does not reset usage. Shared-IP users share the network ceiling. The separate global Gemini request budget remains 100/hour, with cached catalogue selection and local workflow answers.

Recognized Downstream questions use public projections only; unrelated or ambiguous wording is refused before Gemini calls. The key remains backend-only; no private account, patient, payment or admin data is available to the assistant. All nodes must share a persistent atomic-lock-capable cache. Existing deployment environment overrides must be updated to the requested limits before configuration is cached.

## Verification

- Full PHPUnit suite: 195 tests, 1,722 assertions passed. Tests exercise application HTTP routes, services and an isolated SQLite database; they are not merely static inspections.
- Coverage includes doctor application/verification and portal permissions, public booking, holds/capacity, free/paid confirmation, expiry, cancellations/rescheduling, late payments, duplicate and invalid webhooks, refunds, dashboard ownership/history, consultation requests, prescriptions, children/activity progress, lesson navigation, notifications and chatbot restrictions/quotas.
- Seven JavaScript tests passed: mail signature/idempotency and lesson outline/preference/reading-position behavior.
- Five focused launch-security tests passed, including explicit deletion, replay, stale-password sessions, email collision and private JSON caching.
- Blade compilation and route registration succeeded. The updated viewer bundle built successfully.
- Final Composer and pnpm advisory scans are clear as of this review. This is not a guarantee against unknown vulnerabilities. Generated vendor bundle whitespace is retained because it includes literal template content; it is not hand-edited.

Session hardening follows the framework's documented middleware: https://laravel.com/php/docs/12.x/authentication#invalidating-sessions-on-other-devices

## Unresolved launch gates

1. **Safepay:** With the merchant's actual sandbox credentials and HTTPS webhook URL, test guest checkout, decline, browser cancellation, webhook delay/duplicates, expiry followed by late settlement and refunds. The application never treats a browser return as proof of payment. Refund review records are not proof of returned money. Consultation-request refund events remain unsupported and require an explicit operational reconciliation process before that payment path is used live. The optional save-card/password UI belongs to Safepay and has not been removed from their hosted page.
2. **Real concurrency:** Run simultaneous last-seat bookings, hold conversion, reschedules and payment/expiry races against the selected production database with independent connections. SQLite tests cannot certify MySQL/PostgreSQL row-lock behavior or deadlock recovery under load.
3. **Email and Gemini:** Verify real delivery of account verification/reset, appointment and reminder emails, queue retries, and Gemini credentials/model responses. Automated provider tests use mocks; no real external messages or charges were sent.
4. **Browser acceptance:** Verify mobile/desktop dashboards, checkout redirect/return, lesson outline/scrolling, real media playback and the rebuilt PowerPoint viewer. Browser automation previously failed to initialize; this pass does not claim visual or real-browser acceptance coverage.
5. **Operations:** Configure HTTPS, APP_DEBUG=false, unique APP_KEY, correct application URL, trusted proxy rules for the actual hosting topology, secure session cookies, private storage outside the public document root, least-privilege database credentials and persistent shared cache. Serve only public/. Run the Laravel scheduler every minute and supervised queue workers. Verify backups by restoring one; establish health/error/queue/payment monitoring.
6. **Capacity:** Load-test representative traffic and large datasets on the target host, establish response-time/resource targets and tune PHP workers, database pools and queue concurrency. No public-access capacity or uptime claim is supported by this local test run.

These gates require the target environment and real provider configuration. Keep production payments disabled and do not deploy until they pass. No repository test result substitutes for them.

## Pre-push verification — 13 December 2026

After the Down syndrome educational chatbot expansion and removal of the decorative orange heading icons, the full suite passed: 209 PHP tests / 1,790 assertions, plus 7 JavaScript tests. The chatbot scope update is documented in CHATBOT_AND_LESSON_REVIEW.md. Production launch gates above remain open; pushing source changes does not certify live integration readiness.
