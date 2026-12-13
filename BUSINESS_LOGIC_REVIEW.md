# Business logic refinement — 12 December 2026

The existing Laravel application and its role boundaries were retained. No visual redesign, new payment provider, database migration, or replacement booking system was introduced. The only view change is wording within the existing payment page.

## Corrections

| Area | Finding | Correction |
| --- | --- | --- |
| Seat selection | Review holds used one unique time key, preventing multiple patients from reviewing a multi-seat slot. Browsing and doctor counts omitted those holds. | Separate dated-slot hold keys; shared capacity accounting across the public browser, availability endpoint, and doctor consultation pages. Duplicate review holds by the same patient are rejected. |
| Booking | Expired recurring reservations could leave unique keys occupied. Review expiry updated appointments without updating payments. Concurrent submissions could race the per-patient reservation limit. | Reuse the expiry service, clear expired payment/seat records together, and serialize reservation creation using patient and doctor locks. Held-booking conversion rechecks idempotency. |
| Payment windows | A reservation could extend beyond its appointment start. | Cap review and payment deadlines at the appointment start; a payment received after the start cannot automatically confirm attendance. |
| Availability | Dated slots bypassed doctor leave, and the presence of a dated slot could reactivate unpublished recurring hours. | Apply leave to dated-slot listing and booking. Recurring hours require their own publication flag. Leave cannot override an active booking or review hold. |
| Doctor settings | Replacing consultation options deleted their records and could lose slot associations. Duration edits could disagree with existing slot lengths. | Update options in place and deactivate omitted types. Reject duration changes while relevant future slots exist. Reject inconsistent dated-slot durations during booking. |
| Rescheduling | Patient and doctor actions only worked with recurring times and retained incorrect slot associations or meeting links. | Both use the booking service to check and allocate the replacement seat, update its slot association and meeting link, and release the original capacity transactionally. |
| Appointment history | Past visits still awaiting a doctor outcome disappeared from patient history. Expired payments could remain in dashboard pending lists. | Include past confirmed/rescheduled visits in history; synchronize expired reservations on relevant dashboard and appointment reads. Include pending cancellations on the patient dashboard. |
| Late payments | Review bookings incorrectly occupied capacity. Admin review could not reclaim dated seats and did not connect cancellation to refund review or notify participants. | Late paid bookings remain unconfirmed without holding a seat. Admin confirmation requires verified payment and available capacity. Cancellation creates a refund-review case; both decisions notify participants. |
| Safepay checkout | Hosted checkout used an undocumented source value and omitted session source metadata. | Use the documented `hosted` source in both places while retaining normal guest `payment` mode. |
| Safepay webhooks | Unknown trackers were permanently acknowledged; retry metadata changed payload hashes; refund timestamps could be objects rather than strings; late-payment audit events recorded the wrong previous status. | Return a retryable response for unmatched trackers and process subsequent deliveries. Fingerprint canonical event contents without mutable delivery metadata, still rejecting changed financial data. Parse Safepay timestamp objects and preserve the actual prior appointment status. |
| Payment integrity | Admins could manually change card-funded consultation requests to paid. A fast successful consultation webhook could be overwritten by the controller's failure branch. | Safepay alone controls card-payment status. Require verified payment before approval/completion of card-funded requests and preserve concurrent successful settlement. |
| Email updates | Repeated reschedules reused the first email key, suppressing later updates and reminders. | Include the reschedule revision in those outbox keys. Retries of the same revision remain idempotent. |

## Password prompt on Safepay

No password input or password validation exists in the application's appointment payment forms. The reported prompt is on Safepay's hosted page. Safepay documents password creation for optional card saving and authentication for an existing saved-card account. Guest payment does not require creating a Safepay account.

The integration retains `mode=payment`, does not request card saving, and now uses the documented hosted checkout source. The existing payment note explains that card saving and password creation are optional. This does **not** remove fields from Safepay's own page. No documented hosted-checkout parameter to suppress those optional provider controls was found. Any requirement to hide them completely must be confirmed with Safepay; bank authentication must remain available.

References checked:

- [Safepay Express Checkout](https://safepay-docs.netlify.app/build-your-integration/express-checkout/)
- [Webhook structure and types](https://safepay-docs.netlify.app/developers/webhooks/webhook-types/)
- [Safepay Checkout 2.0 and optional card saving](https://safepay.helpscoutdocs.com/article/169-how-to-make-a-payment-on-safepay-checkout-2-0)

## Verification

- `php vendor/bin/phpunit`: **137 tests, 1,356 assertions, all passing**, using the isolated in-memory SQLite test database.
- `node --test tests/apps-script/Code.test.cjs`: **3 tests passing**.
- `php artisan view:cache`: all Blade templates compiled successfully.
- `git diff --check`: no whitespace errors.
- Existing tests cover authentication, role/ownership boundaries, doctor verification/profile management, activities, patient care, prescriptions, notifications, and payment flows. Added regression coverage targets the corrected booking and payment edge cases.
- Updated the checkout-source expectation to `hosted`. Corrected a stale public-profile test expectation to the existing label, `Verified professional`; the actual profile interface was preserved.

## Deployment verification still required

This checkout has no local application environment or real Safepay credentials. HTTP provider calls were mocked; no real charge, refund, deployment, or production database change was made.

Before declaring the deployment production-ready:

1. Configure the matching sandbox API, secret and webhook keys. Register the deployed HTTPS `/webhooks/safepay` endpoint and verify a real guest checkout, declined payment, browser cancellation, delayed webhook, duplicate delivery, and refund.
2. Check the password/save-card behavior with the merchant's actual hosted page. Obtain Safepay support confirmation if optional wallet controls must be hidden entirely.
3. Run simultaneous last-seat requests and payment/expiry races against the actual production database engine. SQLite feature tests do not prove multi-connection row-lock behavior on another engine.
4. Run Laravel's scheduler and configured queue workers. Verify expiry, reminders, and delivery of queued email outbox messages with the deployed mail provider.
5. Keep production payments disabled until the merchant's production credentials and end-to-end checks are complete. Refund cases are requests for review/processing, not proof that money has been returned; verified provider refund events remain the source of truth.

The repository tests pass, but these external deployment checks have not been performed and production readiness is not certified by this review alone.
