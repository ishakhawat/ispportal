# Code conventions

How code in this repository is written. Short on purpose: if a rule is missing, follow
what the surrounding code already does.

## General

- Smallest complete change. No options, settings or abstractions nobody asked for.
- **Never duplicate.** Markup used twice becomes a component; logic used twice becomes
  an Action, composable, enum method or model scope.
- Names say what things are (`SuspendCustomer`, `StatusBadge`), not how they work.
- Changes to money, permissions, staff or routers are written with
  `AuditLog::record(AuditAction::…)`; add a case to `AuditAction` for each new kind.
- Comments explain _why_, never _what_. A known limit gets
  `// shortcut: <the limit>, <when to upgrade>`.

## PHP / Laravel

- **Enums** (`app/Enums`) for every fixed list: roles, areas, access levels, customer
  and invoice statuses, payment methods. Enums carry their own `label()` and, where it
  is shown in the UI, `tone()` for the badge colour. Never compare raw strings.
- **Actions** (`app/Actions/<Area>/VerbNoun.php`): one public `handle()` method, used by
  controllers, jobs and commands alike.
- **Controllers** stay thin: authorise (Policy) → validate (Form Request) → Action →
  `Inertia::render()` or redirect.
- **Dependencies** in controllers: shared by several actions → constructor injection;
  needed by one action → method injection. `app()` only where neither works: the class is
  chosen while the code runs (`Gateways`, `Drivers`), or in tests.
- **Form Requests** validate every input; models are filled only from `validated()`.
- **Money** is stored as integer paisa (`unsignedBigInteger`), never float. Convert
  typed amounts with `App\Support\Money` (`toMinor`, `toDecimal`, `format`); rates are
  basis points (7.5% = 750).
- **Settings** are read with `App\Support\Settings::get(SettingGroup::X)`; add a new
  setting as a key in `SettingGroup::defaults()`, never as a column or env value.
- **Secrets** (gateway keys, router credentials, PPPoE passwords) use the `encrypted`
  cast and are never sent to the browser: send `is_set` flags instead, and treat a blank
  field on save as "keep the saved value". The one exception is a router's setup commands:
  fetched when opened, `no-store`, only for staff who manage the network, and logged.
- Interfaces only where two real implementations exist (router drivers, payment
  gateways).
- Pint formats PHP; Larastan must pass.

## Vue / TypeScript

- `<script setup lang="ts">`, typed props with `defineProps<{…}>()`.
- UI primitives come from shadcn-vue (`resources/js/components/ui`, built on reka-ui).
  Add new ones with `pnpm dlx shadcn-vue@latest add <name>`; do not hand-edit them.
  `ui/dialog` is the exception, changed by hand: keep our version. Every popup is
  `DialogHeader`, `DialogBody`, `DialogFooter`, and only the body scrolls.
  After adding, check `package.json` and the imports: the CLI once added an unrelated
  npm package (`cn`) instead of importing `cn` from `@/lib/utils`.
- Shared app components live in `resources/js/components`; page-only pieces stay in the
  page until a second page needs them.
- Every date is picked with `DateField` (label, box and our `Calendar`), never `type="date"`;
  every time with `TimeField` (a box to type in and our `Clock`), never `type="time"`.
- Routes come from Wayfinder (`@/routes`, `@/actions`), never hard-coded URLs.
- Icons from `@lucide/vue`, `aria-hidden` when next to text.
- Text on customer pages (`/portal`, `/pay`) goes through `t('English text')` from
  `@/lib/i18n`, or `__()` in PHP, with its Bangla in `lang/bn/customer.php`; `BanglaTest` fails
  when one is missing. Text that is saved (bill lines, activity log) is plain English.

## Styling and theme

- **All colours, fonts and radius live in `resources/css/app.css`** as CSS variables,
  with a light set in `:root` and a dark set in `.dark`. Components use the Tailwind
  names (`bg-primary`, `text-muted-foreground`, `bg-success/10`), never hex values.
- Brand: primary teal, orange accent (charts and highlights only, never white text on
  it), navy sidebar. Status tones: `success`, `warning`, `info`, `destructive`.
- Fonts: Inter (body), Space Grotesk (headings, `font-display`), Noto Sans Bengali as
  the Bangla fallback. Self-hosted by the Vite font plugin.
- Text on a coloured background must reach 4.5:1 contrast in both themes.

## Responsive and accessible

- Mobile first: design for 390 px, then `md:` (768) and `lg:` (1024+).
- Lists of records use `ListTable`: on phones each row becomes a small block with its
  status on the first line. Only number tables (reports) scroll sideways in their card.
- Every control reachable by keyboard, visible focus ring, labels on all inputs,
  `aria-current` on the active menu item, touch targets at least 44 px on phones.
- Never use colour alone to show state: badges carry text, charts carry labels.

## Tests

- Pest. One feature test file per Action or controller.
- Every branch that touches money, permissions, security or a router has a test.
