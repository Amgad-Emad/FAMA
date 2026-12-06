# Conventions

> How we write Fama code. Kept in sync with the code; update in place.

## Controllers & services
- Controllers are **thin**: validate via a Form Request, build a DTO, call a service, return a
  `Response`. No queries or business logic in controllers.
- Business logic lives in `App\Services\*` (extend `App\Services\Service`). Multi-write operations run
  through `runInTransaction()` so they're atomic and get failure logging for free.
- Discrete operations are `App\Actions\*` invokable classes implementing
  `App\Actions\Contracts\Action`; services orchestrate them.

## The JSON envelope (web Ajax + API)
Every controller action returns the same shape:

```json
{ "success": true, "data": {}, "message": null, "errors": null, "meta": null }
```

Use the macros (registered in `AppServiceProvider`):
- `response()->success($data, $message, $meta, $status)`
- `response()->error($message, $errors, $status, $data, $meta)`
- `response()->paginated($paginator, ...)` — items become `data`, pagination goes to `meta.pagination`.

Validation/authentication exceptions are rendered into this envelope automatically for JSON/Ajax
requests (`bootstrap/app.php`). `resources/js/http.js` parses it and throws `ApiError` with the field
error bag.

## Failure-logging convention
Catch → log to the **dedicated channel** with context → rethrow (or return an error envelope):

```php
try {
    return DB::transaction(fn () => /* ... */);
} catch (\Throwable $e) {
    Log::channel('contracts')->error($e->getMessage(), ['contract_id' => $id, 'exception' => $e]);
    throw $e;
}
```

`Service::runInTransaction($cb, $context, $channel)` encapsulates exactly this. Channels: `app`
(default), `auth`, `contracts`, `media`. Sign-in failures and refusals (Google callback) log to `auth`, and so do the
queued auth mails' final failures (`VerifyTalentEmail::failed()`, `GoogleConnectedNotice::failed()`).

## Transactions
Any operation that writes to more than one table/row is wrapped in a transaction (via
`Service::runInTransaction()` or `DB::transaction()`).

## Mail
- Transport is env-only (`config/mail.php`, ZeptoMail SMTP in production); never hardcode addresses.
- Every Mailable sets its identity through a **sender profile**: `MailSender::envelope($subject, '<profile>')`
  (Notifications: `MailSender::apply($message, '<profile>')` in `toMail()`). Profiles live in
  `config/mail.php` `senders`. Do NOT add a global `mail.reply_to` — Laravel appends it to a message's own
  Reply-To instead of replacing it.
- Mailables `implements ShouldQueue` and call `$this->afterCommit()` in the constructor; tests assert with
  `Mail::assertQueued`. `App\Mail\TestMail` is the one deliberate sync exception (`mail:test` diagnostics).
- **Design:** every email renders inside `<x-email.layout>` (title/eyebrow/preheader/footnote props) with
  `<x-email.button>`, `<x-email.callout>`, `<x-email.panel>` — never hand-roll an email shell. Brand hexes +
  font stacks live ONLY in `App\Mail\EmailTheme` (emails can't read CSS tokens); `vendor/mail/html/themes/
  fama.css` mirrors them for markdown mail. Framework notifications (password reset) reach the same shell via
  the published `resources/views/vendor/mail/html/*` overrides (`config('mail.markdown.paths')` must list that
  dir). Email rules: tables + inline styles, physical sides from `EmailTheme::start()/end()` (RTL-aware), PNG
  logo `public/images/email/fama-logo.png` (no SVG in Gmail/Outlook), `border-collapse:separate` on any table
  carrying a radius, never `align` on a button's own table (it floats). Dark mode = `.fm-*` classes in the
  layout's `<style>` (Apple Mail/iOS). New copy → add the key to `lang/ar.json`. The admin review-delete
  composer's live preview hand-mirrors `emails/review-removed` — keep them in step.

## Models
- `preventLazyLoading` and `preventSilentlyDiscardingAttributes` are on in non-production — **eager
  load** relations (`with(...)`) and only mass-assign declared attributes.
- Lists are **always eager-loaded and always paginated**.

## Media (spatie/laravel-medialibrary)
- All **uploaded** files go through media collections + conversions. Thumbnails are **conversions**,
  never manual `*_url`/`thumbnail_url` columns; those columns (for uploads) become accessors that
  resolve from the media library.
- **External** links/embeds (YouTube/Vimeo, social, brand-collab, press) stay as plain URL columns.
- See `docs/decisions.md` and `docs/specs/schema-master.md` (implementation note).

**Media collections (Phase 1A).** Each `HasMedia` model registers single-file collections + a `thumb`
conversion; the dropped `*_url` columns are replaced by accessors that resolve from these collections
(null when empty):

| Model | Collection(s) → accessor |
|---|---|
| `Talent` | `avatar` → `avatar_url` *(the `hero`/cover collection + `hero_image_url` were removed with the IG-style header — ADR-O)* |
| `PortfolioItem` | `gallery` → `media_url` / `thumbnail_url` (embed items use `embed_url`) |
| `Digital` | `digital` → `media_url` / `thumbnail_url` |
| `BrandCollab` | `logo` → `brand_logo_url` |
| `Review` | `avatar` → `reviewer_avatar_url` |
| `Showreel` | `thumbnail` → `thumbnail_url` (video stays `video_url`) |
| `Project` | `cover` → `cover_image_url` |
| `SoftwareStack` | `icon` → `icon_url` |

Accessors call `loadMissing('media')` so they are safe under `preventLazyLoading`; controllers should
still eager-load `media` on lists.

## Translatable attributes (spatie/laravel-translatable)
Fama is bilingual (en/ar). Policy:
- **Translate** free-text, human-facing copy that a user would reasonably localise: e.g. `headline`,
  `bio`, block `title`, project `title`/`summary`/`body`, project
  `title`/`description`, contract-flow step `name`/`instructions`.
- **Do NOT translate:** identifiers, slugs, enums, emails, numbers, dates, URLs, foreign keys, or
  machine keys (`block_types.key`, `contract_flow_steps.key`).
- Storage: translatable columns are `JSON`, declared via `use HasTranslations;` +
  `public array $translatable = ['headline', 'bio', ...];`. Read/write resolve to the active locale;
  use `->getTranslation($attr, $locale)` / `->setTranslation(...)` for explicit locales.
- Validation: validate the submitted locale's value; keep the other locale untouched on partial edits.
- Fallback: missing translations fall back to `APP_FALLBACK_LOCALE` (en).

**Current translatable attributes.** These columns are JSON per-locale:

| Model | Translatable attributes |
|---|---|
| `Talent` | `headline`, `bio` |
| `TalentType` | `name`, `description` |
| `BlockType` | `name`, `description` |
| `ProfileBlock` | `title` |
| `Project` | `title`, `role`, `summary`, `body` |
| `LookType` | `name` |
| `Showreel` | `title` |
| `BrandCollab` | `project_title` |
| `PortfolioItem` | `caption` |
| `Equipment` | `notes` |
| `Brand` (Phase 2A) | `description` |
| `Project` (Phase 2A) | `description` |
| `BrandProjectMedia` (Phase 2A) | `caption` |

**Deliberately NOT translatable:** identifiers/slugs/enums/keys; proper nouns (`brand_name`,
`client_name`, `software_name`, equipment `brand`/`model`/`name`); `Review.body` (external text kept
in its original language); the Pricing rate (`rate_unit`/`rate_amount`/`rate_currency`) — numbers/enum/
ISO code, ADR-N.

**UI relabels (copy only, columns unchanged):** the public `slug` is shown as **"Username"** in the
talent UI + validation messages (`UpdateCoreProfileRequest::attributes()`); "Professions" is shown as
**"Skills"** everywhere (the `talent_types` table is unchanged — ADR-N).

**Skill naming — disciplines, not people (ADR-S; catalog expanded by ADR-Y):** the **nine** seeded
skills are named for the **discipline/activity** — Photography, Cinematography, Direction, Modelling,
Styling, Hair & makeup, Creative direction, Graphic design, Retouching & post (slugs `photography` /
`cinematography` / `direction` / `modeling` / `styling` / `hair-makeup` / `creative-direction` /
`graphic-design` / `retouching-post`). The `category` **enum stays** `model | crew | creative` (it gates
blocks) — only its **display labels** are Modelling / Crew / Creative, and a single-chip category group
whose label would duplicate its lone chip (Modelling) **suppresses the redundant header**. Renaming kept
the `talent_types` IDs, so every FK is intact; the ADR-S rename broke old `?skill=` deep links once
(accepted pre-launch, no redirects) — which is exactly why ADR-Y's "Modeling" → "Modelling" pass changed
the **display name only** and left the slug alone.

**A project is six things (ADR-AA):** client · description · media · collaborators · skills &
specialities · date.
- **CLIENT is hidden when empty.** No "personal project" placeholder, no empty label — the absence says
  it. Check `filled()`, never render a bare label.
- **DATE is recorded, NOT displayed.** `projects.occurred_on` orders work by recency and answers "shot
  recently"; it must never appear on a public page, because a date in the corner is how a strong project
  from three years ago gets discounted. **`year` is a DERIVED PROJECTION** of it and is deliberately NOT
  fillable — only the `occurred_on` mutator writes it. A projection anything can write is not a
  projection (that is exactly how the demo seeder came to disagree with the factory).
- **MEDIA: the order IS the edit.** The first frame is doing the most work, so it is chosen rather than
  defaulted. Uploads APPEND — a new file must never displace the lead.
- **COLLABORATORS: `person + skill + role`.** Skill = what they CAN do; role = what they did HERE.
  - **On-platform credits REQUIRE the tagged person's confirmation** and are invisible everywhere until
    accepted — public project page included. This is the whole safeguard: without it anyone could attach
    a name to work they did not do.
  - **Off-platform credits** (a typed name) are `listed` immediately: nobody to ask, nothing to claim,
    and they never leave the project.
  - **Declining and withdrawing are the SAME transition.** Being publicly associated with a project stays
    the collaborator's call at any point, not only in the first minute.
  - **Owning a project and being named on a credit are separate authorisation questions.** Owning never
    lets you answer for someone else (403); being credited never lets you edit someone else's block.
  - An accepted credit files the project under the **CREDIT's** skill, not the project's own.
  - **Accepting must ensure a `projects` block exists in the target scope** — several skills seed a
    gallery and no projects block, so otherwise the confirmation promise shows nothing. Any code path
    that writes `accepted` straight to the column (a seeder, a fixture) skips that and produces data
    where a confirmed credit renders nowhere: go through `ProjectCreditService::accept()`.
  - A credit may name a skill the collaborator does not hold (the OWNER picks it); those fall back to the
    universal region rather than vanishing into a tab that does not exist.

**The six portfolio sections (ADR-Z):** Now · About · Skills · Reviews · Recognitions · Willing to
explore. Sections that describe the *page* live in the header (Now, About); sections that are *content*
are blocks (Reviews, Recognitions, Willing to explore) — the spec was mapped ONTO the block system, not
in place of it.
- **Availability is INFORMATION, never a gate.** ADR-L's removal of availability *gating* still stands:
  `is_available` never blocks an enquiry and only narrows discovery when a brand asks for it.
- **`availability_changed_at` is stamped ONLY when availability actually flips.** Re-saving the same
  value must not refresh it — an undated toggle looks current forever. Never compare the incoming value
  against the model attribute by hand: on an unhydrated model that reads `null`, `(bool) null` is
  `false`, and flipping to "not available" silently saves nothing. Assign, then use `isDirty()`.
- **`will_travel` is a yes/no, never a list of cities.** Which city and on whose budget is the
  conversation the platform exists to start.
- **`worldview` is not a second bio.** Bio = background and track record; worldview = taste and point of
  view. The editor PROMPTS it with specific questions; an empty box next to Bio just gets a second bio.
- **Reviews vs recognitions — the difference is who writes them.** Review = BRAND → talent, after a
  booking completes here (so it cannot exist at launch). Recognition = TALENT → talent, invited, no
  booking (so it works from day one). Both use the same admin moderation queue and identical state
  machines; they must RENDER differently (recognitions have no stars, are quote-led, and lead with the
  relationship) or the page becomes one wall of praise and neither gets read. A peer vouches ONCE —
  re-submitting replaces the vouch and returns it to `pending`.
- **"Willing to explore" is structured, and its skill is deliberately unconstrained.** A direction may
  name a skill the talent does NOT hold — that is the point of the section. Only the speciality is
  checked (it must belong to the chosen skill). As free text it would read as a mood and be unfilterable.
- **Profile-level blocks are DATA:** `block_types.is_profile_default` flags blocks seeded ONCE at
  `talent_type_id = NULL` instead of once per skill tab. Never hardcode that list in a seeding action.
  Hand-rolled seeders must use `Database\Seeders\Concerns\SeedsProfileDefaultBlocks` — they read
  `default_blocks`, which only covers skill blocks, so they would otherwise miss these entirely.

**Specialities — the controlled second level (ADR-Y):** a skill nests into 4–7 **specialities** and the
tree stops there. The list is a **picker, never a text field**: an invented entry would not match on the
project side and the filter would silently stop working. Every entry answers one question — **what kind
of subject**; output format (campaign, editorial, lookbook, e-commerce) belongs to the project. `slug` is
unique **per skill, not globally** ("Fashion" lives under three skills, and that overlap is what lets one
search assemble a whole crew). `is_regional` marks the entries added for this market specifically
(Modest fashion, Arabic lettering). **Retiring is grandfathering, never a delete** — `is_active = false`
leaves every picker while existing claims keep rendering; the **slug is locked** once created. Enforcement
lives in exactly two places and must not be reimplemented: `SkillsService::setSpecialities()` (a talent's
picks belong to a skill they hold) and `TalentProjectService::assertSkillSpecialities()` (a project's
picks hang off one of its tagged skills).

## RTL / i18n in views
- Set direction from the locale (`<html dir>` in the layouts). Prefer **logical** Tailwind utilities
  (`ms-*`, `me-*`, `ps-*`, `pe-*`, `text-start`, `text-end`) over `left/right` so Arabic mirrors
  automatically. Use `rtl:` / `ltr:` variants only for genuinely direction-specific tweaks.
- Wrap user-facing strings in `__()` / translation files; never hardcode copy in Blade.
- Link to other locales with the `x-language-switcher` component.
- SEO / locales: never hand-build another locale's URL — use `App\Support\Seo::localeUrls()` (canonical, hreflang
  and the sitemap all read it). A new public page needs its route in `seo.indexable_routes` (else noindex) and, if
  it should be found, an entry in `SitemapService`. Anything that changes whether a profile/project is public must
  go through Eloquent so `SitemapObserver` refreshes the sitemap.
- Usernames: a new route whose first URL segment is a plain word must add that word to `config/usernames.php`
  (a test in SettingsContentTest fails otherwise) — or a talent could own that URL. Check with
  `ReservedUsernames::isReserved()`, never a hand-rolled list.
- Analytics: gate on `App\Support\Analytics::enabled($seo)` only — never print gtag or a consent banner elsewhere,
  and never pass a user id, name or email to GA. Compute it ONCE per page (as `<x-fama.layout>` does, `$analytics`)
  and pass it to `partials/analytics`, `<x-fama.cookie-consent :enabled>` and `<x-fama.footer :analytics>` — never
  re-ask in a child view. A page that calls `Seo::noindex()` gets no GA automatically. A new public layout must do
  the same. Never hand GA a raw referrer or a query string (consent.js cuts page_referrer to an origin and
  `gtag('set')`s it with page_location so later hits reuse them). A project page must stay noindex while its home
  owner isn't Live. List `no-referrer` FIRST in a route's middleware.
- Token-bearing URLs: a route whose URL carries a secret (reset token, signed verify link) gets the `no-referrer`
  middleware (`Referrer-Policy: no-referrer`). Don't change the policy site-wide.

## Naming
- Tables/columns: snake_case, plural tables (per `docs/specs/schema-master.md`).
- Classes: `SomethingService`, `SomethingAction`, `SomethingData`, `SomethingPolicy`,
  `SomethingResource`.
- Routes: dashed URLs, dotted names, guard-prefixed (`admin.`, `brand.`, `talent.`).

## Testing (Pest)
- Feature tests for every route/flow; unit tests for services/actions/support.
- Assert the envelope shape for JSON endpoints. Tests run on **MySQL** against a dedicated `fama_test`
  database (`phpunit.xml`) with `RefreshDatabase`, so they exercise the same engine as dev/prod and
  never touch the dev `fama` data. Create it once: `mysql -u root -e "CREATE DATABASE IF NOT EXISTS fama_test"`.
- Definition of Done: tests green, fail-logs + transactions verified, docs updated, no git.

## QA checklist — talent slice (manual)

Run against the seeded demo (`php artisan migrate:fresh --seed`; talent `talent-demo@fama.test`,
brand `brand-demo@fama.test`, password `password`; slug `demo-talent`). Every dashboard interaction is
Ajax — **no full page reload** should occur except
logout. Toggle theme + locale on each page and confirm both render.

**Public pages** (no login)
- [ ] `/{slug}` profile — **Instagram-style header (ADR-O), no cover image**: circular avatar
      (initials fallback), display_name + **@username**, primary skill / headline secondary line,
      stats row **Projects · Views · Rating** (Rating hidden when no approved reviews), bio, optional
      external link, and the **Pricing rate** chip ("From EGP 5,000 / day", hidden when
      unset). **The header no longer shows skill chips** (the tab bar is the navigation). Message +
      Leave-a-review CTAs work. **Two regions (ADR-R):** identity + universal/meta + the **universal
      profile-level blocks**, then **skill tabs**.
- [ ] `/{slug}` **skill tab bar** — reads as **primary navigation**: a **sticky** (under the site header),
      horizontally-scrollable **pill/segmented** bar separated from the identity region by a divider, each
      tab showing the skill **icon**, name, and a **count badge**. The **active** tab is **filled** (accent
      + contrasting label + weight), inactive tabs legible with hover + **focus-visible ring**. Primary tab
      **active by default**; one tab per skill **with visible blocks** (block-less skill → no tab; single
      skill → **no tab bar**). Clicking a tab **lazy-loads** that skill's blocks (no reload, with a
      reduced-motion-aware fade) and updates the URL (`?skill=slug`, shareable + back-button); the panel
      shows the **active skill's name as a heading** and only that skill's blocks (a **different gallery per
      tab** + only that skill's **Projects**). `view_count` bumps once (not per tab switch). **Keyboard:**
      `Tab` reaches the active tab, **arrow / Home / End** move between tabs (RTL-aware, activation follows
      focus). **On mobile** the tabs scroll horizontally with **edge fades** and never wrap. **Scroll down,
      then confirm the bar stays pinned under the header.** Verify **dark + light + RTL**. (No availability
      badge — ADR-L.)
- [ ] `/{slug}/work/{project}` — one project expands (cover, client/role/year, summary, results, body).
      A foreign/unpublished project 404s.
- [ ] `/{slug}/review` — submit writes a **pending** review (shows in the talent's moderation queue).
- [ ] `/{slug}/enquire` — submit lands in `contract_enquiries` (always allowed — no availability gate).
- [ ] `/discover` — **skills-first**: the primary **Skills** control is a **sticky bar** (sticks under the
      header while results scroll) with a **Skills** heading, a **selected-count** badge, and an **"All"**
      reset chip **beside** the groups (**"All" is a neutral reset — NOT a default selection**: no filled state,
      disabled while nothing is chosen). Skills are **multi-select chips grouped by scope** (Modeling / Crew /
      Creative — the groups sit **side by side** as divider-separated columns on one line), each with
      its **icon** and real states — hover, **focus-visible ring**, and a filled-accent **selected** state with a
      **check** (`aria-pressed` toggle buttons in a labelled `role="group"`, keyboard-operable). A **result count**
      ("N talents") shows above the grid; an **active-filter summary row** lists removable chips ("Modeling ×",
      "Cairo ×") with **"Clear all"**. Selecting/removing narrows results (Ajax, no reload) with **skeleton loaders**;
      an **empty state** with "Clear filters" shows when nothing matches. Active filters **sync to the URL** — a
      filtered view is **shareable** and the **back button restores** it; **pagination holds** the filters. The
      demoted **secondary search** (`q`, by name) still filters live.
- [ ] `/discover` **Advanced filters modal** — a **wide** dialog (`sm:max-w-3xl`) with a title + subtitle, a
      **Skills** section, a divider, a **Location** section, and a **Skill-specific** section (scoped selects in a
      2-col grid) that shows a filter **only once its skill is selected** — **crew → Equipment**, **creative →
      Software**, **modeling → Looks**; with **no skill selected** it shows a hint ("Select a skill to reveal its
      filters."), and picking a skill reveals the filter that narrows it. The
      **"Advanced filters"** button (with an active-filter count)
      opens a dialog **teleported to `<body>`** that **always opens centred in the viewport** — **scroll down first,
      then open, and confirm it appears in front of you (not at the page top)**. Body scroll is **locked** (position
      preserved on close). Closes on **×, backdrop click, and ESC**; **focus is trapped** and returns to the trigger.
      The modal is a **staging** area: changes edit a **draft** and
      **nothing applies to the results until "Apply filters"** — verify that toggling a skill / typing a city in
      the modal does **not** change the grid until Apply; ×/backdrop/ESC **discards**; "Clear filters" resets the
      draft without applying. On small screens it's a **bottom sheet** whose **body scrolls**
      (not the page). Verify **dark/light + RTL** (modal, scrim, and bottom sheet mirror) and
      **prefers-reduced-motion**. (No availability filter — ADR-L.)

**Talent dashboard** (`auth:talent`) — sidebar is **Home · Profile · Content · Reviews · Contracts**
- [ ] Home — status (draft/live), views, pending-reviews count, **active contracts with whose-turn**
      (awaiting_talent highlighted), quick links.
- [ ] Profile editor — the single profile surface:
      - Publish/unpublish toggle (moved from Account); publishing a no-display-name profile → 422.
      - **Profile image (avatar)** — Upload photo / Change photo / Remove (Ajax, no reload): the preview
        updates in place and falls back to initials when removed; a non-image or >5 MB file → 422 inline.
        (No hero/cover uploader — ADR-O; only the circular avatar.)
      - Core fields inline save; **Username** field (the `slug`); a taken username → "username" 422.
      - **Skills** section — add/remove/reorder, set primary; duplicate → 422; adding a skill seeds new blocks.
      - **Projects → the work** (ADR-AA) — open an existing project: upload several files, confirm they
        append in order, drag to change the lead (the first tile is badged "Lead"), remove one. The
        public project page renders them in that order.
      - **Projects → collaborators** (ADR-AA) — credit someone on Fama: it shows "Awaiting them" and
        appears on NEITHER the public project page NOR their profile. Sign in as them, open
        `/talent/credits`, confirm — it now appears on both, filed under the skill they were credited in.
        Decline (or withdraw a confirmed one) and it disappears from both again. Credit a plain name and
        it shows immediately with no confirmation step.
      - **Projects → date and client** (ADR-AA) — set a date; it never appears on the public page. Leave
        the client blank; no label or placeholder renders at all.
      - **Now** (ADR-Z) — the two toggles save on flip (no Save button); flipping availability updates
        the "Last changed" line, re-flipping it back updates it again, and saving an UNCHANGED value
        leaves it alone. The public profile shows "Taking work / Not taking work · as of …" and a
        "Will travel" chip only when travel is on.
      - **Point of view** (ADR-Z) — saves with the core details and renders on the public profile in its
        own accented block, separate from the bio.
      - **Links** (ADR-Z) — add/remove rows, save as one list; two rows on the same platform → 422 shown
        inline; saving an empty list clears them. They render as chips under the header.
      - **Willing to explore** (ADR-Z) — pick any skill (including ones you do NOT have), optionally a
        kind of work under it; the kind-of-work select follows the chosen skill. Duplicates and a 7th
        entry → 422. Renders as its own profile section.
      - **Recognitions** (ADR-Z) — a signed-in talent sees "Recognise" on a PEER's profile but not on
        their own; a guest hitting `/{slug}/recognise` lands on the talent login and returns after
        signing in. A submitted vouch is invisible until an admin approves it in
        `/admin/moderation?queue=recognitions`; re-submitting replaces it and returns it to pending.
      - **Specialities** (ADR-Y) — expanding a skill section shows its speciality pills; toggling one saves
        immediately (optimistic) and a rejected pick rolls the pill back. Picks under one skill must survive
        editing another. Removing the skill takes its picks with it. They appear on the public profile at the
        top of that skill's tab (server-rendered active tab **and** the lazy tab), and on `/discover` via
        `filter[speciality]`.
      - **Pricing rate** — set unit/amount/currency (all-or-nothing; partial → 422; blank clears); currency upper-cased.
      - Blocks — **organised by scope (ADR-Q)**: a Universal / profile-level section + one section per
        skill (primary first). Per scope: add from the scope-eligible picker, drag to reorder (persists,
        scoped), toggle visibility, remove, and **move** a block to another scope (only eligible targets
        shown). Adding a skill creates its tab + seeds its blocks; **removing a skill** confirms first,
        then deletes that tab's blocks while preserving content. Ineligible add/move → 422. (No hero/cover
        uploader — ADR-O.)
- [ ] Content editors (gallery/digitals/…) — upload image (appears in grid), add via fields,
      reorder, remove. Switch sections via the section buttons. A **`projects` block shows a signpost**
      to the Projects page, never a second editor (ADR-X); `/talent/content/projects` redirects there.
- [ ] **Projects** (`/talent/projects`) — the page owns projects (ADR-X):
      - With **no skills** on the profile the grid is replaced by an "Add a skill first" card and the
        New-project CTA is gone.
      - Skill filter bar (sticky, primary first) — All work · one pill per skill with a live count ·
        "No skill yet" only when leftovers exist. Counts match the filtered lists.
      - Composer modal — **Save stays disabled** until a title and ≥1 skill are set, and the footer says
        which is missing. The first skill picked is badged **Home**. Cover (**Optional** — a project saves
        with no cover and the card falls back to a tinted placeholder), title, client, role, year, link,
        rich Summary + full story, up to 6 result metrics. **No Arabic inputs in V1** (English-only editor,
        matching the profile editor's commented-out AR fields) — and saving must NOT blank a stored Arabic
        title.
      - Submitting with zero skills (or a skill you do not have) → **422** shown on the Skills section.
      - Closing a dirty composer asks to discard; Remove asks to confirm.
      - Drag cards to reorder — offered only on the unfiltered single-page list, and the order shows up
        on the public profile.
      - A project tagged with **two** skills appears in **both** tabs on the public profile; removing a
        skill re-homes its projects on the next tag and leaves single-tag ones un-scoped, never deleted.
- [ ] Reviews — approve/reject in the moderation queue; filter by status.
- [ ] No standalone **Professions** or **Account** tabs remain (folded into Profile).

**Contracts**
- [ ] Inbox — contracts listed with status + current step; `awaiting_talent` highlighted; status filter works;
      paginated.
- [ ] Contract room — **timeline-first layout**: header on top (reference/title/counterparty/status/amount +
      "← All contracts"); the **message timeline is the central, wide column** (messages + system_events
      interleaved, newest at bottom) with the composer; the **side panel** (narrower, right) holds the
      **current-step action panel** at the top then the **Phases stepper** below it. The action panel
      matches the current `step_type` (form/approval/upload/payment/contract/schedule/message/info) and is
      read-only when it's not the talent's turn. Sending a message and acting on a step both update the
      timeline + stepper via **Ajax with no reload**. On narrow screens the side panel stacks under the
      timeline. Verify **dark/light + RTL** (the whole layout mirrors).
- [ ] The seeded contracts cover three states: **awaiting_talent** (quote), **awaiting_brand** (approval),
      **completed** (full loop).

**Cross-cutting**
- [ ] Dark ⇄ light toggle persists across pages; RTL (`/ar`) mirrors layout and shows Arabic strings;
      EN switch returns to the default locale.
- [ ] Acting on another talent's resource → 403; acting out of turn on a contract → 422.
- [ ] No `LazyLoadingViolationException` on any page (preventLazyLoading is on outside production);
      every list is paginated + eager-loaded.

## QA checklist — brand slice (manual)

Run against the seeded demo (`php artisan migrate:fresh --seed`; brand `brand-demo@fama.test` /
`password`, slug `nomad-coffee`). Every dashboard interaction is Ajax — **no full page reload** except
logout. Toggle theme + locale on each page and confirm both render (all colours are tokens; layouts are
`dir`-aware — verified: no hardcoded colours in `resources/views/brand`, logical `start/end` props used).

**Public pages** (no login)
- [ ] `/brands/{slug}` — header (logo/cover, verified badge, location, description), **credibility**
      (completed projects / response rate / avg response), **only approved** talent reviews, **only
      public** non-cancelled projects, social handles + aesthetic moods. An unpublished brand 404s.
- [ ] `/brands/{slug}/projects/{project-slug}` — cover, description, budget/location/dates, **roles
      sought** (with quantities), gallery. A private project, a foreign-brand project, or one under an
      unpublished brand all 404.

**Onboarding** (`auth:brand`, incomplete brand)
- [ ] `/brand/dashboard` on an incomplete brand redirects into `/brand/onboarding`.
- [ ] Wizard — 6 steps persist step-by-step (identity → location → creative needs → aesthetic → budget →
      finish); finishing flips `is_complete` and lands on the dashboard with the first feed.

**Brand dashboard** (`auth:brand`, complete brand)
- [ ] Home — publish status, completed-projects / active-contracts / projects counts, **active contracts with
      whose-turn** (awaiting_brand highlighted), recent projects, discovery entry.
- [ ] Profile editor — core fields (inline save), logo/cover upload, aesthetic + mood tags, image gallery
      add/remove, social handles add/remove.
- [ ] Creative needs — talent types / project types / frequency / budget; saved inline (reshapes the feed).
- [ ] Projects — create (with roles + quantities); workspace: lifecycle buttons (open → start → complete
      / cancel — illegal transition 422), public toggle, add media, contracts under the project.
- [ ] Discovery — personalised feed, load-more pagination, **Save** and **Send brief** write signals.
- [ ] Reviews received — approved-only, read-only, three sub-ratings.
- [ ] Account — settings/slug, **publish toggle** (blocked with 422 until onboarding is complete).

**Contracts** (brand side of the shared engine)
- [ ] Inbox — contracts listed with status + current step; `awaiting_brand` highlighted; status filter;
      paginated.
- [ ] Contract room — stepper + action panel keyed by `step_type` (submit brief, accept/return quote, sign,
      pay); timeline + free messaging; read-only when it's not the brand's turn.
- [ ] The seeded demo has a contract under a project (`contracts.brand_project_id`) and two projects at different
      statuses (open + completed showcase).

**Cross-cutting**
- [ ] Dark ⇄ light toggle persists across pages; RTL (`/ar`) mirrors layout + shows Arabic strings.
- [ ] Acting on another brand's resource (contract/project) → 403; illegal project transition or premature
      publish → 422.
- [ ] No `LazyLoadingViolationException`; every list is paginated + eager-loaded (query counts stay flat
      as projects/images/talents grow — see `BrandHardeningTest`).

## QA checklist — auth & error pages (manual)

Auth (login, register, forgot/reset password, confirm password, verify email) and the owned error pages
(403/404/419/429/500/503) are on the **Fama design system** — token-only, dark/light + RTL, i18n.

- [ ] Public login: premium split-screen; the role control (native radios, Talent | Brand only) posts
      `role`; `?role=brand` pre-checks Brand (ADR-P); absent role defaults to talent; `role=admin` is
      rejected; remember-me + forgot-password intact; validation errors render inline (danger +
      `role="alert"`, inputs get `aria-invalid`).
- [ ] Register: premium split-screen whose showcase + name label adapt to the chosen type; account-type
      cards (Talent | Brand only) post `account_type`; a talent/brand self-register lands on the right
      dashboard in a draft/registered, unpublished state; email uniqueness is per-entity.
- [ ] Admin Accounts (`/admin/users`): the create form's account-type control provisions admin (with
      roles, listed) or brand/talent (via the shared service, appearing in moderation); every create is
      audited as `account.created`.
- [ ] Staff login: `/admin/login` renders its own enterprise split view (no role field, noindex);
      admin-area guests are redirected there (not to `/login`); a successful sign-in lands on the admin
      dashboard; an authed admin visiting it is bounced away.
- [ ] Every password field has the show/hide toggle (`<x-password-input>`) — announces via aria-pressed,
      sits at the inline-end in RTL, still submits as a normal password field with JS off.
- [ ] Theme toggle + locale switcher work on auth pages; `/ar` mirrors the card and shows Arabic copy.
- [ ] Force a 404 (bad URL) and a 503 (`artisan down`/`up`): the branded page renders with code, title,
      guidance, and "Back to home" (+ "Go to dashboard" when logged in). Error pages carry no Alpine —
      they must render degraded.

## QA checklist — admin slice (manual)

Run against the seeded demo (`php artisan migrate:fresh --seed`; admin `admin-demo@fama.test` /
`password`, super-admin). Every interaction is Ajax — **no full page reload** except logout. Toggle theme + locale on
each page (all colours are tokens; the layout is `dir`-aware — verified: no hardcoded colours in
`resources/views/admin`, logical props used). **Every mutation is activity-logged with the admin as
causer** (see `AdminHardeningTest`); **page access is gated per capability** (`can:` middleware → 403).

**Reachability & access control**
- [ ] EVERY admin page is reachable from the dashboard: a grouped sidebar link AND a home card/quick link
      for Dashboard, the four moderation queues (Talent profiles / Brands / Brand reviews / Global review
      queue via `?queue=`), Projects oversight, Contracts, Contract flows, Skills templates, Block
      catalog, Activity log, Settings, Admins. The active item is marked (`aria-current`), including the
      matching moderation queue.
- [ ] Links are permission-gated: the nav + cards only show what the admin's role can open; a moderator
      sees moderation/projects/contracts only and can't reach `/admin/flows`, `/admin/blocks`,
      `/admin/settings`, or `/admin/users` (403). A super-admin reaches everything. (See
      `AdminNavigationTest` — hrefs are built via `route()`, so a dead link fails the suite.)

**Contract-flow builder** (`manage-flows`)
- [ ] Create a flow (draft), add steps, **drag to reorder** (persists), edit/remove a step, set
      actor/step_type/required/skippable. Activate → status `active`; Set default (unique per scope);
      Archive → `archived` + default cleared. Editing a flow does **not** change in-flight contracts.

**Skills templates** (`manage-flows`) — preselection + order ONLY (ADR-T)
- [ ] Each skill offers exactly its catalog-eligible blocks; add/remove and **drag to reorder** the
      preselection; a preselected block that lost eligibility is flagged "no longer eligible" and can be
      removed but not re-added. Add a skill — it appears and seeds new talents of that type (existing
      profiles untouched).

**Block catalog** (`manage-blocks`) — existence + eligibility (ADR-T)
- [ ] Create a block type (translatable name, availability universal / by category / by skill with its
      gates, content source, default layout, repeatable, settings schema — malformed JSON rejected).
- [ ] Edit: on an in-use type, `key` + `content source` are locked (inputs disabled; server 422s);
      switching availability re-syncs the gates.
- [ ] Deactivate an in-use type → grandfathered: existing profiles keep rendering it, the talent picker
      stops offering it, the row shows the grandfathering note.

**Moderation queues** (`moderate-content`)
- [ ] Talents — suspend / unpublish / soft-delete / restore. Reviews — approve/reject, **batch** select +
      approve/reject. Brands — verify (one-way) / suspend / delete. Brand reviews — approve/reject.
      Projects — filter by status; the admin always sees the budget (tagged **private** when
      `budget_is_public` is off); make private / cancel. **Global review queue** ("All reviews") — both
      kinds tagged, approve/reject in place routes per kind. Each action clears from the queue + writes
      an audit entry.
- [ ] **Detail drawers** — every queue row's **View** opens an end-side drawer with the full record
      (talent bio/skills/counts, brand credibility, complete review bodies + sub-ratings, project budget
      tagged private) and the same kind-aware actions; ESC/backdrop closes; acting closes the drawer and
      reloads the list; RTL mirrors the drawer to the start side.

**Contract console** (`intervene-contracts`)
- [ ] Filter by status AND by current step key; open a contract; **override** a stuck step (advances), **advance as admin** on an
      admin step, **nudge** (system event), **cancel**. Timeline updates live; each is audited.

**Activity log** (`manage-settings`)
- [ ] Searchable by text + log name; rows show subject + causer + action.

**Settings / Admins**
- [ ] Save default currency / default contract flow / feature flags (`manage-settings`).
- [ ] Create an admin, assign a role, remove one (`manage-users`); cannot remove your own account (422).

**Dashboard home**
- [ ] Moderation counts (pending talent profiles / talent reviews / brand reviews / unverified brands)
      link their queues with "All clear." empty states; contracts card shows active + whose-turn;
      projects card shows open/in-progress/completed; recent activity lists causer + links the log.

**Cross-cutting**
- [ ] Dark ⇄ light toggle persists; RTL (`/ar`) mirrors layout + shows Arabic strings.
- [ ] Lists show pulsing skeletons while loading and envelope-driven pagination when multi-page; statuses
      use the shared semantic pill tones (`$pill` — success/warn/danger); no `text-ok`/`bg-ok` classes
      (those tokens don't exist — use `success`/`success-weak`).
- [ ] EVERY delete / remove / cancel opens the confirmation modal first (`$confirm`), names the specific
      item, and only runs on confirm; dismiss (Cancel / ESC / backdrop) changes nothing. Works in RTL and
      dark/light.
- [ ] A powerless admin gets **403** on every gated page/action; a service failure rolls back + fail-logs
      to the `admin` channel. No `LazyLoadingViolationException`; lists paginated + eager-loaded (flat
      query counts — see `AdminHardeningTest`).
