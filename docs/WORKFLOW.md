# ISP Portal: build workflow

The complete, ordered plan for building the ISP management system. Every feature is a
**slice** that works end to end (database → server → screen → test) before the next one
starts. A slice is done only when every item in its **Done when** list is true.

Read [CONVENTIONS.md](CONVENTIONS.md) before writing code. The approved screen designs
are on the design canvas (admin portal, customer portal, plan, code plan, gap review).

---

## 0. Ground rules

- **Smallest complete change.** Build what the slice needs, nothing "for later".
- **Reuse first:** our own code → Laravel → PHP / browser built-ins → installed package →
  new code. No package for a few lines.
- **Never cut:** validation at every trust boundary, security, accessibility, tests for
  money / security / router logic.
- **The repository is public.** Never commit `.env`, keys, router passwords, customer
  data or real IP blocks. Real values live only in the server's `.env` and in encrypted
  database columns.
- **One way to do each thing.** One Action class per business operation; controllers,
  jobs and console commands all call the same Action.

## 1. Environment

| Tool                     | Local (Herd)                                    | Production                                                 |
| ------------------------ | ----------------------------------------------- | ---------------------------------------------------------- |
| PHP                      | 8.4 (Herd)                                      | 8.4+ (8.6 when the host offers it)                         |
| Laravel                  | 13                                              | 13                                                         |
| Database                 | MySQL 8.0                                       | MySQL 8.4 LTS or 9.7 LTS                                   |
| Cache / queue / sessions | `database` driver                               | Valkey (Redis-compatible)                                  |
| Node                     | 22 (pnpm)                                       | build only, not needed at runtime                          |
| Web server               | Herd (`http://ispportal.test`)                  | FrankenPHP (Octane worker mode only if load tests need it) |
| RADIUS                   | FreeRADIUS 3.2 in a VM or container for the lab | FreeRADIUS 3.2, two servers                                |
| Routers                  | MikroTik CHR v6 and v7 in the lab               | Production BRAS routers                                    |

### Daily commands

```bash
composer dev          # PHP server, queue worker, logs and Vite together
composer test         # PHP lint check + Pest
composer lint         # Pint (PHP format)
pnpm run check:fix    # JS/TS/Vue lint + format
pnpm run types:check  # vue-tsc
vendor/bin/phpstan    # Larastan
pnpm run build        # production assets
```

## 2. Definition of done (every change)

1. Code follows CONVENTIONS.md: no duplicated markup or logic; shared parts are
   components, Actions, enums or composables.
2. `composer lint`, `pnpm run check:fix`, `pnpm run types:check`, `vendor/bin/phpstan`
   and `composer test` all pass. Formatting changes are in the same commit.
3. New behaviour has a Pest test; money, security, permissions and router code have a
   test for each branch.
4. Screens checked at 390 px (phone), 768 px (tablet) and 1440 px (desktop), in light
   **and** dark mode, and with the keyboard only.
5. No secrets, real customer data or production IPs in the diff.
6. Pull request reviewed by a second developer before merging into `main`.

## 3. Architecture

One Laravel application (modular monolith) with two front-ends that share one design
system:

- **Admin console** (`/admin/...`): staff, sidebar layout, role and region permissions.
- **Customer portal** (`/portal/...`): customers, web and phone layouts, Bangla and English.
- **Phone app** (Flutter, Stage 3) uses the same API as the customer portal.

Background work runs on Laravel queues (Horizon in production) and the scheduler.
FreeRADIUS reads our `rad*` tables; routers are controlled through drivers.

```
app/
  Actions/<Area>/          one class per business operation
  Enums/                   fixed lists (roles, statuses, areas, payment methods)
  Http/Controllers/Admin/  thin: authorise → validate → Action → Inertia page
  Http/Controllers/Portal/ customer side
  Http/Requests/           all validation
  Models/                  Eloquent models, casts, relations, scopes
  Policies/                who may do what
  Network/                 RouterDriver interface, RestDriver (v7), ApiDriver (v6)
  Payments/                Gateway interface, Bkash, Nagad, SslCommerz
  Jobs/                    queued router commands and gateway checks
resources/js/
  components/ui/           shadcn-vue (reka-ui) primitives, added with the CLI, not edited
  components/              our shared components (PageHeader, StatCard, StatusBadge…)
  layouts/                 AdminLayout, PortalLayout, AuthLayout
  pages/admin/…            one page per admin screen
  pages/portal/…           one page per customer screen
resources/css/app.css      the only place colours, fonts, radius and dark mode are set
resources/views/vendor/mail    email layout; its theme css repeats a few app.css colours (emails cannot read variables)
```

## 4. Data model (Stage 1)

| Table                                             | Key columns                                                                                                                                                                                                                                                                            | Notes                                                                                                                      |
| ------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| `regions`                                         | name, code                                                                                                                                                                                                                                                                             | Dhaka, Chattogram…                                                                                                         |
| `pops`                                            | region_id, name (unique per region), code (2–6 letters, unique)                                                                                                                                                                                                                        | points of presence; customer IDs start with the code; latitude/longitude for the live map                                  |
| `roles`                                           | name, permissions (json: area → level), scope, is_locked                                                                                                                                                                                                                               | Owner role is locked                                                                                                       |
| `users` (staff)                                   | role_id, region_id, 2FA columns, last_active_at                                                                                                                                                                                                                                        | Fortify                                                                                                                    |
| `settings`                                        | group (unique), values (encrypted json)                                                                                                                                                                                                                                                | one row per settings screen; read via `Settings`                                                                           |
| `payment_methods`                                 | gateway (unique), enabled, mode, credentials (encrypted)                                                                                                                                                                                                                               |                                                                                                                            |
| `packages` / `package_region`                     | name, type, status, download/upload/burst kbps, burst seconds, night boost (start, end, speed, nights), price, reseller price, fair use GB, after-limit, self_upgrade · regions offered in                                                                                             | kbps and paisa (integers); no rows in `package_region` = every region                                                      |
| `customers`                                       | code (POP-10000+id), name, phone, email, password (hashed), address, region_id (copied from the POP), pop_id, package_id, reseller_id, status, connection_type, pppoe_username, pppoe_password (encrypted), mac_address, nid (encrypted), nid_front/nid_back/photo, kyc_verified_at/by | one connection = one login; KYC images are encrypted files on the private disk. latitude/longitude saved by the technician |
| `fiber_boxes`                                     | pop_id, code (unique), ports (8, 16 or 32), place, latitude, longitude                                                                                                                                                                                                                 | customers point at it with fiber_box_id, fiber_port, drop_length (metres)                                                  |
| `routers`                                         | pop_id, name, host (private IPv4, unique), port, api (rest or api), username, password (encrypted), radius_secret (encrypted), verify_tls, dns_servers, last check: status, version, model, cpu_load, sessions, checked_at                                                             | a FreeRADIUS `nas` row per router (nasname = host, secret)                                                                 |
| `ip_blocks` / `static_ips`                        | network, prefix, router_id, upstream, price · ip (unique), customer_id (unique), price, assigned_at, released_at                                                                                                                                                                       | 7-day rest after release                                                                                                   |
| `upstream_links`                                  | router_id, name (unique), type, provider, interface (unique per router), capacity_mbps, price, contract_ends_at, in_use, last check: status, download_bps, upload_bps                                                                                                                  | read by `routers:check`                                                                                                    |
| `invoices` / `invoice_lines`                      | customer_id, period, due_at, status, total (paisa) · description, amount                                                                                                                                                                                                               | add-ons as lines                                                                                                           |
| `payments`                                        | invoice_id, method, gateway_txn_id (unique), amount, status, verified_at                                                                                                                                                                                                               | idempotent                                                                                                                 |
| `radcheck`, `radreply`, `radacct`, `radusergroup` | FreeRADIUS schema                                                                                                                                                                                                                                                                      | separate DB user                                                                                                           |
| `audit_logs`                                      | user_id, action, subject, before, after, ip                                                                                                                                                                                                                                            | every money/router change                                                                                                  |
| `approvals`                                       | action, subject, before, after, status, requested_by, decided_by                                                                                                                                                                                                                       | two-person rules                                                                                                           |
| `field_jobs`                                      | customer_id, type, status, assigned_to, created_by, due_on, note, result, finished_at                                                                                                                                                                                                  | technician visits                                                                                                          |
| `wallet_entries`                                  | reseller_id, kind, amount (paisa, + or −), invoice_id (unique), reference (unique per reseller), note                                                                                                                                                                                  | balance = sum of the entries; rows are never edited                                                                        |
| `outages`                                         | pop_id, online_before, dropped, started_at, ended_at                                                                                                                                                                                                                                   | opened and closed by `network:outages`                                                                                     |

## 5. Permissions model

- `App\Enums\Area` lists the permission areas (Customers, Suspend & kick, Packages &
  prices, Routers & network, Upstream, Invoices & payments, Refunds, Company & payment
  settings, Staff & roles, Reports, Activity log).
- `App\Enums\AccessLevel`: `None`, `View`, `Manage`. `Area::levels()` lists the ones that
  make a difference in an area: Refunds has no View, Reports has no Manage.
- `App\Enums\Scope`: `All`, `Region`, `Own` (resellers).
- A `Role` stores `area → level`. Gates check, for example, `manage-customers`. The
  Owner role (`is_owner`) has every permission and cannot be edited or deleted.
- `Area::needs()`: Suspend & kick and Invoices need View on Customers; Refunds needs View
  on Invoices. `Area::isCompanyWide()`: only all-region roles manage packages and settings.
- Nobody can hand out more than they hold, or change a role or person above them: a role or a staff member's role must be
  "within" the editor's own role (every area and the scope). Nobody edits their own
  access; only owners touch owners; there is always at least one active owner.
- Regional models get an explicit `visibleTo($user)` query scope, called in every
  controller query. Not a global scope: those run inside auth lookups, queues and
  console commands where there is no signed-in user, and hide mistakes.
- Risky actions need a second person's yes (`ApprovalAction`, Admin › Approvals). Built:
  a refund over ৳5,000 cannot be recorded before it is approved, and a new price on an
  existing package waits while its other fields are saved, and suspending more than 50
  customers at once (Customers › tick them, or all that match the filters) or moving
  more than 50 to another package (Packages) waits too.
    - Whoever may do it may approve it for someone else, never for themselves. A
      changed request replaces the old one, which can then no longer be approved.
    - Both keep the exact customers asked for (`ChangeManyCustomers`); once approved, the
      queue changes those still active, or still on the old package, 100 per job. Only
      all-region staff approve it, since it can cross regions. Restoring more
      than 50 and sending an SMS to more than 50 work the same way.
    - The page shows waiting requests as cards, those you can answer first, and answered
      ones in a list with a filter.
    - When no other active staff member could approve, the request goes through and the
      activity log says so.

## 6. Build stages

### Stage 1 — launch (months 1–5)

#### Slice 0 — Foundation

- Laravel 13 + Inertia 3 + Vue 3 + TypeScript + Tailwind 4 + shadcn-vue (reka-ui) +
  Fortify (2FA, passkeys) + Pest + Larastan.
- Design tokens in `resources/css/app.css`: brand colours, status colours, fonts
  (self-hosted Inter, Space Grotesk, Noto Sans Bengali), radius, light and dark themes.
- Admin layout (sidebar that becomes a drawer on phones) with the full menu from the
  design, defined once in `resources/js/navigation/admin.ts`; breadcrumbs come from
  the same menu.
- Public sign-up removed: staff accounts are created by an admin (Slice 1).
- Shared components are added in the slice that first needs them, not before:
  `StatusBadge` (Slice 3), `StatCard` (Slice 4), customer portal layout with bottom
  tabs on phones (Slice 9).
- **Done when:** the admin layout works at 390/768/1440 px in light and dark; lint,
  types, tests and build pass.

#### Slice 1 — Staff login, roles, region scope

- Backend: `regions`, `roles`, `audit_logs` migrations; enums `Area`, `AccessLevel`,
  `Scope`, `AuditAction`; seeded regions (8 divisions) and roles (Owner, Manager,
  Billing officer, Support agent, NOC engineer, Field technician, Cash collector,
  Reseller); Gates; `User::visibleTo()`; 2FA required for the admin console; turned-off
  staff signed out on their next request; sign-in after 2 hours idle
  (`SESSION_LIFETIME`); no self-delete of accounts.
- Activity log: every sign-in (with IP), staff invite, access change and role change,
  with before/after values. Admin › Activity log shows it in words, filtered by action
  and person, limited to the viewer's region.
- Frontend: Admin › Staff (invite by email link, send it again to someone who never
  signed in, role, region, turn off, last sign-in from the activity log, 2FA status),
  Admin › Roles & access (permission matrix), Admin › Activity log; the menu hides
  what a role cannot open. Shared `SelectField`, `StatusBadge`, `SimplePagination`.
- Regions are added and renamed on Admin › POPs (all-region staff with Routers &
  network "manage").
- Admin › POPs shows a card for each POP, by region: customers online and offline, its
  worst router, free fiber ports, and whether it is on the map.
- **Done when:** a support agent gets 403 for refunds, settings and staff; regional
  staff see only their region's staff and activity; the Owner role cannot be edited
  and the last active owner cannot be demoted or turned off; nobody grants more than
  they hold; staff without 2FA are sent to set it up. (The own-region _customer_ check
  moves to Slice 4, when customers exist.)

#### Slice 2 — Settings

- Company (logo saved as soon as it is chosen: PNG/JPEG/WebP checked by content and redrawn as a 512 px PNG on the
  public disk; SVG is refused), country & currency (time zone must belong to the
  country), payment methods (a card each with a switch, keys in a popup; encrypted keys, callback URL, cannot switch on until every
  credential is saved), billing rules, tax & invoices, SMS & notifications (provider,
  encrypted API key, one template per `SmsEvent`, which lists the words it can use).
- Settings are read with `App\Support\Settings::get(SettingGroup)`: saved values over
  the enum's defaults. Every save writes a "Changed settings" activity entry with only
  the changed keys; secrets appear as "(changed)".
- Blank secret fields keep the saved value, so secrets are never sent back to the page.
- Gateway calls and SMS sending are not built here: Slice 7 (SMS) and Slice 8 (payments).
- **Done when:** a gateway secret is encrypted at rest, never sent to the browser and
  never written to the activity log; an invalid tax rate, fee or invoice prefix is
  rejected; money is stored in paisa. Currency affects new invoices only (checked in
  Slice 6, when invoices exist).

#### Slice 3 — Packages

- List and editor: type, status (on sale / hidden / archived), speed,
  burst, night boost (internal only: start, end, 1.5–3×, every night or Thu & Fri
  nights), price and reseller price, fair use and what happens after it, self-upgrade,
  regions offered in.
- The list groups packages by type, slowest first. Its switch puts one on sale or hides it
  from customers (`SwitchPackageSale`, logged); archived ones are folded away below, and
  only the package's own page brings them back.
- Packages are archived, never deleted: there is no delete route, so customers and
  invoices always point at a real package.
- `App\Actions\Packages\BuildRateLimit` is the one place the `Mikrotik-Rate-Limit`
  value is built (upload first; burst threshold 75%; over fair use beats night boost;
  neither keeps the burst). The editor shows its output for each state.
- `Package::isBoostedAt()` takes a time already in the company's time zone. A night
  belongs to the evening it starts on, so 01:00 Friday is Thursday night.
- "Move to another package" on the package page moves all its customers the staff member
  may see (needs packages and customers). The speed changes now, the price on the next
  bill, with nothing charged for days already billed. Those in a region where the new
  package is not offered stay.
- **Done when:** tests cover the rate-limit string for each case, burst above download,
  that packages cannot be deleted, and a night window that crosses midnight.

#### Slice 4 — Customers and KYC (part 1), RADIUS sync (part 2)

- **Part 1:** POPs (add/edit, no delete); customers list with search, POP and status
  filters, detail, add/edit; KYC (NID number and images encrypted, served only to staff
  who can see the customer, "Mark NID as checked" resets when the NID or an image
  changes); package must be offered in the POP's region; a cheaper package needs a
  reason; suspending needs the Suspend permission.
- **The list** shows one line per customer: package, whether the line is up now
  (`LineStatus`) and, for staff who may see invoices, what they owe or until when they
  paid. "Offline now" lists active customers whose internet is down.
- **The details page** starts with the same facts plus the package and data used, then
  bills, technician visits and support tickets; contact, connection, static IP and NID
  stand beside them.
- **The edit page** is one form card; status, the changes to status, package, POP,
  connection and fiber box, and the save button stand beside it.
- **Connection type** (`ConnectionType` enum), matching the customer's router setting:
  PPPoE (username + password; a blank username becomes the customer ID, a blank
  password is made up and shown once), Dynamic IP / DHCP (known by the router's MAC,
  stored as `AA:BB:CC:DD:EE:FF`, unique), Static IP (IP comes from the Static IPs
  slice). L2TP and PPTP are not offered: they are tunnels, not ISP access.
- **Part 2:** `rad*` tables and `SyncRadiusLogin` (see Network integration 7–8):
  PPPoE → `radcheck` by username, DHCP → by MAC; package speed via `BuildRateLimit` in
  `radreply`; `radius:sync` command. Suspended customers are refused until Slice 7
  adds the walled-garden profile.
- **Done when:** a new customer can log in from a test PPPoE client at package speed;
  a DHCP client gets online by MAC; region and reseller scope are tested on every query.

#### Slice 5b — Static IPs (after routers)

- Public blocks (/22 to /30, aligned, no overlap, no private ranges) routed to one
  router; edit changes only price and upstream. Assign on the customer's page from a
  block on a router at their POP: next free or typed (never network, gateway or
  broadcast). `Framed-IP-Address` goes in `radreply` and an online session is
  disconnected once to pick it up. Release rests the address for 7 days
  (`IpBlock::REST_DAYS`). The customer page shows IP, mask, gateway and DNS.
- The page shows a card per block (fullest first) and finds who has an IP by address,
  customer name or ID. Names of customers outside the viewer's access are never searched.
- Guards: the block row is locked while picking, `static_ips.ip` and
  `static_ips.customer_id` are unique.
- Later: customer requests from the portal (Slice 8), keeping a suspended
  customer's IP 30 days (Slice 7, part 2). The monthly charge is billed in Slice 7.
- **Done when:** one static IP can never be on two customers.

#### Slice 5 — Router drivers and wizard

- **Part 1:** `App\Network\RouterDriver` with `RestDriver` (RouterOS v7.9+, HTTPS,
  Basic auth, 3 s connect / 8 s timeout); routers on the Network & bandwidth page
  (add/edit, region scoped, host checked against the way it connects); saving
  registers the router in FreeRADIUS `nas` and checks it; `routers:check` every 30 s
  (needs the scheduler: `php artisan schedule:work` locally, cron in production) marks
  Online / High load (CPU ≥ 85%) / Unreachable; per-router setup commands (API user and
  group, www-ssl certificate limited to the portal address, RADIUS client, PPP AAA);
  "Restart connection" on a PPPoE customer ends their session on every router at their POP.
- **Part 2a:** live changes by RADIUS (`App\Network\RadiusClient`, RFC 5176 on UDP
  3799, signed with the router's secret): `SyncRadiusLogin` compares a customer's
  old and new `radreply` row and queues `UpdateLiveSessions` after the commit, so a
  package or speed change sends CoA (`Mikrotik-Rate-Limit`) and a suspension, closure
  or renamed login sends Disconnect, only to sessions open in `radacct`, on the
  router whose host matches `nasipaddress` (setup sets `src-address`). Speeds follow
  night boost: `bandwidth:night-boost` runs every minute and changes only rows that
  differ. Needs a queue worker (`php artisan queue:work --queue=default,low`).
- **Part 2b:** each router has a RouterOS version: v7 uses `RestDriver`, v6 uses
  `ApiDriver` (API over TLS, port 8729); both extend `RouterOsDriver`, which holds the
  commands once (health, PPPoE kick, DHCP lease end, DNS). Disconnect works for DHCP
  customers by ending their lease. Optional DNS servers per router (up to two IPv4);
  saving sends them to every PPP profile and DHCP network. Blank leaves the router's
  own setting. Setup commands follow the version (`www-ssl` or `api-ssl`).
- **Part 3:** three ways to connect (`App\Enums\RouterConnection`): same network, WireGuard
  (the portal picks the address, the router keeps its private key) and public IP.
  `App\Network\RouterSetup` writes the commands: they may run again, replace only what
  carries the comment "ISP portal", and stand above the router's own firewall rules. They
  are fetched when opened and logged, never sent with the page. `RouterTls`: the first
  certificate a router shows is saved and no other gets the password; over a public IP it
  must match the code the router printed. `TestRouter` tries the answer, the sign-in,
  RADIUS and speed changes. This server's addresses are in Network settings (a popup on the same page), not in
  `.env`. Server steps: OPERATIONS.md, Connecting routers.
- **Done when:** `Http::fake` tests pass for REST; kick and health check work against
  CHR v6 and v7; commands are built only from validated values.

#### Slice 6 — Import

- Customers → Import. Spreadsheet: CSV (UTF-8, up to 20 MB and 50,000 rows), columns matched
  by heading (name, phone, email, address, username, password, mac, nid, package,
  connection_type, status), with POP, package and status for rows that leave them
  blank; a sample file to download. MikroTik: reads `/ppp/secret` through either
  driver, each PPP profile is matched to a package, the comment gives the name and
  phone, a disabled login comes in as Pending. Passwords need the `sensitive`
  policy on the portal's router group; without it the login is reported, never
  given a made-up password.
- Every row goes through `SaveCustomerRequest` and `SaveCustomer` (same rules, audit
  log and RADIUS login as the form). A username or MAC already here is skipped.
  "Check only" runs everything and rolls it back. The report lists failed rows by
  line (first 200).
- The import runs in the queue (`ImportCustomersPart`), 100 rows at a time, one part after
  another. Waiting rows are kept encrypted in the cache and deleted as they are done. The page shows how far it is; staff may leave it, the result stays for a day.
  Each part is checked by itself, so a username that is twice in the file may count as two
  in "Check only"; the import still adds it once.
- After a MikroTik import, disable the router's own secrets: RouterOS checks them
  before RADIUS.
- **Done when:** importing twice creates no duplicates and bad rows are reported.

#### Slice 7 — Billing cycle

- Part 1 (built): `customers.expires_at` is paid time. `billing:invoice` runs hourly and
  bills active customers 5 days before paid time runs out (new customers at once):
  one bill per customer per period (unique key), package plus static IP lines,
  a short first period prorated to the billing day, VAT added or included per
  Settings › Tax (that page shows an example bill), numbered `INV-yymm-000123`. A static IP added or released, or an
  upgrade, from mid-period is charged or credited for the days left on the next bill;
  moving down gives nothing back. Billing page (collected this month, unpaid,
  overdue, search and status), bill page with "Record cash payment" (full amount
  only, the invoice row is locked so it is never paid twice; gone when Cash is off in
  Settings › Payment methods), Billing card on the
  customer page. "Paid until" on Add customer and in the import, for customers
  moving from another system.
- Part 2 (built): SMS through the provider in Settings › SMS (test mode only logs;
  SSL Wireless and BulkSMSBD follow their published APIs), each event switchable
  with its own template, queued after commit and retried. Bills and reminders are
  texted 9 am–9 pm only; one reminder per bill, "reminder days" before it is due
  (1 to 4, as bills are made 5 days before; 0 sends none).
  `billing:suspend` runs at :05 each hour, so 00:05 local is the first run of a day:
  a bill unpaid past its grace days suspends the customer. Suspended customers still
  log in at 256k with `Mikrotik-Address-List=unpaid`; the router setup commands let
  that list reach only DNS and the portal and send web pages to it. Paying the last
  overdue bill restores them (staff suspensions stay). The late fee (at suspension)
  and reconnection fee (at restore) go on the next bill. A suspended customer's
  static IP is released after 30 days. A customer whose paid time ran out while
  suspended is billed from the day they pay, never for past days. No new bill
  while one is unpaid. Credit larger than a bill moves to the next one, and a bill with
  nothing to pay is marked paid at once.
- Shortcuts: no part payments; no discounts or manual lines; no printable PDF yet;
  static-IP connections (no RADIUS) are not walled in; SMS providers not yet tried
  with a live account.
- **Done when:** an unpaid customer is suspended at 00:05 after grace and restored when
  paid; add-ons are charged only for the days used.

#### Slice 8 — Payments

- bKash (sandbox first) → SSLCommerz → Nagad → bKash Pay Bill. Verify every callback by
  querying the gateway, match amount and invoice, unique transaction id.
- Part 1 (built): Quick pay at `/pay`, no sign-in: customer ID and the account's
  mobile number find the oldest unpaid bill; every link after that is signed and
  expires in 2 hours. Guests at `/`, and browsers the walled garden sends from other
  sites, land there; the sign-in page links to it. bKash Tokenized Checkout and
  SSLCommerz (cards) with sandbox/live from Settings › Payment methods. A `checkout`
  row per attempt with our reference; the callback finds it, locks it, and asks the
  gateway (bKash execute, then status query; SSLCommerz validation API, also via
  IPN). Credited only when the gateway says paid, for exactly the bill's amount in
  BDT, with a transaction id never used before (`payments.gateway_txn_id` unique);
  a paid checkout is never checked again. Money for a bill already paid in cash is
  marked "refund due" and listed on Billing until staff with Refunds "manage" send it
  back in the merchant panel and record its transaction id (`RecordRefund`). Paying restores a suspended customer.
  The walled garden lets unpaid customers open the bKash and SSLCommerz pages.
- Part 2 (built): Nagad: requests encrypted with Nagad's public key and signed
  with the merchant key; Nagad's answers decrypted with ours and refused unless
  signed with Nagad's; credited only from the verify API. `payments:recheck` (every
  10 minutes) asks the gateway about checkouts still pending after 20 minutes, up
  to 3 days, and credits or fails them through the same `CompleteCheckout`. A gateway
  error or unclear answer never fails a payment: it stays pending and is asked about again.
- Shortcuts: refunds are made in the merchant panel, not through the gateways' refund
  APIs.
- Waiting on the business: bKash Pay Bill (bKash calls our biller API; its format
  comes with the biller agreement, not public).
- **Done when:** a forged or replayed callback credits nothing and a real one credits
  exactly once.

#### Slice 9 — Customer portal

- OTP login, overview, pay, usage (live speed + daily/weekly/monthly), packages (upgrade
  only; lower packages are staff-only and enforced on the server), router login (PPPoE
  password with SMS code; only staff change the username), static IP request, support, Bangla.
- Part 1 (built): `/portal`, a `customer` guard. Sign-in by mobile number and a 6-digit
  SMS code (`OneTimeCode`: 5 minutes, 5 guesses, 3 codes per number per 15 minutes; the
  same page whether or not the number is ours; a phone on several connections picks
  one of its own). Sidebar layout shared with the admin console; overview, bills with
  Pay (the quick pay page), router login changed after an SMS code and pushed to
  RADIUS. Per-IP limits stay loose because customers share CGNAT addresses.
- Part 2 (built): `usage:collect` (every 5 minutes) adds the difference in each
  `radacct` session's counters to `usage_daily`; the Usage page shows 30 days, 12 weeks
  (Saturday first) and 12 months. Live speed is the `rate` of the customer's queue
  `<pppoe-USERNAME>`, read every 2 s while the page is open (30 s after a router fails
  to answer); PPPoE only. `UpgradePackage`: dearer, same kind, active, self-upgrade
  and offered in the region, or refused; new speed by CoA, difference on the next bill.
- Fair use (built): counts a calendar month, download and upload together. After each
  `usage:collect`, `ApplyFairUse` flags customers over their package's limit
  (`customers.over_fair_use`), changes their speed by CoA and texts them once; on the
  1st, or when the limit is raised, full speed comes back. A package change decides
  again at once (`SyncRadiusLogin`). Fair use beats night boost.
- Part 3 (built): support tickets (`OpenTicket`, `ReplyToTicket`): at most 5 open per
  customer; a static IP request is a ticket category, asked once, and staff assign it
  from the customer's page. Staff need "manage" on Customers to answer; each answer
  sends an SMS, and customers see the company name, never the staff member's. Staff can
  open one for a customer who calls (`ticket_messages.written_by`); it waits like the rest. One
  `BillDocument` is the bill and receipt for both sides; "Print or save as PDF" is the
  browser's own print. Bangla for `/portal` and `/pay`: `lang/bn/customer.php`, the `locale` cookie,
  else "Customer language" in Settings. The console, SMS and saved text stay English.
- Sign-in (built): `/portal/login` takes a mobile number or email (`signsInAs`) and the
  account password; `/portal/login/get-code` sends a code to that phone or inbox, for
  the first time and after forgetting the password. The email is optional, set by staff,
  ASCII only and not unique. Codes go to the address saved on the account, by the queue.
- Account password (built): `customers.password`, hashed, set or changed at
  `/portal/password` with an SMS code, one per mobile number, never the router password.
  5 tries per number or email in 15 minutes, then codes only. A change signs out other
  devices (`auth.session`); a new phone number on the account clears it.
- Staff in the portal (built): "Log in" on the customer list and the customer's page signs staff in
  as that customer (`StaffVisit`) for 30 minutes, beside their own sign-in. It takes "manage" on Customers and
  "view" on Invoices & payments, checked on every page (`EndStaffVisit`). They can do all the
  customer can, saved under their own name (pressing Pay too); the router password needs no SMS code, the account
  password still does, or staff could sign in as the customer later without a trace.
- **Done when:** a customer cannot move to a cheaper package even through the API, and
  can change their PPPoE password after an SMS code and log in with it.

#### Slice 10 — Reports, audit, backups, go-live

- Reports, encrypted off-site backups with a tested restore,
  monitoring, go-live checklist.
- Dashboard (built): `/admin` for everyone; each part is sent only to staff with that
  area and counts only the customers in their scope. Four numbers that open their list
  (online now, collected today, collected this month against the same day of last month,
  overdue), "Do now" (the bell's list, `Attention`, each line with its button), the five
  zones with the most trouble (`Zones`, shared with the live map), a graph of 30 days
  of traffic or of money (this month and last month added up day by day), and the latest
  payments. Refreshes every 30 seconds, the money every 5 minutes. Static IP customers
  are left out of "online now" and the zones: they never report.
- Pages that refresh themselves use `useLivePage`: it stops after 5 minutes without
  anyone at the screen, so the sign-in can run out, and says so on the page.
- Reports (built): one calendar month (company time zone) of the last 12, for the
  viewer's scope: active, joined and left (`customers.closed_at`), billed and how much
  of it is paid, collected by method, monthly value of active customers and the average
  each, unpaid bills by age, all per POP (most unpaid first), and a graph of billed and
  collected by day or for six months. The page keeps the month's figures apart from today's. CSV
  of bills with VAT and of payments with transaction ids. Amounts and CSV also need
  Invoices & payments "view".
- Shortcuts: BTRC's monthly form and Mushak 6.3 are not
  laid out (their current formats must come from the regulator and your accountant).
- Upstream & IIG (built): any number of links (`upstream_links`: IIG, BDIX or cache),
  each on one router port, with capacity, price per Mbps and contract end.
  `routers:check` also reads each port: up or down, and the speed from how far its byte
  counters moved since the last check. Capacity counts only links that work, so one
  that is down is not shown as free. Ports down and contracts ending within 30 days
  show on the dashboard.
- Shortcuts: "port up" is the cable to the provider, not a ping through it; no traffic
  history; sharing and failover between links stay on the router.
- Backups (built): `backup:run` every night at 02:30 stores the database and uploaded
  files on the `BACKUP_DISK`, compressed and encrypted before they leave the server
  (`EncryptedArchive`), and deletes those older than `BACKUP_KEEP_DAYS`.
  `backup:restore` works only into an empty database and storage folder, and reads the
  whole backup first, so a damaged one changes nothing. The dashboard warns on a live
  system when the scheduler stops or a day has no backup.
- Server setup, restore steps, monitoring and the go-live checklist:
  [OPERATIONS.md](OPERATIONS.md).
- **Done when:** a restore from last night's backup works on a clean server.

### Stage 2 — network depth (months 6–8)

Built:

- Technician jobs (`field_jobs`): planned from the customer page, for one technician or
  anyone in the region. The job page has the phone number, a map link and "Save this
  place". Finishing a new connection turns the customer on and starts billing.
  Office staff can also paste the place on the customer's form.
- The billing page opens on unpaid bills, the longest late first. Cash is taken in the
  list or on the bill with the same form (`CashForm.vue`), always the full amount.
- Reseller wallets (`wallet_entries`): a bill paid from the wallet costs the reseller
  price; when the customer pays you directly, the margin is added as commission. The
  margin is stored on the bill (`invoices.reseller_margin`, package line only), so a
  later price change does not alter it. Resellers cannot record cash.
  The list compares each balance with that reseller's unpaid bills and puts those who
  need a top-up first; staff add or take out money in a popup (`WalletDialog.vue`).
- Live map and outages: `network:outages` runs every minute and opens an outage when at
  least 5 customers of a POP, and at least as many as are still online, drop together.
  The hint only says whether the POP's router still answers.
- Fiber boxes (`fiber_boxes`): each customer can be on one port of a box at their POP
  (`fiber_box_id` and `fiber_port`, unique together), set on the customer's form, on the
  box's page or by the technician who finishes the job. Closing a customer or moving them
  to another POP frees the port; a box with customers cannot be deleted. The live map has
  a list beside it: zones with an outage first; in a zone, the boxes with most trouble first,
  and in a box its customers by port. Zones of one region share a pin until it is pressed.
  The Fiber boxes page draws every port by zone; it finds boxes with someone offline
  with one query (`PopSessions::offline`), by the same rule as `FiberCheck`.
- What to check (`FiberCheck`, `FiberFault`) is a guess from who else is offline: one home →
  its cable, everyone on the box → the box or its cable, nobody in the zone → the zone's
  router. Every box is fed straight from its POP; boxes behind other boxes are not modelled.
- Shortcuts: static IP customers send no reports, so the map cannot count them; if the
  RADIUS server itself stops, every POP looks down; the default OpenStreetMap tiles are
  for light use (`MAP_TILE_URL`).

Waiting for equipment or decisions:

- OLT integration (Huawei/ZTE GPON, VSOL/BDCOM EPON): needs an OLT to test on. Only the
  OLT can tell a fiber cut from a power cut.
- NetFlow (GoFlow2 + ClickHouse) and CGNAT logging: need servers, routers and the
  regulator's log rules.

### Stage 3 — scale and apps (months 9–12)

Built: SMS to many customers (Customers › tick them or use the filters), sent between
9 am and 9 pm, once per mobile number.

Waiting: Flutter customer app (put off by the owner), multi-IIG load balancing and
failover (needs live routers), email campaigns. Reverb is not needed while polling is
light.

### Stage 4 — 12+ months

Built: customers send their own NID (`/portal/nid`); staff still check it.

Waiting: public partner API (no partner yet), advanced analytics.

## 7. Network integration

1. Lab first: CHR v6 and v7 + FreeRADIUS VM. Never test against production routers.
2. Every router command is built by the driver from validated values; never free text.
3. Speed changes go out as CoA where the router supports it, otherwise on reconnect.
4. Night boost: `bandwidth:night-boost` (every minute) rewrites `radreply` for packages
   whose window opened or closed and sends CoA to their online sessions.
5. DNS: customers get DNS automatically (PPP profile, DHCP or RADIUS); only static IP
   customers type it in. Use your own caching resolvers at the core, answering only
   your customers' ranges (never an open resolver); BTRC block lists apply there.
6. Live customer speed is read only while their Usage page is open, at most every 2 s,
   cached so several viewers cost one read.
7. FreeRADIUS reads the `rad*` tables in the app database (migration
   `create_radius_tables`). `App\Actions\Radius\SyncRadiusLogin` is the only writer,
   inside the same transaction as the customer or package save:
    - active PPPoE → `radcheck` `Cleartext-Password` (CHAP/MS-CHAPv2 need it) and
      `Simultaneous-Use := 1` (one router at a time; needs the query in 9);
      active DHCP → the router's MAC as username with `Auth-Type := Accept`, and
      `Framed-Protocol !* PPP` so the MAC cannot be used as a PPPoE login;
      anyone else → no rows, so the login is refused;
    - `radreply` `Mikrotik-Rate-Limit` from `BuildRateLimit`; a package speed change
      rewrites it for every customer on that package (live sessions: CoA, Slice 5);
    - `php artisan radius:sync` rebuilds every customer's rows (first deploy, repair).
    - `php artisan radius:clean` (nightly, 03:30) deletes sessions and sign-in attempts
      older than `RADIUS_KEEP_DAYS` (400; never under 90). BTRC's licence sets how long
      they must be kept: confirm it. Daily usage is kept.
8. FreeRADIUS server setup (`mods-available/sql`, dialect `mysql`): its own DB user
   with `SELECT` on `nas, radcheck, radreply, radgroupcheck, radgroupreply, radusergroup`
   and `SELECT, INSERT, UPDATE` on `radacct, radpostauth`, nothing else. Change the
   `post-auth` query to store `''` instead of the password. Set
   `read_clients = yes`: the portal writes each router and its own random secret to `nas`,
   and FreeRADIUS reads them when it starts.
9. One PPPoE login, one router: RouterOS ignores a profile's `only-one` when RADIUS is
   used, so FreeRADIUS counts. Uncomment `sql` in the `session` section of the site. In
   `mods-config/sql/main/mysql/queries.conf` replace `simul_count_query` with the one
   below and comment out `simul_verify_query`, which would count a router's own old
   session and lock it out after a power cut. The same router reconnecting is then never
   refused, and a session whose stop record was lost blocks nobody for more than 15
   minutes:

    ```
    simul_count_query = "SELECT COUNT(*) FROM ${acct_table1} WHERE username = '%{SQL-User-Name}' AND acctstoptime IS NULL AND callingstationid <> '%{Calling-Station-Id}' AND acctupdatetime > NOW() - INTERVAL 15 MINUTE"
    ```

## 8. Payments

1. The customer starts a payment → we create a pending `payment` with our reference.
2. The gateway redirects or calls back → we **query the gateway** for the real status.
3. Amount and invoice must match; `gateway_txn_id` is unique, so a replay does nothing.
4. The invoice is marked paid → the customer is restored automatically within a minute.
5. Card numbers are entered only on the gateway's hosted page.

## 9. Security checklist

- Form Request validation everywhere; models receive only `validated()` data.
- Policies on every controller action; region scope on every regional query.
- Encrypted casts for gateway keys, router credentials and PPPoE passwords.
- Staff 2FA required (`AUTH_STAFF_TWO_FACTOR`; off only on a development machine);
  customer OTP rate-limited; login throttling.
- CSRF (Inertia), secure cookies, HTTPS + HSTS in production.
- Uploads: type checked by content, size limits, SVG → PNG, separate storage domain.
- `composer audit` and `pnpm audit` in CI; Dependabot weekly.
- Audit log for money, permission and router changes; second approval for risky actions.

## 10. Testing

- Pest feature tests per Action and controller; unit tests for pure builders
  (rate-limit string, proration, IP checks).
- `Http::fake()` for gateways and REST routers; the CHR lab for real router behaviour.
- Larastan at the strictest level the code passes, raised over time.
- Browser checks at 390/768/1440 px in both themes before each release.

## 11. Deployment and operations

- Servers: app (2), database (primary + replica), RADIUS (2), monitoring (1).
- Zero-downtime deploys; migrations backward-compatible.
- Uploads: a customer CSV may be 20 MB. Set `upload_max_filesize = 20M` and `post_max_size = 25M`
  in php.ini (PHP's own limits are 2 MB and 8 MB) and `client_max_body_size 25m` in Nginx.
- Queue workers via Horizon; scheduler via cron every minute.
- Nightly encrypted off-site backups; restore tested monthly.
- How to do each of these: [OPERATIONS.md](OPERATIONS.md).
- Monitoring: Zabbix/LibreNMS for the network, Grafana for app metrics, error tracking.
- Go-live: import checked, gateways in live mode, SMS sender approved, staff trained,
  rollback plan written.

## 12. Open items to confirm with the business

- bKash / Nagad / SSLCommerz merchant accounts and their current API documentation.
- Regulator requirements (BTRC reports, log retention, VAT/Mushak invoice format).
- Exact package prices, fair-use rules and static IP price.
- SMS provider and approved sender name.
