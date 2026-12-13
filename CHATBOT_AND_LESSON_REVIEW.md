# Downstream chatbot and lesson reader refinement

## Chatbot behavior

- Only recognized, complete Downstream questions reach public knowledge lookup. Unrelated, mixed-topic and instruction-override prompts receive a fixed redirect without Gemini calls. Unknown wording is conservatively refused; this is a bounded platform assistant, not unrestricted conversational generation.
- Workflow answers are maintained server-side against existing routes and behavior. Public doctor, activity and lesson lookups query current published/approved records with explicit field projections. The assistant cannot retrieve patient records, credentials, payment records, admin secrets or perform application actions.
- Gemini remains integrated for public catalogue selection. Only public titles and allowed record IDs are transmitted. Its response must match the allowed ID schema; model-generated prose never reaches the user. Exact record lookups and workflow guidance are answered locally. Public catalogue selections are cached for five minutes and invalidated by changed public metadata.
- API keys remain in backend environment/configuration and are sent in the provider header. Raw questions, identity and chat history are not sent to Gemini. Provider errors are generic, with a brief cooldown and no automatic retries.
- The supplied avatar is copied unchanged and displayed with its original proportions in the existing launcher/header.

## Configurable usage controls

Defaults in `config/chatbot.php` and `.env.example`:

| Setting | Default |
| --- | --- |
| CHATBOT_MESSAGE_LIMIT | 100 |
| CHATBOT_WINDOW_SECONDS | 86400 (24 hours from first use) |
| CHATBOT_BURST_LIMIT | 30 |
| CHATBOT_BURST_SECONDS | 60 |
| CHATBOT_API_LIMIT | 100 provider requests globally |
| CHATBOT_API_WINDOW_SECONDS | 3600 |
| CHATBOT_ANSWER_CACHE_SECONDS | 300 |
| CHATBOT_FAILURE_COOLDOWN_SECONDS | 60 |

Daily and burst budgets apply to both authenticated account and server-observed network address. New sessions and spoofed forwarding headers do not reset them; IPv6 addresses are grouped by /64. All incoming attempts count, including refused/invalid messages. Exceeding a limit returns a friendly response with `Retry-After`; the frontend temporarily disables sending. Resets are automatic. People sharing a public IP also share its budget. This deliberately limits guest/account rotation; adjust configuration for the deployment's shared-network traffic.

Quota updates are protected by an atomic cache lock. Configure `CHATBOT_CACHE_STORE` to a persistent store with atomic-lock support. Multiple application nodes must share that store; separate file caches would give separate budgets. Production array cache fails closed. Global provider limits further bound usage, but this is not a substitute for infrastructure-level distributed-abuse protection.

## Lesson reader

- Preserves existing section-per-page URLs, child selection, enrollment resume, completion requirements and Previous/Next transitions between lessons.
- Adds a titled section outline with current-section/completion indication, an accessible show/hide button, and full-width content when hidden. Mobile starts with the outline hidden unless a preference was saved. Without JavaScript the outline stays accessible.
- Removes the duplicate decorative section heading from this reader only. Actual authored educational headings/content remain intact.
- Loads outline/progress metadata for the lesson collection and the content payload only for the current section. Pagination remains at authored section boundaries; a single long authored section still scrolls naturally rather than being split mid-HTML or mid-media.
- Saves the outline preference and per-section scroll position locally; the reading key is scoped to the account, child, lesson, section and content update. Browser back/forward snapshots are respected. Storage failures do not break navigation.
- Keeps videos at 16:9 with contained sizing, images proportional, wide tables scrollable, and main-page scrolling free of a nested reading viewport.
- Allows the existing YouTube iframe API through CSP so progress tracking can initialize. Very tall content can now trigger the existing timed-view tracking without needing 10% of the entire article visible at once.

## Verification and remaining release checks

- Full PHPUnit suite: **189 tests, 1,621 assertions**, passed using isolated SQLite and mocked provider requests.
- JavaScript tests: **7 passed**, including outline state, mobile default, persisted preference, scroll restoration, unavailable browser storage and existing mail-script regression tests.
- Focused coverage includes adversarial/off-topic questions with no provider calls, invalid Gemini responses, hidden/draft records, public-only field projections, cache changes, quota exhaustion/reset, session/header bypass attempts, daily 50-message allowance, existing booking/progress permissions, section pagination and responsive video markup.
- JavaScript syntax checks and Blade template compilation passed.
- No real Gemini credentials were available, so a live provider request was not made. Validate the configured key/model and shared cache in staging before release.
- The browser automation tool failed to initialize in this environment. Desktop/mobile visual inspection, real video playback and browser scrolling remain staging checks; DOM-control tests and server-rendered markup checks are not a substitute for those checks.

Earlier appointment/Safepay corrections are preserved and documented separately in `BUSINESS_LOGIC_REVIEW.md`.

## Scope update — Down syndrome education

The latest user instruction expands the assistant beyond Downstream-only platform questions. `DownSyndromeKnowledge` now supplies reviewed educational responses about causes, types, development, screening/diagnosis, support, therapy and early intervention. It accepts Down syndrome, Down’s syndrome and downsyndrome spellings. Personal diagnosis and medication queries receive an educational boundary and referral, not a diagnosis or prescription. Unrecognized, mixed-topic, harmful and unrelated questions remain refused; this does not promise an answer to every possible wording or establish legal compliance in every jurisdiction.

Sources reviewed on 12 December 2026:
- https://www.cdc.gov/birth-defects/about/down-syndrome.html
- https://www.nichd.nih.gov/health/topics/down/conditioninfo/treatments
- https://health.nih.gov/health-topics-a-z/down-syndrome

Source links are shown in chat; external URLs are restricted to these HTTPS authorities. Reviewed answers are local and require no Gemini call. Existing Gemini catalogue selection, data boundaries and 30/minute, 100/day request limits remain unchanged. Knowledge additions should receive editorial/clinical review before expansion.

Validation: 75 chatbot tests passed (454 assertions), including 13 educational question variants, medical boundaries, harmful and mixed-topic refusal, quotas and provider validation. Frontend JavaScript syntax check passed. This scope update supersedes earlier statements that all general Down syndrome questions are refused.
