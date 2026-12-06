# Decision log (ADRs)

> Lightweight architecture decision records. Every session inherits these. Keep entries short:
> **Context / Decision / Status / Consequences**. When a decision changes the data model, update
> `docs/specs/` too. `Accepted` = build to it; `OPEN` = do not assume — needs an owner's call.

## Accepted

### ADR-1 — Multi-guard web auth
- **Context:** Three distinct login entities (admin, brand, talent) plus a future mobile app.
- **Decision:** Breeze multi-guard session auth — `admin → users`, `brand → brands`, `talent → talents`. Sanctum for the mobile API.
- **Status:** Accepted.
- **Consequences:** Separate guarded route groups/dashboards per entity; a single role-aware login dispatches to the right guard (see ADR-D). Phase 0 default guard is `admin` (only migrated auth table); brand/talent tables land in Phase 1. Sanctum tokens issued in Phase 4.

### ADR-2 — Services + Actions, thin controllers, one envelope
- **Context:** Web-Ajax and API must never drift; logic must be reusable and testable.
- **Decision:** Business logic lives in Services and single-purpose invokable Action classes; controllers are thin and only orchestrate; every action returns a `Response`. Web-Ajax and API share one JSON envelope and the **same** services.
- **Status:** Accepted.
- **Consequences:** `{ success, data, message, errors, meta }` via `ApiResponse` + `response()` macros; DTOs flow Form Request → Service → Resource; controllers hold no queries/logic.

### ADR-3 — State machines for every lifecycle
- **Context:** Many entities have documented, guarded lifecycles.
- **Decision:** `spatie/laravel-model-states` models every documented lifecycle: contract, contract_step, contract_message, project, brand, talent profile, review, media.
- **Status:** Accepted.
- **Consequences:** Transitions are explicit, guarded, and auditable; each stateful model gets a state column + State classes (built with the model in Phase 1+). *(The availability, service, and affiliation lifecycles were removed with their features — see ADR-K/L/M.)*

### ADR-4 — Configurable contract-flow steps (Strategy/Factory) + snapshot
- **Context:** Admins configure contract flows; in-flight contracts must stay stable when a flow is edited.
- **Decision:** One `StepHandler` per `step_type` (form/approval/upload/payment/contract/message/schedule/info) via Strategy + Factory. Flow steps are **snapshotted** into `contract_steps` at contract creation.
- **Status:** Accepted.
- **Consequences:** Editing/archiving a flow affects only **future** contracts; adding a step type = a new handler, no schema change; final-payment automation is a handler setting (see ADR-B).

### ADR-5 — Media library is the source of truth for uploads
- **Context:** Uploaded assets vs. external links/embeds.
- **Decision:** `spatie/laravel-medialibrary` (collections + conversions for thumbnails) owns all **uploaded** files. Manual `*_url` columns for uploads are dropped and replaced by accessors resolving from the library. Plain URL columns are kept only for **external** links/embeds (YouTube/Vimeo, social, brand-collab, press).
- **Status:** Accepted.
- **Consequences:** Thumbnails are conversions, not columns; `docs/specs/schema-master.md` documents the original URL columns with an implementation note.

### ADR-6 — Promote query-critical JSON to pivots / indexed columns
- **Context:** Discovery & search must filter efficiently; several spec fields are JSON arrays.
- **Decision:** Promote query-critical arrays to pivot tables / indexed columns — `brand_creative_needs.talent_types`, `brand_aesthetics.mood_tags`, `equipment`, `software_stack`. Non-queried preferences stay JSON.
- **Status:** Accepted.
- **Consequences:** Indexed filtering with `spatie/laravel-query-builder`; a little denormalization; exact pivots defined in Phase 1. (Supersedes the earlier "discovery/search schema additions" open item.)

### ADR-7 — i18n + RTL
- **Context:** Bilingual product (English/Arabic), Egypt-first, RTL required.
- **Decision:** `mcamara/laravel-localization` for locale-prefixed routes (`/en`, `/ar`) + `spatie/laravel-translatable` for translatable attributes; RTL UI.
- **Status:** Accepted.
- **Consequences:** Default locale hidden in URL (`/login` and `/ar/login` both work); language switcher; `dir`-aware layouts with logical utilities; the translatable-attribute policy lives in `docs/conventions.md`.

### ADR-8 — Quality gates
- **Context:** Reliability of a multi-write, money-touching domain.
- **Decision:** Pest unit + feature tests; dedicated fail-log channels; `DB::transaction` on every multi-write operation.
- **Status:** Accepted.
- **Consequences:** Log channels `app`/`auth`/`contracts`/`media`; `Service::runInTransaction()` wraps transaction + failure logging (catch → log to channel with context → rethrow / error envelope); green tests are part of the Definition of Done.

### ADR-9 — Docs & process discipline
- **Context:** Keep project knowledge coherent and avoid sprawl.
- **Decision:** Docs are a fixed set, updated **in place**; a descriptive docblock sits above every function; **no git operations, ever**.
- **Status:** Accepted.
- **Consequences:** `docs/` updated in place each phase + a dated `changelog` line; agents never `add`/`commit`/`push`.

### ADR-10 — Tailwind v4 toolchain *(retained from Phase 0)*
- **Context:** Breeze's installer scaffolded a Tailwind **v3** setup into a project whose Vite plugin is v4.
- **Decision:** Standardize on Tailwind **v4** via `@tailwindcss/vite`; dark mode is the **class** strategy.
- **Status:** Accepted.
- **Consequences:** v3 config files removed; `app.css` uses `@import 'tailwindcss'` + `@plugin '@tailwindcss/forms'` + `@custom-variant dark` + `@source`/`@theme`; `@tailwindcss/vite` restored in `vite.config.js`.

### ADR-K — Rate card / services removed
- **Context:** The per-talent rate card (`services` table + `Service` state machine) duplicated pricing that is better expressed once, and it coupled the contract engine to a talent-owned catalog.
- **Decision:** Remove services entirely (table, model, factory, state machine, policy, routes/controllers/requests/resources, the `services` profile block, and its key from every `default_blocks` seed + existing `profile_blocks`). The single Pricing rate (`talents.booking_type`/`booking_value`) replaces it. **Contract amount comes from the flow, not a service** — captured by the flow's form/quote step (`FormStepHandler` amount field). `service_id` is dropped from `contracts` and `contract_enquiries` (FK + column).
- **Status:** Accepted.
- **Consequences:** Contracts no longer reference a service; `ContractResource`/contract payloads, `InitiateContract`, `ConvertEnquiryToContract`, `StoreEnquiryRequest`, and the enquiry Blade lose all service references. Append-only drop migrations (`2026_07_10_000100`, `_000300`, `_000400`) remove the schema and clean already-migrated databases.

### ADR-L — Availability & travel removed
- **Context:** The availability badge/state machine and the travel/rate-tier fields added lifecycle and UI surface that the product no longer wants; enquiries were gated by availability.
- **Decision:** Remove `availability_status` (+ its discovery index and `Availability` state machine), the public-profile availability badge, the enquiry availability gate, and `willing_to_travel` / `travel_regions` / `rate_tier`. **Enquiries are now always allowed.** `rate_tier` is superseded by the single Pricing rate (ADR-K).
- **Status:** Accepted.
- **Consequences:** The availability & travel dashboard route/controller/request/resource, sidebar entry, Alpine handler, discovery filter, and dashboard-home badge are gone. Drop migration `2026_07_10_000200` removes the columns (index first).

### ADR-M — Affiliations & press removed
- **Context:** Agency affiliations and press features were low-signal profile satellites carrying their own tables, models, and (for affiliations) a state machine.
- **Decision:** Remove `agency_affiliations` and `press_features` (tables, models, factories, the `Affiliation` state machine, `AgencyAffiliationPolicy` + `PressFeaturePolicy`, routes/controllers/requests/resources), the `press` profile block (catalog row + content editor + public partial + its key from `default_blocks`), and the affiliations section/partial.
- **Status:** Accepted.
- **Consequences:** Drop migrations `2026_07_10_000300` (tables) and `_000400` (block types + existing `profile_blocks` rows) remove the schema.

### ADR-N — "Skills" rename, editor consolidation & Pricing rate
- **Context:** The talent dashboard had five profile-ish tabs (Profile editor, Professions, Account) plus the "Professions" label, which the product wants to simplify to a single Profile surface and rebrand as **Skills**. The removed rate card (ADR-K) also left the profile with no way to state a price.
- **Decision:**
  1. **Terminology:** "Professions" is renamed **Skills** across all user-facing copy, Blade, translation keys, and routes (route segment `professions` → `skills`; names `talent.professions*` → `talent.profile.skills*`). Talent-side symbols follow: `ProfessionsService` → `SkillsService`, `ProfessionController` → `SkillController`, `StoreProfessionRequest` → `StoreSkillRequest`.
  2. **Persistence unchanged:** the `talent_types` table, `TalentType` model, and `talent_type_id` FKs stay as the physical layer — **`talent_types` is the Skills catalog**. A physical table rename would cascade into brand creative-needs, projects, and API lookups, so it is a deliberate **future** migration, not done here.
  3. **Editor consolidation:** the standalone **Professions** and **Account** tabs are folded into the **Profile editor**. The sidebar becomes **Home · Profile · Content · Reviews · Contracts**. The Profile editor holds Identity, Skills, **Username** (the public `slug`, relabelled "Username" in UI + validation — column unchanged, still unique/auto-generated), Publish (`is_published`, moved from Account), Pricing rate, and Blocks. Publish moves to `PATCH /talent/profile/publish`.
  4. **Pricing rate:** new nullable `talents` columns `rate_unit` ENUM(project, day, hour) / `rate_amount` DECIMAL(10,2) / `rate_currency` CHAR(3), edited in the Profile editor. All-or-nothing (a complete rate or none), NOT translatable. Replaces the removed rate card (ADR-K); public display is a later prompt.
- **Status:** Accepted.
- **Consequences:** Migration `2026_07_10_000500` adds the rate columns. The admin "profession template manager" relabel + `ProfessionCatalogService` → `SkillCatalogService` rename apply **when the admin side is built** (not present in the current talent-slice codebase). No `api-docs` regeneration was possible — the mobile API is Phase 4 and there is no `composer api-docs` script yet; `docs/api.md` (the contract doc) is updated by hand instead.

### ADR-O — Instagram-style profile header (cover/hero removed)
- **Context:** The public profile led with a large cover/hero banner. The product wants an Instagram-style, avatar-led header that reads as a personal profile and surfaces the new Pricing rate.
- **Decision:**
  1. **Remove the cover/hero image.** The `hero` media collection + `hero_image_url` accessor on `Talent` are removed, along with the hero uploader in the Profile editor (`uploadHero` action, `profile.hero` route, `TalentProfileService::setHeroImage`, the Alpine hero state). No column drop is needed (hero was a media-library accessor). The **`avatar`** collection stays. *(The `hero` **block type** in the catalog/`default_blocks` is a separate concept and is untouched — it is still skipped in the render loop because the header replaces it.)*
  2. **Instagram-style header** (token-only, dark + light + RTL): a large circular **avatar** (initials/gradient fallback), **display_name** + **@username** (the `slug`) + an optional "…" menu (copy profile link), a secondary line (primary **Skill** or headline), a three-item **stats row** — **Projects** (count of `projects`) · **Views** (`view_count`) · **Rating** (avg of approved reviews, hidden when none), the **bio**, an optional external-link row, and **Contact** / **Leave a review** CTAs. A thin token-based accent strip tops the page.
  3. **Pricing rate shown** near the identity as a "From {currency} {amount} / {unit}" chip (ADR-N), hidden entirely when no rate is set.
- **Status:** Accepted.
- **Consequences:** Header stats read from already eager-loaded relations (`projects`, approved `reviews`) — no N+1. Demo/showcase seeders no longer attach a hero cover image. Everything is built from existing design tokens (`resources/css/app.css`), verified in dark, light, and RTL.
- **Follow-up (2026-08-12) — the `hero` BLOCK TYPE is retired too.** Keeping it "untouched but skipped" left talents an editable block row (title + Visible toggle) that changed nothing on the public profile. Migration `2026_08_12_000100_retire_hero_block_type` deletes every `hero` placement, strips the key from each skill's `default_blocks`, and flips the catalog entry to `is_active = false`; `TalentTypeSeeder` no longer lists it and `BlockTypeSeeder` seeds it inactive. The `block_types` row itself stays (keys are frozen, deactivated types are grandfathered), and the defensive `key !== 'hero'` filters in `profile.blade.php` / `PublicProfileResource` / `TalentProfileController` stay as belt-and-braces for any un-migrated data.

### ADR-P — Public profile primary CTA is "Message" (interim = brand-auth redirect)
- **Context:** The public profile's primary CTA was **Contact** (the no-login enquiry/booking flow, Prompt C / ADR-O). The product wants the primary CTA to be **Message** — the entry point to the brand↔talent chat — but the chat isn't built yet. The chat is also the **contract-initiation** entry point (a brand messaging a talent starts the conversation that becomes a contract), which ties to the still-open contract-initiation slice.
- **Decision:** The public profile's primary CTA becomes **Message** (superseding Contact; "Leave a review" stays as the secondary CTA). It points at a reserved, talent-scoped named route **`brand.talents.message`** (`GET /brand/talents/{talent:slug}/message`, `App\Http\Controllers\Brand\TalentMessageController`). The route is public and branches on brand auth itself:
  - **Not authenticated as a brand** → store this talent's public profile as the intended return URL (`url.intended`) and redirect to brand authentication (`route('login', ['role' => 'brand'])`; the login view pre-selects the Brand role from `?role`), so a later iteration can open the chat straight after auth.
  - **Authenticated as a brand** → interim stub: redirect back to the profile with a **"Messaging coming soon"** flash. A clearly-marked `TODO(brand-messaging)` hook marks where the real brand↔talent chat (`contract_messages`) / contract initiation attaches.
- **Status:** Accepted (interim). No new tables, no chat wiring yet.
- **Consequences:** The `talent.enquire` route/controller (contract_enquiries) is untouched — only the CTA changed. When the brand↔talent chat / contract-initiation slice lands, it replaces the stub body in `TalentMessageController` (and the brand contract room, Phase 2C, hangs off the same thread). **This is the concrete home for the open contract-initiation decision** — see the contract-initiation notes in `talent-spec.md`.

### ADR-Q — Profile blocks & projects are skill-scoped (`talent_type_id`)
- **Context:** A talent can have several skills. The product wants the public profile to render **one tab per skill**, so blocks (and projects) must belong to a skill rather than sitting in one flat list.
- **Decision:**
  1. **Scope column.** `profile_blocks` and `projects` gain a nullable `talent_type_id` FK (nullOnDelete). **NULL = a profile-level / universal item rendered above the tabs; NOT NULL = the item lives in that skill's tab.** `profile_blocks.position` is now ordered **within a scope** (per `talent_id, talent_type_id`), indexed `(talent_id, talent_type_id, position)`. A backfill stamps existing projects to the talent's primary skill and existing blocks to the single skill their gate matches (universal/ambiguous → NULL).
  2. **Per-skill seeding (behavioural change).** Adding a skill seeds **that skill's** `default_blocks` into its own tab (`SeedBlocksForSkill`, replacing the old global-merge `SeedProfileBlocks`/`MergeDefaultBlocksForTypes`). Dedupe is scoped to **(talent, skill, block_type)**, not global — so a model-photographer gets its own **gallery in both tabs** (each with its own `portfolio_items` via `block_id`). *(The demo/showcase seeders curate a cleaner layout: universal talent-level blocks — hero, reviews, brand collabs — sit once at profile level, while gated + repeatable blocks go per-tab.)*
  3. **`is_repeatable` reinterpreted** as "may appear more than once **within one scope**". The block picker is per-scope: it offers only blocks eligible **in the scope being added to** (a `by_type`/`by_category` block only in a tab of a skill it's gated to; universal blocks in any tab **or** the universal section) and omits non-repeatable blocks already present **in that scope**. Blocks can **move between scopes** (`moveBlock` re-stamps `talent_type_id`, validated for eligibility + per-scope repeatability).
  4. **Removing a skill deletes its tab's blocks but PRESERVES content:** gallery items are un-linked (`portfolio_items.block_id` → NULL) and the skill's projects are un-scoped (`projects.talent_type_id` → NULL). The UI requires an explicit confirmation; the removal is logged.
- **Status:** Accepted.
- **Consequences:** New endpoints/params — block add/reorder are scoped (`talent_type_id`), plus `PATCH /talent/profile/blocks/{block}/move`; the projects editor gains a skill selector (defaults to the primary skill). The public profile renders a universal section + a tab per skill (all block content stays eager-loaded — no N+1). Migration `2026_07_11_000200` adds the columns/indexes and reports backfill counts.

### ADR-R — Public profile = two regions (identity/universal, then lazy skill tabs)
- **Context:** With skill-scoped blocks (ADR-Q), the public profile should read as **identity + universal data first, then one tab per skill** — shareable, back-button-friendly, and cheap to load.
- **Decision:**
  1. **Region 1 (always visible):** the Instagram-style header (avatar, name, @username, stats, Message + Leave-a-review CTAs — no cover), the universal/meta data (location, **Pricing rate**, skill chips — a chip activates its skill's tab), and the **profile-level blocks** (`talent_type_id = NULL`, visible, in position order).
  2. **Region 2 (skill tabs):** one tab per linked skill **that has visible blocks** (ordered primary-first, primary active by default); a tab whose skill has no visible blocks is hidden; a single-skill talent shows **no tab bar** (its blocks render directly). A tab's panel = that skill's visible blocks (each via its block-type partial, grandfathered types still render); the **Projects** block lists only that skill's projects.
  3. **Lazy + deep-linked:** the active tab renders **server-side**; other tabs are fetched on first click via `GET /{slug}/tab/{skill}` (envelope `{ html }`, eager-loaded, no N+1) and cached client-side. The active tab is mirrored in the URL (`?skill={slug}`) so it's shareable and the back button works (`popstate`). `view_count` bumps once per profile view, not per tab switch.
- **Status:** Accepted.
- **Consequences:** New route `talent.tab` + the `profileTabs` Alpine component. `App\Http\Resources\PublicProfileResource` documents the shape the mobile API (Phase 4) returns: `identity` (header + universal/meta + pricing rate + skills), `universal_blocks`, and `skills[]` each with `blocks[]`. No `composer api-docs` regeneration — the mobile API isn't built yet; `docs/api.md` is the hand-maintained contract.

### ADR-S — Skills are named as disciplines, not people
- **Context:** The six `talent_types` (the Skills catalog — ADR-N) were seeded as person-nouns (Model, Photographer, Cinematographer (DOP), Creative Director, Stylist, Graphic Designer). A skill is an *activity a booking is for*, so it should read as the discipline — "Modeling", not "Model".
- **Decision:**
  1. **Rename the six rows to disciplines:** Modeling, Photography, Cinematography, Creative Direction, Styling, Graphic Design, with matching slugs (`modeling` / `photography` / `cinematography` / `creative-direction` / `styling` / `graphic-design`), icons (`lucide-<slug>`), and en+ar `name`/`description`. A data migration (`2026_07_11_000300`) renames existing rows and the `TalentTypeSeeder` produces the new values, so `migrate:fresh --seed` and an in-place migration converge. **`talent_types` IDs are unchanged**, so every FK (`talent_talent_type`, `block_type_talent_type`, `brand_project_talent_types`, `brand_creative_need_talent_type`, `profile_blocks.talent_type_id`, `projects.talent_type_id`) is untouched.
  2. **`category` stays the enum** `model | crew | creative` (it gates blocks and scopes discovery filters); only its **display labels** become Modeling / Crew / Creative. When a category group holds a single chip whose label would duplicate the group header (Modeling), the **redundant header is suppressed**.
  3. **No redirects:** old `?skill=<old-slug>` deep links break — accepted pre-launch.
- **Status:** Accepted. *(The Arabic names are a first pass — stakeholders should confirm the AR copy; `عرض الأزياء` / `التصوير الفوتوغرافي` / `التصوير السينمائي` / `الإدارة الإبداعية` / `تنسيق الأزياء` / `التصميم الجرافيكي`.)*
- **Consequences:** Data-driven surfaces (talent-card kicker, public-profile secondary line + skill chips, admin Skills catalog, brand creative-needs, API lookup) show the new names automatically. Display-label code changed in `discover.blade.php` + `dashboard.js` (`scopeLabels`) and the editor's per-skill category label. Every seeder/factory/test that referenced an old slug or name literal was updated; nothing references `photographer` / `stylist` / etc. as a slug literal.

### ADR-F1 — Polymorphic post author, posting gated to talents by policy
- **Context:** The feed launches with talents as the only publishers, but the product may later let brands post. A `talent_id` FK would make that a migration + backfill.
- **Decision:** `posts.author` is a **polymorphic morph** (aliased `talent`; `brand` reserved), and every actor-side feed reference (liker, follower, comment author, reporter, viewer) is likewise a morph. Posting is restricted to talents by **`PostPolicy::create` alone**.
- **Status:** Accepted (2026-07-22).
- **Consequences:** Enabling brand posting is a one-line policy change, zero schema work. The feed enforces an aliased morph map (`talent`, `brand`, `user`, `post`, `comment`, `project`); implementation must fold the existing contract-engine morph keys into the same map so enforcement doesn't break in-flight contract data.

### ADR-F2 — Project shares: live reference + `shared_snapshot` fallback
- **Context:** A `project_share` post references a talent's Project. Snapshot-everything (the contract-step rule, ADR-4) would show stale content; a bare FK breaks the post when the Project goes away.
- **Decision:** The post **live-references** `projects.id` and renders the current Project; a `shared_snapshot` JSON frozen at share time lets an unpublished/deleted Project degrade to a **dead-but-intact frame** (no link-through) instead of a broken post. *(Widened in revision 5W:* the snapshot captures `{title translations, cover_media_path, client_name, year, media_count, skill_ids, shared_at}` so the dead frame renders complete — cover, meta line and skill chips — marked "This Project is no longer available".)
- **Status:** Accepted (2026-07-22) — deliberately deviates from the contract-step snapshot rule. **Confirmed by the owner 2026-11-17** (feed-spec Q1 closed).
- **Consequences:** Shares always show current work (the feed is a living surface, unlike a legal contract trail); withdrawal of a Project withdraws its content from the feed while preserving thread integrity. `posts.project_id` is `nullOnDelete`.

### ADR-F3 — Mentions stored as entity ID + offset, never as username text
- **Context:** Usernames (the `slug`) are user-editable; storing `@username` strings in rendered bodies breaks every historical mention on rename.
- **Decision:** The raw body is stored **as typed**; each mention is a `mentions` row holding the mentioned entity's **morph + ID + `start_offset` + `length`** (multibyte-correct character offsets). The renderer resolves the **current** Username at read time. A body edit deletes and fully re-parses — no offset diffing.
- **Status:** Accepted (2026-07-22).
- **Consequences:** Username changes never break links; rendering escapes first then injects markup, with `<bdi>`/Unicode isolates for mixed-direction bodies. Limits: 10 mentions/post, 5/comment.

### ADR-F4 — Link chips parse from the URL string; enrichment is best-effort and async
- **Context:** Instagram and peers block scraping; a chip that waits on a network fetch renders late or never.
- **Decision:** A `LinkProvider` driver registry parses **provider + handle/resource from the URL string alone — zero network** — so the chip is instantly useful. A queued `FetchLinkPreviewJob` enriches (oEmbed → Open Graph) best-effort into the deduplicated `link_previews` row (`url_hash`); failure keeps the parsed chip and never surfaces an error.
- **Status:** Accepted (2026-07-22).
- **Consequences:** Adding a provider is a driver + config line. The fetcher carries a mandatory SSRF guard (scheme allowlist, DNS-resolved private/reserved-range rejection, redirect/timeout/size caps) and never renders remote HTML; `embed_html` only for allowlisted providers, sanitized. This introduces the project's first queued jobs — the queue connection and a feed fail-log channel land with it.

### ADR-F5 — Feed pagination = cached candidate-ID list keyed by actor + seed
- **Context:** Offset pagination over a ranked, moving feed drifts: new posts shift pages, producing duplicates and gaps mid-scroll.
- **Decision:** `FeedService` computes the **full candidate ID list once per feed session** (tier 1 seeded-shuffled follows + tier 2 discovery, interleaved, diversity-capped), caches it **10 minutes keyed by viewer + seed**, and slices it per page. The cursor is an opaque base64 `{seed, offset}` token. Guests/zero-follow viewers get discovery only, seeded per session (D14).
- **Status:** Accepted (2026-07-22).
- **Consequences:** Provably stable paging (tested with mid-scroll inserts); new posts appear on the next session/refresh, not mid-scroll. Hydration is one `whereIn` + `FIELD()` ordering. Ranking weights live in `config/feed.php`, never in code.

### ADR-F6 — Denormalized counters in-transaction + nightly reconciliation
- **Context:** Feed lists render counts on every row; live `COUNT(*)`s don't scale, and async counters drift visibly.
- **Decision:** `likes_count`, `comments_count`, `shares_count`, `replies_count`, `followers_count`, `following_count`, `posts_count` are **denormalized columns mutated inside the same DB transaction as the source write** (CounterService + observers). A nightly `feed:reconcile-counters` recomputes from source and reports drift.
- **Status:** Accepted (2026-07-22).
- **Consequences:** Reads are free; any bug-induced drift self-heals within a day and is logged. The reconcile command is covered by a test that corrupts counters and asserts repair.

### ADR-F7 — Two-level comment depth
- **Context:** Unlimited nesting produces unreadable threads and unbounded recursive queries.
- **Decision:** **Comment → reply, two levels, hard.** A reply to a reply attaches to the same `parent_id` and auto-prefixes an `@mention` of the reply author (the Instagram model).
- **Status:** Accepted (2026-07-22).
- **Consequences:** `comments.parent_id` is one self-FK deep; listing is two bounded queries (comments + preview replies); tombstones (D12) keep threads intact under deletion.

### ADR-F8 — Guest read unrestricted; write intent captured and replayed after auth
- **Context:** The feed is an acquisition surface — a login wall kills it; but a guest's tap on ✦ shouldn't evaporate either.
- **Decision:** Every read route allows guests. A guest write returns **401 with the JSON envelope carrying `{action, target_type, target_id}`**; the UI expands the control inline into a sign-in prompt (no blocking modal, scroll preserved), and a `PendingIntent` session service **replays the action exactly once after successful auth** and clears it.
- **Status:** Accepted (2026-07-22).
- **Consequences:** `resolve.actor` middleware (never rejects) + `require.actor` (envelope-401) on write routes; extends the ADR-P `url.intended` pattern to actions. Covered by end-to-end replay tests for like, follow and comment.

### ADR-F9 — Saved and liked collections are private
- **Context:** Bookmarks (revision 5X) add SAVED/LIKED dashboard views. Some platforms surface likes publicly as a social signal; a casting marketplace's shortlists are competitively sensitive.
- **Decision:** Saved and liked collections are **private, visible only to their owner**. No public likes tab on profiles; every collection endpoint is scoped to the current actor with no ability to request someone else's. The `bookmarks` table is polymorphic on both sides so saving **talents** (the brand shortlist) and **Projects** later is a policy flip, not a migration — only `bookmarkable_type = post` is enabled this phase (`ToggleBookmark` rejects the rest with a clear message).
- **Status:** Accepted (2026-07-22). Revisit "public likes" only as an explicit product decision.
- **Consequences:** `posts.bookmarks_count` is denormalized in-transaction and reconciled nightly (ADR-F6 pattern). Save is guest-gated with intent replay like every other write (ADR-F8).

## Open — needs owner (surface every session)

### ADR-A — Three brand-side user modes
- **Context:** Brand accounts appear to support multiple user modes with different access.
- **Decision:** TBD — define the modes and their access/authorization logic.
- **Status:** OPEN — needs owner (**product**).
- **Consequences:** Shapes the brand guard/authorization model and possibly a `brand_users` (roles) table; blocks brand team/permission features.

### ADR-B — Final-payment-leg automation boundary
- **Context:** Whether the last payment step auto-completes or requires a manual confirmation.
- **Decision:** TBD — manual confirm vs. auto, expressed as a `PaymentStepHandler` setting.
- **Status:** OPEN — needs owner (**Kanta / billing**).
- **Consequences:** Defines `PaymentStepHandler` config and what triggers contract completion (ADR-4).

### ADR-C — Talent admission flow
- **Context:** Open self-signup vs. an admin-approval gate for talents.
- **Decision:** TBD — choose the admission model.
- **Status:** OPEN — needs owner (**product**).
- **Consequences:** Drives onboarding routing and the default of `talents.is_active` / publish gating.

### ADR-D — Web login UX
- **Context:** One unified login vs. separate per-role login routes.
- **Decision (updated 2026-07-18):** **Hybrid.** The public login stays unified and role-aware for the
  two marketplace entities (`/login`, segmented Talent | Brand control, `LoginRequest` accepts only
  those roles, absent role defaults to talent; `?role=brand` deep link per ADR-P). **Staff sign in on a
  fully separate screen** — `GET|POST /admin/login` (`admin.login[.store]`), its own enterprise-styled
  view (`admin/auth/login`), and `AdminLoginRequest` (subclasses `LoginRequest` to inherit rate limiting
  + single-active-identity, guard pinned to `admin`, no role field). Guests are redirected per area
  (`redirectGuestsTo`: first path segment — or second after a 2-letter locale — `admin` → staff login).
- **Status:** Accepted for admin-vs-public. Talent-vs-brand remains unified (revisit only if the
  marketplace flows diverge).
- **Consequences:** The public form can never authenticate the admin guard (`role=admin` fails
  validation). Breeze's User-based auth tests target `/admin/login`. The staff view is `noindex`.

### ADR-E — Brand-spec completeness
- **Context:** Some brand-side spec sections originally referenced unfetchable Claude artifact URLs and may have gaps.
- **Decision:** Confirm completeness against `docs/specs/brand-spec.md` before building Phase 2.
- **Status:** **Resolved (Accepted)** — confirmed at the start of Phase 2A. `brand-spec.md` is a complete
  transcription (all pages, workflows, lifecycles) and covers every schema-master §4/§5 table; no gaps.
- **Consequences:** Phase 2 (brand) build unblocked; Phase 2A schema shipped against the confirmed spec.

### ADR-F — `contracts.brand_project_id` FK *(retained from Phase 0)*
- **Context:** Brand/project workflows reference a contract running under a project, but the FK isn't in the `contracts` definition.
- **Decision:** Add `brand_project_id → projects (nullable, nullOnDelete)` on `contracts`.
- **Status:** **Resolved (Accepted)** — added in Phase 2B (`add_brand_state_and_campaign_link`) once
  `brand_projects` existed. `Contract::project()` / `Project::contracts()` relations wired.
- **Consequences:** A project groups many contracts; a completed public project is a profile showcase.

### ADR-G — Brand/talent password-reset tables *(retained from Phase 0)*
- **Context:** Phase 0 points the `brands`/`talents` password brokers at the shared `password_reset_tokens` table (inert — unused yet).
- **Decision:** TBD — dedicated per-entity reset tables vs. shared, decided when those auth flows are built.
- **Status:** OPEN.
- **Consequences:** Affects Phase 1 auth flow migrations for brand/talent.

### ADR-H — Admin RBAC: role enum vs. spatie/laravel-permission
- **Context:** schema-master §6 lists `users.role` as "ENUM(talent, brand, admin) — or use a roles
  table". Admin governance (flow authoring, moderation, contract-step intervention, settings, staff
  management) needs *granular, per-capability* authorization, not a single coarse label.
- **Decision:** **Accepted — spatie/laravel-permission**, bound to the **`admin`** guard. No `role`
  enum column on `users`. Roles (super-admin / moderator / support) compose granular permissions
  (manage-flows, moderate-content, intervene-contracts, manage-settings, manage-users); `User` uses
  `HasRoles` with `$guard_name = 'admin'`.
- **Status:** **Resolved (Accepted)** — Phase 3A. Package installed, tables migrated,
  `RolesAndPermissionsSeeder` seeds the roles/permissions and grants the demo admin super-admin.
- **Consequences:** Admin screens gate on permissions (e.g. `@can('manage-flows')`), so new capabilities
  are added as permissions without schema changes. Talent/brand entities keep their own guards and are
  unaffected (their "role" is their guard/table, not a spatie role).

### ADR-T — Block governance split: catalog owns eligibility, skills own preselection
- **Context:** The admin Skills page edited each skill's `default_blocks` against the FULL `block_types`
  list, which quietly made it an eligibility surface: preselecting a block a skill wasn't gated for
  implied the gate didn't matter. Eligibility (`availability` + `block_type_category` /
  `block_type_talent_type`) and preselection (`talent_types.default_blocks`) are different decisions with
  different owners.
- **Decision:** Two admin pages with a hard boundary.
  1. **Block Catalog Manager** (`/admin/blocks`, new permission **`manage-blocks`**, super-admin only by
     default) owns which block types EXIST and WHO can use them: create/edit (translatable name +
     description, icon), `availability` universal / by_category / by_type with the pivot gates synced to
     the active mode (stale gates removed), `is_active` (platform on/off), `is_repeatable` (once per
     scope, ADR-Q), `default_layout`, `content_source`, and `settings_schema` (validated well-formed
     JSON). **Guard rails:** `key` and `content_source` are immutable once any `profile_blocks` reference
     the type (422); deactivating or narrowing eligibility **grandfathers** existing placements — they
     keep rendering, the type just stops being offered (the talent picker already filters `is_active` +
     eligibility). Deletion is not offered.
  2. **Skills Template Manager** (`/admin/skills`, unchanged permission `manage-flows`) owns ONLY the
     ordered preselection per skill: it offers exactly the blocks the catalog makes eligible for that
     skill (`ProfileBlockService::isEligibleForScope` — the same predicate the talent picker uses), drag
     to order, and flags a preselected key that has since become ineligible ("no longer eligible",
     removable). Server-side, `SkillCatalogService::updateDefaultBlocks` rejects ADDING an ineligible
     key but allows reordering/removing around a stale one (forcing cleanup would block unrelated edits).
- **Status:** Accepted (2026-07-16). Both managers are two-layer gated (`can:` middleware + service
  re-check) and every mutation is activity-logged (`catalog` log).
- **Consequences:** `default_blocks` can hold grandfathered keys; consumers (SeedBlocksForSkill) already
  treat it as a plain key list. The `manage-blocks` permission is seeded and granted to super-admin only —
  grant it to other roles per need.

### ADR-V — Contract templates: an admin-authored contract "schema" with a live document
- **Context:** The contract engine had flow-step templates but no concept of the contract's TERMS or a
  rendered contract DOCUMENT. Standard terms (payment split, cancellation forfeit, revisions, usage) had
  no home; the `contract` step type anticipated a `settings.template` reference that was never built. The
  ask was an admin surface to author the contract's terms with a live preview and apply it to contracts.
- **Decision:** A standalone **contract-template library** (`/admin/contract-templates`, gated
  `manage-flows`), linked per flow.
  1. `ContractTemplate` stores the standard-terms parameters + a **fully custom, reorderable `clauses`
     list** (`{label, body}` with numeric tokens). One default per `applies_to` scope; a default is
     protected from deactivation/deletion.
  2. A `contract_flow` optionally references a template (`contract_template_id`). At contract creation the
     resolved terms are **frozen onto `contracts.terms_snapshot`** (InitiateContract) — so editing a
     template only affects FUTURE contracts, consistent with the flow-step snapshot rule (ADR-4).
  3. **One renderer, two callers:** `App\Contracting\ContractDocument` normalizes a template (for the
     builder's live preview, driven by sample inputs) or a contract (for the room, driven by live values)
     into the `$doc` consumed by `contracts/partials/document.blade.php`. The builder's preview posts to a
     debounced endpoint that renders the SAME partial, so it is WYSIWYG-accurate.
- **Status:** Accepted (2026-08-03).
- **Consequences:** Terms are versioned by snapshot, not by reference — a contract's document is stable
  for its whole life. Templates are authored independently of flows and reused across them. Alternatives
  rejected: embedding terms in the flow's `contract` step settings (authoring buried in the flow builder,
  no standalone document surface) and a single global template (no per-category variation). Open item:
  whether verifying/confirming terms should write a signature event into the contract timeline (today the
  document is a read-only rendering; the existing `contract` step still records the signature).

### ADR-U — Admin verification is a hard prerequisite for going public
- **Context:** Self-serve talents and brands could reach the public surfaces with no admin review — a
  talent went `Live` needing only a display name; a brand went `Published` needing only completed
  onboarding. `brands.is_verified` existed but was cosmetic (a trust badge, not a publish gate); talents
  had no verification concept at all. The requirement: nothing goes public until an admin approves it.
- **Decision:** Verification (`is_verified`) is the go-live gate for **both** entities.
  - Talents gain an `is_verified` column (migration `2026_08_02_000100`); the `ToLive` guard now requires
    `display_name` **and** `is_verified`. Brands get a new guarded `ToPublished` transition
    (`Complete→Published`, `Unpublished→Published`) requiring `is_verified`.
  - The guard is the hard floor for **every** path (self-serve and admin). The self-serve publish
    endpoints add a friendly 422 pre-check; the admin moderation UI shows **Verify** for both kinds and
    hides **Publish** until verified.
  - `verify` is **one-way** (both entities). To take a live account down, use Suspend/Unpublish — not
    un-verify. New `TalentModerationService::verify` mirrors the brand method; both audit
    (`talent.verified` / `brand.verified`).
  - Already-public rows are **grandfathered** (backfill `is_verified=true` for live talents / published
    brands) so the gate only bites future transitions.
- **Status:** Accepted (2026-08-02). **Talent half superseded by ADR-AC (2026-11-04)** — brands unchanged.
- **Consequences:** A newly-registered account is `unverified` and cannot publish until a moderator acts —
  the `created/draft` (talents) and `is_verified=false` (brands) moderation queues are now a real approval
  funnel, not a passive count. Factory defaults for the published/live states are `is_verified=true` (with
  `unverified()` states for negative tests). **Decided 2026-11-17 (owner): verification does NOT auto-publish** —
  it stays a separate act (and, for talents since ADR-AC, a badge only).

### ADR-W — V1 release scoping via feature flags (talent + feed + public profile)
- **Context:** The client wants to ship to production now with ONLY the talent side, the public feed, and
  the public talent profile. Brand, contracts, and messaging are largely built but must be hidden this
  release and returned in later versions — without deleting code or forking a throwaway branch.
- **Decision:** Config-driven feature flags (`config/features.php`: `brands`, `contracts`, `messaging`),
  **default ON** so dev/staging + the full test suite run the complete app; the **production `.env`** turns
  them OFF (`FEATURE_*=false`). Enforcement is **runtime** (so it is testable via `config([...])`): a
  `feature:<name>` middleware (`App\Http\Middleware\EnsureFeature`, disabled → 404) gates route groups, a
  `@feature('brands')` Blade directive gates views, and `App\Support\Features` is the read accessor. Nav
  arrays carry a `feature` key and are filtered. Registration/login go talent-only; the feed hides the
  brand rail/follows; the public profile hides the Message CTA; the admin hides brand/contract consoles.
  `config/feed.php` `allow_following_brands` tracks `FEATURE_BRANDS`. **Do NOT** revoke `manage-flows` to
  hide contract admin — it is shared with Skills templates; gate by feature instead.
- **Kept in V1:** Reviews (no brand/contract FK) and the talent "Brands I've worked with" portfolio block.
  Admin stays fully functional (mandatory talent verification + feed moderation).
- **Status:** Accepted (2026-08-06).
- **Consequences:** Re-enabling a feature later = flip one env var (contracts/messaging imply brands). The
  contract/brand tables + demo seeders stay; a production V1 seed runs only the catalog/config seeders
  (Roles/TalentType/BlockType/Settings) — confirm `SettingsSeeder` tolerates a null `default_contract_flow_id`
  or keep `ContractFlowSeeder` (dormant). Reversibility is test-proven (`tests/Feature/FeatureFlagsTest`).

### ADR-X — A project carries one or more skills, on its own page
- **Context:** Projects were a row in the generic content-table editor (`ContentRegistry` +
  `BlockContentController`) with a single optional `talent_type_id` scope (ADR-Q). Two things were wrong.
  A project is not a flat table row — it has a cover, credits, long-form copy and metrics, and it is the
  most important thing a talent publishes; the generic form gave it a two-field treatment. And a single
  optional scope both (a) let a project exist with no discipline at all, which makes it unplaceable on the
  public profile, and (b) forced a campaign film that is cinematography *and* creative direction into one
  tab.
- **Decision:** Projects get a **dedicated page** (`/talent/projects`) that is the ONLY write path, and a
  project must be tagged with **at least one** of the talent's own skills.
  - New pivot `project_talent_type` (unique `(project_id, talent_type_id)`, `position` = tag order).
  - `projects.talent_type_id` **stays** as the HOME tab and is kept equal to tag 0, so ADR-Q's single-scope
    readers keep working untouched.
  - The tab test is `Project::belongsToScope()` / `scopeInSkillScope()`, which matches the home column **OR**
    a tag — the pivot only ever ADDS tabs, so a row written straight to the column (factory, a seeder muted
    by `WithoutModelEvents`, un-migrated data) can never drop off the public profile.
  - The rule is enforced in `TalentProjectService` (domain, 422) *and* `StoreProjectRequest` (field error), so
    it holds no matter who calls.
  - `projects` was **removed from `ContentRegistry`**: the content page shows a signpost panel instead of a
    second editor, and `/talent/content/projects` redirects to the Projects page. The now-dead `skill_scoped`
    machinery in `BlockContentController` and the generic editor partial went with it.
- **Status:** Accepted (2026-08-18).
- **Consequences:** Removing a skill still preserves content (ADR-Q) but now re-homes each affected project on
  its **next remaining tag** and only un-scopes the ones that ran out (`SkillsService::untagProjects`).
  `ProjectFactory::configure()` mirrors a factory-set `talent_type_id` into the pivot so factories and
  seeders produce the same shape the editor writes. A project tagged with two skills appears in **both**
  tabs — a deliberate widening of ADR-R's tab semantics. Aliases/keys unchanged (a pivot needs no MorphMap
  entry). Open item for stakeholders: whether an un-scoped leftover project should stay visible in the
  universal region or be hidden until it is re-tagged (today: visible).
- **V1 trims (2026-08-18):** the composer is **English-only** — the Arabic title input is commented out with
  the same note the profile editor uses for its AR headline/bio, since V1 ships without an AR/EN toggle
  (ADR-W). `form.title.ar` stays in the payload, and `TalentProjectService::dropEmptyForeignTranslations()`
  strips blank non-English locales before storage: storing `ar => ''` would make spatie return the blank
  instead of falling back, so a title would render EMPTY on /ar. Because spatie's `setTranslations()` merges
  per locale, an Arabic value stored earlier survives an edit through the English-only editor. A blank
  **English** value is deliberately left alone — that input is on screen, so clearing it must clear the
  translation. The **cover is optional** (no rule in `StoreProjectRequest`, not part of `canSave`) and now
  says so in the UI.

---

## ADR-Y — Skills nest into a controlled speciality vocabulary (nine skills, two levels)
- **Date:** 2026-08-22
- **Context:** The client's structure specs (`profile.html`, `project.html`, `spcialist.html`) define the
  portfolio as a set of skills, each carrying its own proof, and add a **second level** the schema did not
  have: a skill nests into four-to-seven *specialities*. The spec also expands the catalog from six skills
  to nine, adding **Direction**, **Hair & makeup** and **Retouching & post**.
- **Decision:**
  - `talent_types` grows to **nine** rows (migration `2026_08_22_000200`, idempotent with
    `TalentTypeSeeder`). The spec's orthography lands too — "Modeling" → **Modelling**, title-case →
    sentence-case. **Slugs are unchanged**: `modeling` stays `modeling` because the slug is the public deep
    link (`?skill=`, `filter[type]=`) and ADR-S already broke those once; an orthographic fix does not
    justify breaking them again.
  - New `specialities` table (migration `2026_08_22_000100`) owned by one skill, plus
    `speciality_talent` and `project_speciality` pivots. `slug` is unique **per skill, not globally** —
    "Fashion" legitimately lives under photography, modelling *and* styling, and that overlap is precisely
    what lets one search assemble a whole crew.
  - **Two levels is the whole tree.** There is no third level and no free-text field anywhere: a talent
    picks from the list and can never type into it. An invented entry would never match on the project
    side, and the filter would silently stop working.
  - Every speciality answers **one question — what kind of subject**. Output format (campaign, editorial,
    lookbook, e-commerce) is a property of the project, not the person, and stays out of this tree.
    Four-to-six is the target; Photography earns a seventh for genuinely different commercial work.
  - `is_regional` flags the entries added for this market specifically (**Modest fashion**, **Arabic
    lettering**). They are commercial categories with their own clients and casting logic in KSA and the
    UAE, not filters applied to a broader category.
  - **Two rules, each enforced in exactly one place.** A talent's picks must belong to a skill they hold:
    `SkillsService::setSpecialities()` (422). A project's picks must hang off one of its tagged skills:
    `TalentProjectService::assertSkillSpecialities()` (422), validated against the skill set the project
    will **end up** with, so re-tagging skills and specialities in one request stays consistent. Never
    reimplement either.
  - Governance mirrors ADR-T's block catalog: `/admin/skills` is the only way an entry is born; the slug is
    **locked** once created (renaming it would drop every talent and project already matched through it);
    and retiring is **grandfathering, never a delete** — `is_active = false` removes it from every picker
    while existing claims keep rendering and keep being found.
- **Status:** Accepted (2026-08-22).
- **Consequences:**
  - `Speciality` needs its `speciality` **MorphMap alias** (the admin catalog writes it to the activity
    log) — as does any future model touching a morph column.
  - Removing a skill now detaches that skill's speciality claims. This deliberately does **not** follow
    ADR-Q's preserve-the-content rule: a claim carries no content, and an orphaned one would keep the talent
    in a discovery filter for a skill they no longer hold.
  - Discovery gains `filter[speciality]` (matched on slug). Because slugs repeat across skills, passing
    `fashion` alone matches fashion photographers, models *and* stylists — narrowing is what combining it
    with `filter[type]` is for. Retired entries still match so nobody drops out of search when the catalog
    moves on.
  - Categories for the new skills: **Direction = `crew`** (the spec says it deliberately mirrors
    cinematography, so it takes the same category and therefore the same eligible blocks);
    **Hair & makeup = `crew`** (a HMUA books with a kit — the equipment block); **Retouching & post =
    `creative`** (the software stack is the proof).
  - Two latent test fragilities surfaced and were fixed rather than papered over: an assertion comparing a
    *sorted* actual against an *unsorted* expectation (it only passed while modeling held a lower id than
    photography), and one comparing a raw skill name against escaped HTML (`Hair & makeup` renders as
    `Hair &amp; makeup`).
- **Open for stakeholders:** the Arabic speciality names are a first pass and need a native review; the
  spec's "left out on purpose" list (production, location scouting, set design, illustration, 3D & CGI,
  sound & music, copywriting, crew roles) is deliberately **not** seeded — promote an entry when a request
  repeats three times.

---

## ADR-Z — The portfolio is six sections: Now, About, Skills, Reviews, Recognitions, Willing to explore
- **Date:** 2026-08-22
- **Context:** The client's `profile.html` structure spec defines a talent page as six named sections. Three
  already existed in some form (About ≈ the identity header, Skills ≈ ADR-Q/R + ADR-Y, Reviews ≈ the
  reviews block). Three did not: the **Now** strip, **Recognitions**, and **Willing to explore** — plus two
  new About fields (`worldview`, `social`).
- **Decision:** Map the spec onto the EXISTING block system rather than replacing it (the stakeholder call).
  Sections that describe the *page* stay in the header; sections that are *content* become blocks.
  - **NOW** — `will_travel` and `is_available` booleans + `availability_changed_at` on `talents`, rendered
    as one strip at the top of the header. `will_travel` is a **yes/no, never a list of cities**: which
    city and on whose budget is the conversation the platform wants people to start.
    `availability_changed_at` is stamped **only when availability actually flips** — an undated toggle
    looks current forever, which is worse than showing nothing.
  - **This supersedes the availability half of ADR-L, and is NOT a revert.** ADR-L removed an
    `availability_status` ENUM (available/booked/unavailable) + `willing_to_travel` + a `travel_regions`
    JSON list. The spec asks for two plain toggles, so these are new columns with new names and simpler
    semantics. ADR-L's *other* half stands unchanged: **availability is INFORMATION, never a gate** —
    enquiries are not blocked by it, and discovery only narrows on it when a brand explicitly asks.
  - **ABOUT** — `worldview` (translatable) is taste and point of view, kept apart from `bio`
    (background and track record) and **prompted** in the editor with specific questions; an unprompted
    second textarea beside Bio just gets a second bio typed into it. `talent_social_handles` mirrors
    `brand_social_handles` so both sides of the platform describe a social presence identically.
  - **RECOGNITIONS** — peer vouches, and the distinction from reviews is entirely **who writes them**:
    a review is BRAND → talent after a booking completes (verified because the booking happened here, and
    therefore impossible at launch); a recognition is TALENT → talent, needs no booking, and so works from
    day one. The author is always a talent on the platform, which is what stops the section becoming
    anonymous praise. Both go through the **same admin moderation queue**, and `RecognitionState` is
    deliberately identical to `ReviewState`. Rendered to look **visibly different** from reviews — no star
    ratings, quote-led, relationship given prominence — because if both render as one wall of praise
    neither gets read.
  - **WILLING TO EXPLORE** — `talent_interests`: a direction tied to a skill and (optionally) a kind of
    work. **Structured, not free text**, because as prose it reads as a mood, nobody acts on it, and brands
    cannot filter it. The skill is deliberately **NOT** required to be one the talent already holds —
    naming a discipline you do not yet list is the entire point of the section.
  - **Profile-level blocks are DATA, not a hardcoded list.** `talent_types.default_blocks` seeds into one
    skill's TAB (ADR-Q), which is right for a gallery and wrong for a section describing the person — it
    would repeat down the page once per skill. New column `block_types.is_profile_default` flags the blocks
    seeded ONCE at `talent_type_id = NULL`, so the catalog governs it the way it governs eligibility
    (ADR-T's principle) instead of a list of keys living in the seeding action.
- **Status:** Accepted (2026-08-22).
- **Consequences:**
  - `SeedBlocksForSkill` now returns blocks in **two scopes** — the skill's tab blocks and, on the first
    call for a talent, the profile-level defaults. Two existing tests encoded the old invariant ("every
    seeded block is stamped with the skill", "zero universal blocks") and were updated to the new one,
    deriving the expected count from the catalog rather than hardcoding it.
  - Demo seeders build `profile_blocks` by hand (for control over positions and content), so they read
    `default_blocks` and would miss profile-level blocks entirely. Shared trait
    `Database\Seeders\Concerns\SeedsProfileDefaultBlocks` keeps that rule in one place.
  - `Recognition`, `TalentSocialHandle` and `TalentInterest` each need a **MorphMap alias** — as does any
    new model that can reach a morph column, or writes throw `ClassMorphViolationException`.
  - Discovery gains `filter[available]`, `filter[will_travel]` and `filter[open_to]` (a stated direction's
    skill slug). `open_to` is the one filter that surfaces someone who **wants** the work but has not done
    it yet — which no keyword search over prose could.
  - A peer vouches **once**; re-submitting REPLACES the earlier vouch and sends it back through moderation
    rather than throwing. An approved vouch that is then reworded must not stay public on the strength of
    the old decision.
- **Bug this surfaced (worth remembering):** the first cut of `updateNow()` compared the incoming value
  against `$talent->is_available` by hand to decide whether to stamp the date. On a model whose attribute
  was never hydrated — a fresh insert relying on the column default, a `select()`ed subset — the unset
  attribute reads as `null`, `(bool) null` is `false`, and flipping to "not available" compared
  `false !== false` and **silently saved nothing**. The fix is to assign first and let `isDirty()` (which
  consults the original attributes and treats a newly-known value as a change) decide. `TalentFactory` now
  also sets both toggles explicitly so a factory model matches a real row.
- **Open for stakeholders:** whether an approved recognition should survive a *minor* edit rather than
  always returning to the queue; whether "Willing to explore" should also accept a direction with no skill
  at all (today a skill is required, which is what keeps it filterable); AR copy for the new sections.

---

## ADR-AA — A project is client, description, media, collaborators, skills and a hidden date
- **Date:** 2026-08-22
- **Context:** The client's `project.html` structure spec. Three of its six sections already existed
  (Description, Skills & specialities via ADR-X/ADR-Y, and Client as a plain column). Three did not
  behave as specified: **Media** was a single cover rather than the ordered work, **Collaborators** did
  not exist at all, and **Date** was a `year` rendered on the page when the spec says it must be
  recorded and never shown.
- **Decision:**
  - **CLIENT is hidden when empty.** No "personal project" placeholder and no empty label. A test, a
    personal shoot, an editorial nobody commissioned: the absence says it.
  - **DATE is recorded, not displayed.** New `projects.occurred_on` (indexed with `talent_id`) so work
    can be ordered by recency and "shot recently" is answerable. It appears nowhere on the public page —
    a strong project from three years ago should not be discounted for its age, and a date in the corner
    of a card is exactly how that discounting happens. **`year` becomes a DERIVED PROJECTION** of it,
    kept because the feed's project spreads, the API resources and existing rows read it.
  - **MEDIA is the ordered work.** New multi-file `media` collection (images + video) beside the
    single-file `cover`. The ORDER is the edit: the first frame is doing the most work, so it is chosen
    rather than defaulted. Uploads append; `lead_image_url` falls back cover → first media item.
  - **COLLABORATORS: `person + skill + role → one credit`.** Skill says what someone CAN do, role says
    what they did HERE — on a shoot with six people credited, only the role separates the director from
    the assistant. **Two kinds, and the difference decides everything:**
    - **On-platform** (`talent_id`): tagging writes the credit onto THEIR portfolio, so it REQUIRES
      THEIR CONFIRMATION. Lands `pending` and is invisible *everywhere* — public project page
      included — until accepted. Without that, anyone could attach a name to work they did not do.
    - **Off-platform** (`name`): a real credit for someone not on Fama. Nobody to ask, no portfolio to
      write to, never leaves this project — so it is `listed` immediately. The confirmation rule does
      not apply because there is nothing to claim on anyone's behalf.
  - **Declining and withdrawing are the SAME transition** (`accepted → declined`). Someone who no longer
    wants to be publicly associated with a project must be able to say so at any point, not only in the
    first minute.
  - **A credited project is filed under the CREDIT's skill, not the project's** — you can be credited as
    a stylist on someone else's photography job, and it belongs under Styling on your page.
- **Status:** Accepted (2026-08-22).
- **Consequences:**
  - `Talent::portfolioProjects(?int $scope)` is THE portfolio view: owned projects in that scope plus
    accepted credits, de-duplicated. The public projects block and the profile's project count both read
    it, so the count matches what the page shows.
  - **Accepting a credit ensures a `projects` block exists in the target scope.** Discovered live:
    photography's `default_blocks` seed a gallery, not projects, so confirming a credit put the work in
    a tab that rendered nothing — the confirmation promise ("this now appears on your profile") was a
    lie. `ProjectCreditService::ensureProjectsBlock()` closes it, and any seeder writing `accepted`
    straight to the column skips that step (the showcase seeder now goes through `accept()`).
  - **A credit may name a skill the collaborator does not hold** — the project OWNER picks it. Those fall
    back to the universal region rather than vanishing into a tab that does not exist.
  - Owning a project and being named on a credit are **separate authorisation questions**, checked
    separately: owning never lets you answer on someone else's behalf, and being credited never lets you
    edit someone else's credit block.
  - Credit notifications deliberately reuse the feed notification payload shape so they land in the ONE
    notification inbox — a talent should not have to look in two places to learn they were credited.
  - `ProjectCredit` needs its `project_credit` MorphMap alias.
- **Bug this surfaced (worth remembering):** with `year` still mass-assignable, the demo seeder set
  `year` directly while the factory set `occurred_on`, and the two silently disagreed (`occurred_on`
  2022, `year` 2025). A projection that anything can write is not a projection. `year` was removed from
  `$fillable` — the mutator assigns `$this->attributes` directly and so bypasses fillable — which makes
  divergence impossible and, with `preventSilentlyDiscardingAttributes` on, turns any attempt to
  mass-assign it into a throw rather than a silent inconsistency.
- **Open for stakeholders:** whether a credit should be restricted to skills the collaborator actually
  lists (today the owner may name any skill, with the universal-region fallback above); whether a
  declined credit should be re-requestable by the owner or stay refused; video length limits for the
  media gallery (today only file size is capped, at 50 MB); AR copy for the new sections.

## ADR-AB — The fama-ui prototype is the product UI; six product rules adopted with it
- **Date:** 2026-10-12
- **Context:** The client delivered a static HTML/CSS prototype (`fama-ui`: 19 screens + a developer
  handoff) and asked for the app to match it exactly, plus six standing product rules.
- **Decision:**
  - The prototype CSS is shipped **verbatim** (`public/fama-ui/css`) and every redesigned page renders through
    `<x-fama.layout>`, which loads only those sheets + the JS bundle (no Tailwind) so the two systems never
    fight. Page-specific prototype styles live in `public/fama-ui/css/pages/<page>.css`. The prototype's JS
    (fake data) is NOT shipped — behaviour is Blade + Alpine on the real endpoints.
  - **No dashboard** — Profile structure is home (views + steps to Live at its top).
  - **No primary skill** — skill order is tab order; `is_primary` is a derived projection of position 0,
    maintained by `SkillsService::syncPrimaryFromOrder()`.
  - **Live / Private** — a Private profile shows no link anywhere, only its status.
  - **Draft and save** — Profile structure edits one draft; a bottom bar saves or discards (Undo). Avatar
    and publish/private stay immediate (a file and a state change are not draft content).
  - **No reviews** — `features.reviews` (default false) hides them; Recognitions replace them. Backend kept.
  - **Co-owners** — confirming a credit makes you a co-owner. Any owner edits or leaves; only a sole owner
    deletes. Rule lives in `Project::isOwnedBy()/isSoleOwner()` + `ProjectPolicy`; a creator leaving hands the
    project to the earliest-confirmed co-owner (their credit row is kept; tags re-homed to the heir's skills).
- **Consequences:** Daylight (`daylight.css`) no longer styles the feed (kept for the contrast gate and any
  remaining surface). Brand/admin/contract surfaces stay on the Tailwind system until they get a design.
  Arabic is paused in the prototype — new copy is English-only via `__()`.

## ADR-AC — Going Live is three saved steps; admin verification no longer gates talents
- **Date:** 2026-11-04 — per the co-founder prototype (`profile.js` FAMA_INDEX_REQ / FAMA_INDEX_REC /
  FAMA_PROFILE_DONE), stakeholder-confirmed. **Supersedes ADR-U's talent gate** (brands keep ADR-U).
- **Context:** The prototype's profile path has no review step: "nobody needs to approve any of it". ADR-U
  made `is_verified` a hard prerequisite for a talent going Live, so a finished profile sat Private waiting
  for a moderator.
- **Decision:** `App\Services\ProfileCompletionService` is THE home of the path.
  - **Go Live** = display name · a skill AND a speciality · a city (`goLiveSteps()` / `canGoLive()`). A
    profile goes Live **by itself** when these are saved — `App\Actions\Talent\SyncGoLiveState`, called via
    `syncAfterWrite()` from `TalentProfileService::updateCore` and `SkillsService::setSpecialities/removeType`.
    Created/Draft → Live when ready; Live → Draft when a save breaks a step (edge-triggered: `$wasReady`
    captured before the write, so profiles Live before this rule are grandfathered). **Unpublished and
    Suspended are deliberate holds and are never undone by a save**; an Unpublished talent goes Live by hand
    (`PATCH /talent/profile/publish`, pre-checked with `canGoLive()` → 422).
  - `ToLive` keeps only the display-name backstop — so an admin's Publish stays an override.
  - **Stand out** (advisory, never gates) = show (a project, three gallery photos or a showreel) · three
    projects · headline · photo · experience (brand collabs) · links (any social handle) · bio. `show` lists a
    Live profile in the **Creatives Index** (`isListed()`). **Profile done** (`isProfileDone()`) = all ten.
  - **Landing:** a talent's login and the site root go to the Feed when the profile is done, else Profile
    structure (`homeRoute()`); registration still lands on Profile structure.
  - `is_verified` + the admin **Verify** action are kept as a non-gating "checked by Fama" badge (no data
    dropped); the admin Publish button no longer waits for it on talents.
  - The one-time e-mail (`ProfileStepsCompleted`, guarded by `steps_completed_at`) now says "You're Live" and
    fires the first time the Go Live steps are done AND the profile is Live.
  - Migration `2026_11_04_000100` stamps `steps_completed_at` on every already-Live talent (no surprise
    e-mails) and publishes Draft/Created talents whose Go Live steps were already saved.
- **Consequences:** The `created/draft` + unverified moderation queues are a "worth a look" list, not an
  approval funnel. Discovery (`TalentSearch`) still lists every published talent; restricting it to
  `isListed()` is a one-line follow-up for when `features.discover` is switched on. The editor's steps follow
  SAVED data only (`GET /talent/profile/state`), and the save bar warns before a save that would take the
  profile out of Live.
- **Open:** the prototype shows a Private profile's link locked; the app keeps the ADR-AB "no link while
  Private" rule until stakeholders say otherwise.

## ADR-AD — Synced to the prototype as of 1 Nov 2026 (shell side bar, project page edited in place, year tag)
- **Status:** Accepted (2026-11-04, co-founder prototype at fama-ui.vercel.app; stakeholder asked for an identical UI).
- **Context:** The prototype moved on after ADR-AB (12 Oct): 49 dated changes on 24 Oct, 25 on 30 Oct–1 Nov. The
  co-founder dates every change in a source comment, which is the changelog we sync from.
- **Decision:**
  - **Shell (30 Oct–1 Nov):** a signed-in talent gets a **side bar** on screens ≥1101px — no top bar; the page is a
    rounded panel inset by `--fx-gap`. Folded to an icon rail by default; an opened bar is remembered per browser
    (`localStorage['fama-side-folded']`, html classes set before paint in `<x-fama.layout>`). Account menu, a
    **Create** menu (New project → `talent.projects.new`, New post → `/feed?new=post`, which opens the composer;
    `?new=photo` focuses the media drop), Feed · Notifications (hover popover after 120ms) · Activity, *Your work*
    (Projects · Credits), *Your profile* (Edit profile · View profile). ≤1100px keeps the top bar, links ordered by
    use: Feed · Projects · Edit profile · Credits · Activity; the phone menu opens over the page and carries the
    account. Visitors get **Join**. Notifications for both bars live in ONE Alpine store (`famaNotifs`).
  - **Label:** "Profile structure" reads **"Edit profile"** in navigation (the page title stays Profile structure).
  - **Year tag (supersedes ADR-AA's "date never displayed"):** the prototype shows a year tag on project
    pictures and its editor's Date field "sorts your projects, and shows as the year tag". `App\Support\ProjectTitle`
    is the ONE home: a year typed into the title ("Name — 2026") wins, else the recorded `projects.year`. The
    full date is still never shown.
  - **Project page** is an editorial case study (`project-page.css`); the **editor is the project page itself**
    (`project-editor.css`) — WYSIWYG blocks, the bar docks at the top of the panel on wide screens and replaces
    the site header on narrow ones. Create-then-autosave, Results, credits and co-owner rules are unchanged.
  - **Public profile:** hero = identity + the featured project's cover (fits one screen); profile-wide sections
    always render AFTER the skill tabs (`meta.universal_position` and its editor control are retired — the
    endpoint stays); private profiles show a not-live page (still a 404, names nobody); GSAP 3.12.5 motion.
  - **Activity opens on Saved; Notifications** are cards with one action per kind and All/Unread/Mentions counts.
  - **Toast** stays while hovered/focused (6s otherwise); Alt+Z presses Undo.
- **Not ported (no backend):** free-form project blocks (chapters, quotes, captions, before/after, tagged
  looks, embeds), repost, LinkedIn-style experience, per-skill practice fields, hiding single credits/recognitions,
  NDA clients, project likes. The prototype's fake data (featured.js stock, FAMA_PROFILE) is never shipped.
- **Sync method:** mirror the site, extract each page's `<style>` into `public/fama-ui/css/pages/<page>.css`
  verbatim (app tweaks in a marked `/* app overrides */` block at the bottom), copy shared sheets verbatim, and
  list dated comments newer than the last sync to find what moved.

## ADR-AE — Synced to the prototype as of 13 Nov 2026 (portfolio first, shared projects as equals, comment replies)
- **Status:** Accepted (2026-11-17; client update report "FAMA-update-2026-11-13-b.pdf", items 15–18, plus the
  prototype's other 12–13 Nov dated changes).
- **Decision:**
  - **15 — shared projects:** everyone on a project (owner, confirmed on-platform credits, off-platform names) is
    listed as an equal: "By A and B" with all avatars on the cover, one "Made by" band (name + role) at the end;
    the owner-first Credits list is folded into it. Pending credits still appear nowhere (ADR-AA).
  - **16 — no hiring yet:** "Work with", "Open for work" (project page), the phone follow bar and the hiring form
    are removed. Visitors keep Share + Follow (the prototype shows Like; project likes have no backend).
  - **17 — portfolio first:** side bar groups Your work → Your profile → Community; top bar Projects · Edit profile ·
    Credits · Feed · Activity; a done profile lands on **Projects** (`ProfileCompletionService::homeRoute`) —
    supersedes ADR-AC's "Feed once done".
  - **18 — replies in the feed:** Reply under every inline comment, box pre-filled with @username + Cancel,
    replies threaded on a thin line (one level).
  - **Smaller (12–13 Nov):** folded rail icons-only with tooltips; one action per project card (Delete/Leave stay
    in the editor's Settings); post media before text; no skill reordering — "Make primary" moves a skill to the
    front (no rule change: primary = position 0); Go-Live tracker as two labelled groups, no Index milestone;
    solid status pills; point of view in the profile hero; lavender owner strip; new projects open with Photos.
- **Open:** where Delete / Leave project should live long-term; the notifications filter row (item 19, awaiting
  clarification).

## ADR-AF — The skills catalog is the prototype's 41 skills
- **Status:** Accepted (2026-11-17; stakeholder asked that every skill in the prototype exist, with its data).
- **Decision:** `database/data/skill-catalog.php` holds the 41 skills and their specialities exactly as fama-ui
  `assets/js/skills.js` lists them (names, order; 195 specialities). `App\Actions\Catalog\SyncSkillCatalog` is the
  one writer — seeders on a fresh DB, migration `2026_11_17_000100` on an existing one (a no-op on an empty DB).
  - The nine existing rows are renamed IN PLACE (slugs kept: "Graphic design" → "Brand & graphic design",
    "Retouching & post" → "Retouching"); 32 skills are new (slug = Str::slug(name)).
  - **"Hair & makeup" splits** into Makeup (the old row; slug `hair-makeup` → `makeup` because the meaning changed)
    and Hair (new). Every talent who held it also gets Hair; the old "Hair styling" speciality moves under Hair,
    retired, so their claim still renders in the right tab.
  - Specialities the catalog drops (e.g. Casting under Creative direction — now its own skill; Colour grading /
    Video editing / Motion graphics under Retouching — now skills) are retired, not deleted (ADR-Y).
  - Categories: model = on camera / on mic (Modelling, Acting, Voice, Presenting & hosting, Dance & movement,
    Content creation); crew = on set with kit; creative = studio and post. `projects` and `showreel` blocks are now
    eligible for `model` (the prototype gives every skill a projects tab).
  - Every picker/filter lists skills alphabetically (`TalentType::alphabetical()`), as the prototype does.
- **Open:** the Arabic names/specialities are a first pass (the prototype has no Arabic for them); the prototype's
  per-skill "About your practice" fields (fields.js: 27 fields across 30 skills — height, measurements, dialects,
  kit, licences…) are NOT ported yet; the prototype's audio and writing-sample sections have no block yet; the
  32 new skills use the fallback icon.

## ADR-AG — "About your practice": per-skill custom fields
- **Status:** Accepted (2026-11-17; port of the prototype's assets/js/fields.js).
- **Decision:** 27 fields over 31 skills (the prototype's comment says 30; its map has 31). `App\Support\PracticeFields`
  is THE home (definitions, skill map, `clean()`, public `facts()`); the editor receives the definitions as JSON,
  so nothing is defined twice. Values live ONCE per profile in `talents.practice` (JSON, keyed by field id), saved
  with the Profile structure Save bar (`PUT /talent/profile/practice`, `PracticeService`). Two fields are views of
  existing data: **digitals** (the Digitals content, dated by the newest photo; the field links to its uploader)
  and **software** (synced with the Software list — options picked/un-picked here are added/removed, hand-listed
  software is untouched). Public: "About the practice" after the work in each skill tab; Comfort and coverage
  only for the owner and signed-in brands; digitals stay their own block; software is skipped when the Software
  block shows.
- **Comp Card superseded:** its numbers were copied into empty practice fields (migration 2026_11_17_000300) and
  the block stays silent once the practice holds height/measurements/sizes (one height on the page). Hair/eye
  colour remain on the comp card row only.
- **Not ported:** uploading the drone certificate file (the number, registration and expiry are kept).

## ADR-AH — A Private profile's link shows LOCKED (supersedes "no link while Private")
- **Status:** Accepted (2026-11-17; stakeholder: match the current prototype).
- **Decision:** as the prototype (9 Oct 2026): on Profile structure the link pill shows dashed with a lock and
  "Locked"; pressing it says "Finish Go Live first…" and scrolls to the steps. On the owner's preview of a private
  profile, Share is greyed (aria-disabled) and explains on press. The not-live page for visitors is unchanged.

## ADR-AI — Hide one credit or recognition from your own profile
- **Status:** Accepted (2026-11-17; prototype credits.html).
- **Decision:** `project_credits.hidden_at` / `recognitions.hidden_at` — the named talent's choice only (403 for
  anyone else; a credit must be accepted first, 422). A hidden credit leaves the collaborator's portfolio
  (`Talent::creditedProjects` excludes it) but stays on the project page; a hidden recognition leaves the profile
  (`Recognition::isShown()` = approved AND not hidden — THE public test). Hide/Show buttons with Undo on the Credits
  page (`PATCH /talent/credits/{credit}/hidden`, `PATCH /talent/recognitions/{recognition}/hidden`).

## ADR-AJ — Projects take likes
- **Status:** Accepted (2026-11-17; prototype project.html "♡ Like" in the cover and the Made-by band).
- **Decision:** project likes are the same polymorphic `likes` rows as posts/comments (likeable 'project'),
  counted in `projects.likes_count` by CounterService (reconciled nightly). `POST|DELETE /projects/{project}/like`
  (require.actor:like, feed-likes throttle; 404 unless the owner's profile is published). A visitor's like is
  captured and replayed after login (PendingIntent resolves 'project'). The project page's Follow buttons are
  replaced by Like (`famaProjectLike`). No notification for a project like yet (no notification type).

## ADR-AK — Experience as LinkedIn-style roles
- **Status:** Accepted (2026-11-17; prototype profile.js FAMA_EXP + Profile structure "Experience").
- **Decision:** `brand_collabs` stays THE table, gaining role columns (role_title, employment_type, location,
  location_type, is_current, start/end month+year, highlights, skill_ids); old rows read their project as the title
  and their year as the start. `App\Support\Experience` holds the rules (option lists, ranges + durations,
  newest-first grouping by company) and `resources/js/ui/experience.js` mirrors them for the editor — keep both in
  step. Roles are part of the Profile structure draft (Add/Edit role dialog; `PUT /talent/profile/experience`
  replaces the list via `ExperienceService`). The public `brand_collabs` block draws the grouped roles.
- **Amended 2026-11-30 (owner):** a role is asked and shown as FOUR things only — Company · Position · Duration
  (From/To month+year or "I currently work here") · Experience (the `highlights` column, one point per line).
  Employment type, location, location type and skills are no longer in the dialog or drawn anywhere; their columns
  and any stored values stay (the dialog clones the role, so saving never wipes them). Re-enable = restore the fields.

## ADR-AL — Prototype features deliberately NOT built
- **Audio / writing-sample sections:** the prototype keeps them only as dormant data ("a skill's tab is its
  projects, nothing else", 3 Oct 2026) — building them would diverge from it. Likewise the 32 skills added with the
  catalog start with a Projects-only tab.

## ADR-AM — Reposts ("Share to your feed")
- **Status:** Accepted (2026-11-17; prototype posts.js shareMenu/repostDialog).
- **Decision:** `posts.post_type = 'repost'` + `posts.reposted_post_id` (nullOnDelete). `RepostPost` is the one write
  path: your words are optional (mentions/links parse as for any post); reposting a repost shares its ORIGINAL.
  `POST /posts/{post}/repost` (+ /api/v1 mirror): talents only (PostPolicy::create), original must be viewable.
  The card shows your words, then a compact `.rp` card of the original (author, @handle, age, text or project title
  clamped, media count) linking to it; a gone or unpublished original reads "This post is no longer available."
  The Share menu offers "Share to your feed" to signed-in viewers only; ONE shared dialog (`famaRepostDialog`,
  feed/partials/dialogs) and the new post is prepended on the feed. Every post-card eager load includes
  `repostOf.author.media`, `repostOf.media`, `repostOf.project.media` (keep it that way — no N+1).

## ADR-AN — Free-form project blocks (the prototype's WYSIWYG project editor)
- **Status:** Accepted (2026-11-17; prototype project-editor.js + project.html, 24 Oct – 13 Nov 2026).
- **Context:** A project was a fixed set of fields (summary · photos · story · results · credits). The prototype edits a
  project as a page of free-form blocks and lays the page out from them (chapters, the scrolling "Cases" gallery,
  picture-beside-text spreads, tagged looks, before/after, video, social posts).
- **Decision:** `projects.blocks` (JSON, ordered) holds the story; `App\Support\ProjectBlocks` is THE home of the
  shapes, limits, validation rules, legacy conversion and text projections. Types: text · heading · quote · image ·
  gallery (≤ 24) · beforeafter · look (≤ 8 pieces, x/y %) · video (YouTube / Vimeo only) · embed (Instagram / TikTok /
  Behance / YouTube) · results · credits. Pictures are ids in the project's own `media` collection — never URLs — so a
  tampered payload cannot show another project's file (422). Results rows stay on `projects.results` and credits on
  `project_credits`; their blocks only mark WHERE (one of each).
  - `summary` / `body` are DERIVED by TalentProjectService from the blocks (summary = the lead, else the first
    paragraph; body = the rest, inside the shared sanitiser's allowlist) so cards, the feed's project spread and the
    API keep reading them. An API writer that still sends summary/body without blocks keeps working.
  - The `media` collection's order follows first appearance in the story (lead image = what the story opens with). A
    picture no block shows is marked `detached_at` (hidden from every reader) and deleted after 24 h — a save never
    destroys a file outright, so the editor's Undo can put it back.
  - Uploads: the editor sends `place=0` and places pictures itself (`meta.added` returns the new ids); any other
    caller's uploads join the story's last Photos block.
  - Layout: `App\Support\ProjectStory` ports project.html `render()` — no heading = the SHORT page (lead beside the
    facts, one picture grid); with headings = chapters; heading (+ one line) + 4 photos = Cases; image then text =
    spread; photos by count (1 wide · 2 pair · 3 wide + pair · 4+ Cases); consecutive posts = one row; Credits never
    render in the story (the "Made by" band shows them). Drawn by `public/partials/project-story`.
  - `projects.client_confidential` = the prototype's "Keep the client confidential": the page says "Confidential
    client", hides the link, and a look's details never name the client.
  - Migration 2026_11_17_000800 converts every existing project in place (opening line → photos → the story's
    paragraphs, bold one-liners as chapters → Results → Credits). Rows with `blocks = NULL` (factories, fresh seeds)
    read through `Project::storyBlocks()`'s legacy fallback.
- **Not ported (prototype-only):** the localStorage draft-vs-published split (a Fama project autosaves live after its
  first Publish, as before); Cmd+Z project-level undo (block deletes have toast Undo; typing keeps the browser's own).
  Video length tags (the prototype's sample data). Social-post cards show the platform and handle; a picture needs a
  link-preview fetch we do not run on save.
- **Delete / Leave (stakeholder question, 2026-11-17):** the prototype removed them from the projects list (12 Nov) and
  put them nowhere else, so they stay in the editor's Settings.
- **Discovery limited to `isListed()`:** left for when `features.discover` turns on (owner, 2026-11-17).

## ADR-AO — SEO: sitemap, robots, llms.txt, page metadata, structured data
- **Status:** Accepted (2026-11-19).
- **Decision:**
  - `config/seo.php` holds the switch `seo.indexable` (env `SEO_INDEXABLE`, default ON only when `APP_ENV=production`
    — a staging copy never competes with the real site) and an ALLOWLIST of indexable route names (home, feed,
    profiles, projects, posts, login/register, discovery/brand pages while their feature is on). Every other page is
    noindex, so a new signed-in page can never leak into search. `?preview` / `?visitor` variants are noindex too.
  - `App\Support\Seo` = one page's metadata (title, description ≤160, canonical on the default locale — Arabic copy is
    paused, so /ar points home — share picture, OG type, robots, JSON-LD). `<x-fama.layout :seo>` prints it via
    `partials/seo` (description, canonical, robots, Open Graph, Twitter card, ld+json); pages without one still get
    defaults. `App\Http\Middleware\RobotsTag` (web group) sends `X-Robots-Tag: noindex, nofollow` on the same rule,
    covering the Tailwind layouts, JSON and PDFs.
  - Pages: public profile = ProfilePage + Person (skills, city/country, social links, worldview/bio), noindex while
    private; project = CreativeWork (the whole team as creators, client as sourceOrganization unless confidential,
    skills + specialities as keywords, year); post = SocialMediaPosting; feed = Organization + WebSite.
  - Crawler files at the site root, outside the locale group: `/robots.txt` (dynamic — the static file was removed;
    disallows signed-in areas, points at the sitemap; `Disallow: /` when not indexable), `/sitemap.xml` (an index) →
    `/sitemaps/pages.xml`, `/sitemaps/profiles-{n}.xml`, `/sitemaps/projects-{n}.xml` (`SitemapService`: public
    profiles = `is_published`, projects of public profiles; 5,000 URLs per file; cached 60 min), and `/llms.txt`
    (`LlmsTxtService`, llmstxt.org Markdown: what Fama is, how pages are built, the skills, the 100 most recently
    updated public profiles).
- **Consequences:** a profile going private leaves the sitemap within the cache window (60 min) and is noindex at once.
  Social share previews of profiles and projects now show the featured project / project cover.
- **Amendment (2026-12-05) — Arabic, cache refresh, robots, Google Analytics (owner-confirmed):**
  - **Arabic is indexed (REVERSES "Arabic copy is paused, so /ar points home").** Every page is canonical to ITSELF
    in its own locale (`/ar/x` → `/ar/x`); indexable pages print `<link rel="alternate" hreflang>` for en / ar /
    x-default, and the sitemap lists every page in BOTH locales with the same set (`Seo::localeUrls()` — the one
    home; string-built because mcamara registers /ar routes only for an /ar request). Some /ar UI strings are still
    English while Arabic copy is paused; that is accepted.
  - **Login and register leave search:** removed from `seo.indexable_routes` and the sitemap, disallowed in robots.txt.
  - **Sitemap content:** pages = feed + privacy policy (+ discovery while on). lastmod: profile = newer of
    `published_at` and its latest public project's `updated_at` (NOT `talents.updated_at`, which every profile view
    bumps via `increment('view_count')`); project = `updated_at`; feed = newest published post; privacy = its date
    (`App\Support\PrivacyPolicy::UPDATED`, the one home).
  - **Cache refresh is event-driven:** `App\Support\SeoCache` keeps every sitemap file + llms.txt under one version
    token; `App\Observers\SitemapObserver` (`#[ObservedBy]` on Talent + Project, `ShouldHandleEventsAfterCommit` —
    flushing inside an open transaction would let another request re-cache the old rows) retires it when a talent's
    `is_published` / `status` / `slug` or a project's `visibility` / `talent_id` changes, on create-as-listed, delete
    and restore. NOT on any update — a profile view fires `updated`. The quiet `is_published` projection in
    `SyncStateProjections` also flushes via `DB::afterCommit`. The file counts are cached with the files. The
    60-minute expiry stays as the backstop (seeders under WithoutModelEvents, query-builder writes, content edits).
  - **robots.txt:** `seo.robots_disallow` (admin, talent, brand, api, docs, dashboard, profile, notifications,
    `/auth/`, `/search/`, `/mentions/`, `/links/`; each also under /ar) + `/*?*preview=` and `/*?*visitor=` (any
    parameter position). One-page rules end in `$` so a username that only STARTS with the word (`/profiler-sam`) is
    never blocked — the earlier bare `Disallow: /profile`, `/dashboard`, `/docs` did block those. AI crawlers
    (`seo.ai_crawlers`: GPTBot, ClaudeBot, PerplexityBot, Google-Extended, …) get a named group with the same rules (a
    crawler obeys only its most specific group).
  - **Note (2026-12-06, review): auth pages are NOT in robots.txt.** Login, register, password and verify pages
    stay crawlable and keep their noindex (meta + X-Robots-Tag): a crawler has to fetch a page to see its noindex,
    and a robots-blocked URL can still be indexed from links. llms.txt keeps its "Join Fama" link.
  - **Reserved usernames (2026-12-06, review):** `config/usernames.php` lists every first URL segment the site uses
    (all routes, every robots folder rule, the locale codes `en`/`ar`, the crawler files and public/ folders).
    `App\Support\ReservedUsernames` (case-insensitive) — `UpdateCoreProfileRequest` refuses them (`not_in` + the
    same check for other casings) and Talent's auto-slug hook replaces a reserved slug with a generated one. A test
    fails when a new route's first segment is missing from the list. Existing talents are NOT renamed — check
    production with (one line):
    `App\Models\Talent::withTrashed()->whereIn(DB::raw('LOWER(slug)'), App\Support\ReservedUsernames::all())->get(['id','slug','display_name','is_published','deleted_at'])`
    `Seo::localeUrls($url, $from)` strips only the prefix of the locale the URL is IN, so a legacy username like
    `en` is never mistaken for a locale.
  - **Google Analytics 4** (`App\Support\Analytics` = THE switch): on only in production with
    `services.google_analytics.id` (env `GOOGLE_ANALYTICS_ID`) and only on PUBLIC pages — `Seo::isPublicRoute()`, the
    indexing allowlist (so never auth pages, talent.*, notifications.*, admin, `?preview`/`?visitor`), never for
    signed-in staff or in embedded previews (`?embed`, `?staff_preview`), and never on a page that asked for noindex
    (`Seo::isNoindex()` — the not-live page, an owner viewing their own private profile, draft and link-only projects,
    ANY project whose home owner isn't Live — `is_published`, the profile page's own test — so an owner or co-owner
    opening work of a private profile is never counted, staff preview): what search must not see, GA does not count. `<x-fama.layout>` computes
    `Analytics::enabled($seo)` ONCE and passes it to the head script, the banner and the footer link, so the three
    can never disagree. Consent Mode v2 defaults analytics/ad
    storage, ad user data and ad personalisation to denied; gtag.js is loaded ONLY after "Accept" (basic consent mode
    — nothing reaches Google before consent, not even cookieless pings); ads signals stay denied always. Sent: page
    views with `page_location` = origin + path (never the query) and `page_referrer` cut to an ORIGIN (this site's
    origin for an internal referrer, the referring site's origin for an external one, protocol + `//` + host for a
    non-special scheme such as `android-app://com.google.android.gm/`, the explicit placeholder `(not set)` when a
    referrer can't be reduced, nothing when there is none — gtag never falls back to the raw `document.referrer`, and a
    token in a referring URL can never reach Google). Both are applied with `gtag('set', …)` BEFORE `config`, so every
    later hit on the page (Enhanced Measurement after the feed rewrites its query with replaceState) reuses them; no
    feed code changes the path in place, so no history listener exists plus the property's Enhanced Measurement — scrolls,
    outbound clicks, file downloads and video engagement (site search, form interactions and history-change page
    views OFF). No user ID, no name/email, Google signals off, no custom events. The property settings the Privacy
    Policy relies on are the README's **"Google Analytics property checklist"**. The banner (`<x-fama.cookie-consent>`,
    first in `<body>`, z-index 25 — below FABs, bars, toasts and dialogs, and `.fab` is lifted above it while it shows;
    focus returns after a choice, or goes to the page start on a first visit;
    `public/fama-ui/js/consent.js`, choice in localStorage) and the footer "Cookie settings" link exist only where
    GA runs — no analytics, nothing to consent to. Decline removes `_ga*` cookies. No CSP exists in the app or
    .htaccess; one added later (Cloudflare/nginx) must allow `www.googletagmanager.com`, `*.google-analytics.com`,
    `*.analytics.google.com`. Privacy Policy §6/§7 describe it (EN+AR; §6 says only the referring site's domain is
    sent). Defence in depth (2026-12-06): `Referrer-Policy: no-referrer` (middleware alias `no-referrer`, listed FIRST in each route's
    middleware so even a `signed` 403 for an expired/tampered link carries it;
    `App\Http\Middleware\NoReferrer`) on the forgot/reset password routes and on the email-verification routes
    (default + talent), whose URLs carry tokens; the site-wide policy is unchanged.

## ADR-AP — Edit profile has no Sections panel (2026-11-23)
- **Status:** Accepted (owner request, 2026-11-23).
- **Decision:** Remove the Edit profile "Sections" card and its behaviour entirely. Talents no longer reorder
  blocks, move them between skill tabs, or show/hide skill-tab sections. The talent-side endpoints
  `PATCH /talent/profile/blocks/reorder` and `PATCH /talent/profile/blocks/{block}/move` and the service methods
  `ProfileBlockService::reorder` / `moveBlock` are deleted. Supersedes the "blocks can move between scopes" part
  of ADR-Q (point 3) and its `…/move` endpoint.
- **Kept:** `PATCH /talent/profile/blocks/{block}/visibility` — used by the Willing to explore / Experience
  "Show on profile" switches on Edit profile and the Recognitions switch on Credits. Existing hidden blocks stay
  hidden; existing orders/scopes are unchanged.
- **Consequences:** a profile shows its sections in the seeded order (`SeedBlocksForSkill`). Restoring reorder/move
  later means re-adding the endpoints + service methods (see git history) and a UI.

## ADR-AQ — Profile states: Draft → Private → Live (2026-11-23)
- **Status:** Accepted (owner request, 2026-11-23). Supersedes ADR-AC's "a profile goes Live by itself".
- **Decision:** The talent sees three states. **Draft** (`created`/`draft`) — Go Live steps not all saved.
  **Private** (`unpublished`) — steps saved, only the talent sees it; reached BY ITSELF when the steps are
  saved (`SyncGoLiveState`), or by making a Live profile private (talent or admin). **Live** — the talent
  pressed Go Live. The talent switches Private ⇄ Live both ways (`PATCH /talent/profile/publish`); a Draft
  can't do either (422). Breaking a Go Live step on Private or Live → Draft (edge-triggered, as before).
  Suspended / archived remain Fama's holds.
- **Home:** `ProfileCompletionService::stage()` maps status → draft/private/live; never re-derive it.
- **Consequences:** new transitions draft⇄unpublished; the one-time "you're Live" e-mail fires on the
  actual Go Live; Creatives Index listing still requires Live. The admin Unpublish lands on the same
  Private state the talent can leave by pressing Go Live (as it already could before).

## ADR-AR — Guided onboarding for complete portfolios (2026-11-25)
- **Status:** Accepted (owner request, 2026-11-25: "redesign the steps card as part of an onboarding optimized
  for complete portfolios"). Owner choices: a dedicated flow + slim bar; the Go Live rule (ADR-AC/AQ) unchanged;
  designed in-house on the fama-ui system.
- **Decision:** The ten profile steps are regrouped into five onboarding screens at `/talent/welcome/{step?}`
  in portfolio order — You · What you do · Your story · Your work · Go Live (owner order 2026-11-25: the
  work comes right before Go Live). Projects get their own screen and the most emphasis (goal of three). The flow owns NO writes: it uses the existing endpoints and reads ticks
  from SAVED data. The Profile page keeps only a slim bar (meter + one next action into the flow).
- **Home:** `ProfileCompletionService::ONBOARDING` / `ONBOARDING_ESSENTIAL` / `onboardingStep()` /
  `needsOnboarding()`. Change the grouping there, never in the view or JS.
- **Landing:** onboarding is the talent home (registration, login, `/`) while an essential step — the three
  Go Live steps or something to show — is missing; then Profile; Projects once every step is done.
- **Consequences:** Go Live stays three steps (a project is pushed, not required). Experience (`brands`) has no
  onboarding editor — the Go Live screen links to Profile#brands. "Finish later" goes to Profile; the next
  sign-in brings them back while essentials are missing. AR copy for the new strings is pending (Arabic paused).

## ADR-AS — Talent email verification + Google linking rules (2026-11-30)
- **Status:** Accepted (owner, 2026-11-30).
- **Context:** Google Sign-In matched existing talents by email, but talents' emails were never verified, so
  whoever registered an address first owned it. The first version cleared the password of an unverified
  account on link; the owner rejected that (it locks the real owner out of a working login).
- **Decision — verification:** `Talent` implements `MustVerifyEmail`. Registration queues a signed, expiring
  link to the TALENT route (`VerifyTalentEmail`, current locale). An unverified talent can sign in, use the
  account and do the onboarding, but **cannot go Live** (`TalentProfileService::publish` 422 + a resend
  banner). **Profiles already Live stay Live** — nobody is unpublished. A successful password reset proves the
  inbox and sets `email_verified_at`. Google-created talents are verified at creation (no mail). Talents
  can't change their email, so there is no re-verification path.
- **Decision — the link proves the inbox, the session proves the password owner (re-review #1):** the link
  only verifies in a browser SIGNED IN as that talent. Signed out → the login page (in the link's `locale`),
  then back to the link after a successful login (`url.intended`, honoured ONLY for this link), which then
  verifies. A bare click verifies nothing (mail scanners, or someone holding only the inbox). Signed in as a
  different talent → refused (403 page), nothing verified. Links last 24 h (`auth.verification.expire` =
  1440). Resend: 1 a minute + 5 a day per talent+email (named limiter `talent-verification-resend`); POST
  `/register` is limited to 5 an hour per IP (`register`). Both mails are queued (`afterCommit`) and log a
  final failure to the `auth` channel (`failed()`).
- **Decision — Google linking (`AccountCreationService::resolveGoogleTalent`):** match `google_id` first.
  Link by email ONLY when Google says the email is verified AND it is Google-managed (`@gmail.com`,
  `@googlemail.com` or an `hd` Workspace claim) AND the Fama account is verified AND it has no other `google_id`. Otherwise refuse with a
  message (unverified account → "log in with email and password, verify, then use Google"; non-Google
  address → "log in with your email and password"; other Google account → say so). The password is **never**
  changed or cleared. The FIRST time Google is linked to an existing talent that has a password, the remember
  token is rotated and the owner gets `GoogleConnectedNotice` ("If you didn't set this account's password,
  reset it now" + a Forgot-password link, in the login page's language). A double-callback race is settled
  INSIDE the service (the unique-index violation is caught in the transaction, the winner re-read, refused
  if it was deleted) — no false ERROR log. New-account creation is unchanged.
- **Sessions (re-review #2/#3/#6):** ONE mechanism, `EnsureTalentSessionIsCurrent`, in the whole `web` group
  (feed, posts, comments, likes, follows, bookmarks, reports, notifications, recognise, profile preview/embed,
  `/talent/*`) — Laravel's AuthenticateSession logic pinned to the TALENT guard; it replaced the old
  /talent-only `auth.session`. The session holds `password_hash_talent`, STORED on every talent Login
  (`ResetTalentSessionPasswordHash`), so a session that never opened a talent page is still tied to its
  password, and switching accounts in one browser replaces the hash. On a mismatch: logout + invalidated
  session, 401 for JSON/Ajax, login redirect otherwise. Admin and brand sessions are never checked.
  **Changing an existing password** rotates the remember token and ends the talent's other sessions on their
  next request; the current one stays (its remember cookie is re-issued). **Setting a FIRST password on a
  Google-only account** also rotates the remember token, but does **not** end other sessions — they were
  proven by Google and carry no password hash to compare (a null password is skipped).
- **Admin override (re-review #7, intended):** an admin's moderation Publish can make an UNVERIFIED talent
  Live — the verified-email gate is the talent-side `publish()` only. A previously-Live profile that went
  Private needs a verified email to go Live again FROM THE TALENT SIDE.
- **Not changed (re-review #10, #12):** admin-created talents get the verification email too (intended).
- **Accepted (third-pass review #3, #4, #5), no code change:**
  - **#3:** a password RESET that sets the FIRST password on a Google-only account does not end that
    talent's other (Google-proven) sessions — same as Set password on Edit profile (null password = skipped).
  - **#4:** sessions from before this deploy that never stored `password_hash_talent` can survive the first
    password reset after it (the middleware stores the hash on their next request instead). One-off.
  - **#5:** a stale talent session invalidates the WHOLE browser session, so an admin or brand signed in on the
    same browser is signed out too. Rare (staff only), and the safe direction.
- **Client IP (third-pass #2):** `$request->ip()` is the visitor behind Cloudflare — `X-Forwarded-For` is trusted
  only from Cloudflare's ranges (`config/cloudflare.php`), so the register/login/resend limiters key on the
  person, not the edge server. `register` counts only SUCCESSFUL sign-ups (third-pass #6).
- **Origin locked to Cloudflare (fourth-pass #3, deploy rule):** the trust in Cloudflare's `X-Forwarded-For` holds only
  if the origin accepts 80/443 from Cloudflare's ranges alone (firewall, e.g. Hetzner Cloud Firewall) — otherwise a
  request sent through another Cloudflare account to the origin IP could carry a forged client IP. See README.
- **Consequences:** a talent who registered with a mistyped/foreign address can't go Live until fixed by
  support. Existing unverified talents see the banner; their Live status is untouched.

## ADR-AT — Project visibility: draft · link only · public (2026-11-30)
- **Status:** Accepted (owner request: "save projects as drafts or even shareable by link only").
- **Context:** creating a project published it — no way to save unfinished work or share it privately.
- **Decision:** `projects.visibility` = `draft | link | public` (existing rows `public`).
  - **draft:** owners (creator + accepted co-owners) only; the page 404s for everyone else. A draft needs only a
    name and a skill (no picture). It is never featured, counted, listed or shared, and **asks nobody**: on-platform
    credits added to a draft are stored pending without a notification and are hidden from the collaborator's Credits
    page; they are asked when the project leaves draft (`ProjectCreditService::notifyPendingFor`). Accepting a
    credit on a draft is refused (422).
  - **link:** anyone with the URL opens it (noindex); it is NOT on the profile, in counts, featurable, shareable to
    the feed, or in the sitemap. Needs the same picture check as publishing.
  - **public:** today's behaviour.
  - A **private profile** keeps every project private to its owners, whatever the project's visibility (a link-only
    project on a private profile is a 404 for visitors). Owners can open their own project page in every state.
  - A project-share post whose project is no longer public reads as the frozen snapshot with no link (ADR-F2).
- **Where:** `Project` (constants + isListed/isShared/isViewableBy/scopeListed — the one home),
  `TalentProjectService::setVisibility` (the one writer; featured ensure + completion), `PATCH
  /talent/projects/{project}/visibility`. Editor: "Save draft" beside Publish on a new project; Settings → "Who can
  see it" (Draft · Link only · Public) + Copy link; the bar's pill shows the state; project cards tag Draft / Link only.
- **Consequences:** autosave never changes visibility. Going public → draft re-resolves the featured project. A
  pending credit taken through draft → shared twice is asked again (no notified-at column; acceptable).

## ADR-AU — Find a talent from the nav (2026-12-04)
- **Status:** Accepted (owner request: "search about talent in the side bar by username or profile link or all the
  things we can find him by").
- **Context:** the only way to reach another talent was the feed or a link someone shared; Discovery is off in V1
  (`features.discover`) and only filters, it doesn't look anyone up.
- **Decision:** one **Search** entry in the side bar (and a round search button in the top bar ≤1100px, plus
  ⌘K / Ctrl+K and "/") opens ONE dialog that looks talents up as you type. One box accepts every way you can name
  someone:
  - a **Fama link** — any host, with or without scheme, locale (`/ar/…`) or a project path (`/{slug}/work/{id}`
    finds the project's owner) → that exact username;
  - **@handle** → that username or a social handle;
  - a **social link** (Instagram, TikTok, Behance, LinkedIn, X, YouTube, Vimeo, Facebook, Pinterest, Dribbble,
    Snapchat) → whoever listed that handle on that platform; with no exact hit it falls back to the handle as a
    word (people reuse handles) and the row says which account matched;
  - **words** — EVERY word must match one of: username, display name, social handle, skill (EN/AR name or slug),
    speciality (EN/AR), city/country, headline (EN/AR). Dots, dashes, underscores and spaces are the same character
    ("dr.webster" finds Dr. Webster). Words without a letter or digit are dropped (`%`, `_`).
- **Only public profiles** (`is_published`, i.e. Live) are ever found — Draft, Private, Suspended and deleted
  accounts never appear, the same rule as the public profile page. Signed-in talents only (`auth:talent`,
  60/min `talent-lookup` limiter); guests and the public nav get nothing.
- **Ranking:** one SQL score (exact username 100 ≫ username prefix 60 ≫ name-word prefix 55 ≫ social-handle prefix
  40 ≫ skill 30 ≫ contains/speciality 25 ≫ place 20 ≫ headline 10; a multi-word phrase that starts the name +60),
  then verified, then most viewed. 8 rows, each with a "matched by" tag when the name alone doesn't explain it.
- **Where:** `App\Support\TalentLookupTerm` (parsing — pure), `App\Queries\TalentLookup` (THE who-and-in-what-order;
  eager-loaded, fixed query count), `TalentLookupController` → `GET /search/talents?q=` (`talents.lookup`),
  `TalentLookupResource`; UI `components/fama/partials/talent-search` + `famaTalentSearch`
  (`resources/js/ui/search.js`) + `public/fama-ui/css/search.css` (linked only for signed-in talents).
- **Consequences:** a new profile field that people should be findable by goes into `TalentLookup::conditions()`
  (+ `reason()`), nowhere else. When `features.discover` returns, the lookup stays the quick "jump to a person"
  tool and Discovery stays the browse-and-filter one. LIKE '%…%' scans are fine at today's size; past a few
  thousand public talents move words to a FULLTEXT index (noted in docs/performance.md).

## ADR-AV — Profile visit statistics for admins (2026-12-04)
- **Status:** Accepted (owner request: per-talent statistics in the admin — how many visited, how many through the
  Fama website vs their own link, the source (Facebook …) and the visitors' countries).
- **Context:** only a daily view counter existed (`talent_profile_views`) — no source, no country.
- **Decision:** record one row per public-profile visit in `talent_profile_visits`, classified at request time by
  `App\Support\VisitSource` (THE classifier):
  - **channel** — *Inside Fama* (the referrer is a Fama page; the page decides the source: feed, search, a profile, a
    project, a post, notifications, dashboard), *Direct link* (no referrer: typed, bookmarked, pasted from a chat or
    an app that strips it), *Other sites & apps* (any other referrer);
  - **source** — strongest signal first: our `?via=search` tag (added by the nav search, stripped from the address
    bar), `utm_source`, the Referer (web hosts incl. country Google domains and webmail; `android-app://` packages),
    then the in-app browser's user agent (Instagram/Facebook/TikTok often send no referrer) → else `direct`;
  - **country** — Cloudflare's `CF-IPCountry` (config `analytics.country_header`), no IP lookup; **device** from UA.
- **Privacy:** no IP address, no name and no cookie stored. `visitor_hash` = sha256(app key + date + IP + UA), so a
  visitor is only recognisable within one day — "unique visitors" are unique per day. Bots, crawlers and link-preview
  fetchers (facebookexternalhit, WhatsApp, Twitterbot …), the owner and staff previews are never recorded. Rows are
  deleted after 730 days. The Privacy Policy (EN + AR, section 4) says exactly this.
- **Admin UI:** the moderation talent drawer gets a **Statistics** section (range 7d · 30d · 90d · 1y · All): visits,
  unique visitors, all-time views, a visits chart, How they arrived (three channels), Sources, Referring websites,
  Countries (flags), Devices, and "tracked since". `GET /admin/moderation/talents/{talent}/stats` (moderate-content) →
  `TalentVisitStatsService` (one grouped query per breakdown — fixed query count).
- **Dashboard (amended 2026-12-05, owner request):** the admin dashboard has a **Profile visits** section with the
  same panel for EVERY talent together (+ "Most visited talents", top 10) and a talent picker (searches the moderation
  talents list by name, @username or email) or a click on a Most-visited row to check ONE talent there.
  `GET /admin/dashboard/visits?range=&talent=` (moderate-content) → `TalentVisitStatsService::platform()` /
  `forTalent()`. Platform-wide "unique visitors" = distinct (talent, one-day fingerprint): one person reading two
  profiles counts twice. The panel partial is shared (`admin/moderation/partials/talent-stats`, `wide` for the page).
- **Consequences:** history before 2026-12-04 has no source/country (the all-time counter still shows it). A new
  traffic source = one line in `VisitSource::HOSTS` (+ `LABELS`). Listener failures never break the profile page
  (logged to `analytics`). If the site ever stops running behind Cloudflare, point `ANALYTICS_COUNTRY_HEADER` at the
  new CDN's geo header or countries read "Unknown".

