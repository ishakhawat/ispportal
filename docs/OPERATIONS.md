# Operations

How to run the portal on real servers: setup, backups, monitoring and going live.

## 1. Server setup

PHP 8.4.1+ (with `allow_url_fopen` on, its default: router checks use it) and the MySQL, GD, sodium, zlib, mbstring and OpenSSL extensions, MySQL 8,
nginx, Node (build only), and the `mysqldump`, `mysql` and `tar` commands.

`.env` on a live system:

| Setting                           | Value                                                     |
| --------------------------------- | --------------------------------------------------------- |
| `APP_ENV`, `APP_DEBUG`            | `production`, `false`                                     |
| `APP_URL`                         | the `https://` address customers use                      |
| `APP_KEY`                         | made once with `php artisan key:generate`, never changed  |
| `AUTH_STAFF_TWO_FACTOR`           | `true`                                                    |
| `SESSION_SECURE_COOKIE`           | `true`                                                    |
| `LOG_LEVEL`                       | `warning`                                                 |
| `MAIL_*`                          | a real mail server: sign-in codes and staff resets use it |
| `RADIUS_KEEP_DAYS`                | days to keep connection records: what BTRC asks of you    |
| `MAP_TILE_URL`, `MAP_TILE_CREDIT` | your map provider, when many staff keep the live map open |
| `BACKUP_KEY`, `BACKUP_DISK`       | see Backups                                               |

First install only, after the first release's `migrate`:

```bash
php artisan db:seed --force   # regions, staff roles and the main admin; no demo data on a live system
```

It prints the main admin's email and a made-up password, once: save it in a password
manager. Lost it? Use "Forgot password" at `/login`. Running the seeder again changes nothing.

Each release:

```bash
composer install --no-dev --optimize-autoloader
pnpm install --frozen-lockfile && pnpm run build
php artisan migrate --force
php artisan storage:link
php artisan optimize
php artisan queue:restart
```

Always running:

- cron, every minute: `php artisan schedule:run`. Bills, suspensions, router checks,
  usage, night boost and backups all depend on it.
- a queue worker kept alive by systemd or Supervisor:
  `php artisan queue:work --queue=default,low --tries=3 --max-time=3600`. SMS and email
  depend on it. Both names matter: sign-in codes and reconnections go on `default`, bills
  and bulk SMS on `low`, which is worked only when `default` is empty.

nginx: HTTPS only, redirect HTTP, and send these headers:

```nginx
add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
add_header X-Content-Type-Options "nosniff" always;
add_header X-Frame-Options "DENY" always;
add_header Referrer-Policy "strict-origin-when-cross-origin" always;
```

With a load balancer in front, name its addresses in `bootstrap/app.php`
(`$middleware->trustProxies(at: [...])`). Without it sign-in limits count every visitor
as one. Never use `*`.

Only ports 80 and 443 face the internet, and UDP 51820 when you use WireGuard. MySQL never
does. RADIUS (UDP 1812, 1813) is open only to your routers, one address at a time.

### Connecting routers

The commands do not create the router's PPPoE server, address pool or NAT: set those up as
usual first. Network & bandwidth → Add router offers three ways. Each gives commands to paste into the
router, and **Check** then tries every part and says what to fix.

| Way           | Use it when                                      | Safety                                 |
| ------------- | ------------------------------------------------ | -------------------------------------- |
| Same network  | server and router share a private network        | good: nothing crosses the internet     |
| WireGuard VPN | they are in different places; needs RouterOS 7   | best over the internet                 |
| Public IP     | a VPN is not possible, or the router stays on v6 | weakest: RADIUS is not fully encrypted |

In all three the portal's password goes only to a router whose certificate it knows, the
router lets in only the portal, and opening the commands is written to the activity log.

FreeRADIUS must send `Message-Authenticator` in its replies (3.2.5 or later does), or
RouterOS 7.15 and later refuses every login. It reads the routers only when it starts, so
restart it after adding one.

The commands need this server's addresses: fill them in once under **Network & bandwidth →
Settings**. After changing one there, run Setup on every router again.

For WireGuard the same popup gives the commands that set it up on the server (Ubuntu) and
print its public key. FreeRADIUS must run on that server. A `/24` holds 253 routers; use
`/22` for up to 1,021. The network must not be in use anywhere else.

The private key stays in `wg0.conf`, which only root can read: never in `.env`, chat or
this repository. Each router makes its own and shows the portal only the public one. When
a router is taken away, delete its `[Peer]` block (or its `ufw` rule) too.

## 2. Backups

Set up once:

1. `openssl rand -base64 32` → `BACKUP_KEY`.
2. Keep `BACKUP_KEY` **and** `APP_KEY` in a password manager, away from the servers.
   Without the first no backup opens; without the second the router, gateway and
   customer passwords and the ID photos inside it stay unreadable.
3. Send backups to another place. For S3 or anything that speaks it:
   `composer require league/flysystem-aws-s3-v3`, set `AWS_*` and `BACKUP_DISK=s3`. Give
   the bucket its own login, private access and object lock, so someone who gets into
   the server cannot destroy old backups. The default disk (`storage/backups`) is on the
   server itself and does not survive losing it.
4. `php artisan backup:run`, then do the monthly test below once.

Every night at 02:30 Bangladesh time the database and uploaded files are stored as
`2026-12-22-203000-database.sql.gz.enc` and `…-files.tar.gz.enc` (the name is UTC).

**Test every month**, on any server with the key:

```bash
mysql -e "CREATE DATABASE restore_test"
php artisan backup:restore 2026-12-22-203000 --database=restore_test
mysql restore_test -e "SELECT COUNT(*) FROM customers; SELECT MAX(created_at) FROM payments"
mysql -e "DROP DATABASE restore_test"
```

**After losing the server:**

1. Set up a new one as in section 1, with the old `APP_KEY` and `BACKUP_KEY` and an
   empty database. Do not run `migrate`, cron or the queue worker yet.
2. `php artisan backup:restore <name>`: database and files.
3. `php artisan migrate --force`, then `php artisan radius:sync`.
4. Payments made after the backup are missing: compare with the bKash, Nagad and card
   merchant panels from that time on, and record them by hand.
5. Start cron and the queue worker.

A nightly backup loses up to a day. A MySQL replica, or binary logs copied off the
server, is what closes that gap.

## 3. Monitoring

- `GET /up` answers 200 while the app runs: point an uptime service at it.
- The dashboard warns those who manage settings when the scheduler stops or a day has
  no backup, or when SMS and other background work waits or fails. It warns network staff
  when a router or upstream port is down.
- `php artisan queue:failed` lists SMS and emails that were not sent.
- `storage/logs/laravel.log`: watch it for `ERROR`. A customer whose bill, reminder,
  suspension or payment check fails is skipped until the next run; the entry ends with
  the record, such as `{"record":"customers 47"}`.
- Disk space, MySQL and FreeRADIUS: Zabbix or LibreNMS, together with the routers.

## 4. Go-live checklist

Network, on a test router first:

- [ ] FreeRADIUS reads the database with its own limited user (WORKFLOW.md section 7).
- [ ] Each router added, its setup commands run, and all four checks are green.
- [ ] A test PPPoE and a test DHCP customer connect at the package's speed.
- [ ] The same PPPoE login on a second router is refused, and works again on the first
      after its power was cut (WORKFLOW.md section 7, item 9).
- [ ] A PPPoE login with a DHCP customer's MAC and any password is refused.
- [ ] Suspend, restore, a speed change and a static IP each reach a live session.
- [ ] Each upstream link shows live use that matches the router.

Money:

- [ ] Company details, VAT, billing rules and packages checked by the accountant.
- [ ] bKash, Nagad and card gateways in live mode; one small real payment and refund each.
- [ ] A bill, a reminder and a suspension watched from start to end on a test customer.

Messages:

- [ ] SMS sender name approved; a sign-in code arrives on every operator.
- [ ] Sign-in code email arrives and is not marked as spam.
- [ ] Bangla text read by a native speaker.

People and safety:

- [ ] `db:seed` run once with `APP_ENV=production`, so there is no demo data.
- [ ] The main admin's password from `db:seed` is in a password manager, and nowhere else.
- [ ] Every staff member has their own account, role, region and two-factor sign-in.
- [ ] Backups go off the server and one was restored.
- [ ] Both keys are stored away from the servers.
- [ ] Customers imported and spot-checked; `php artisan radius:sync` run.
- [ ] A way back is written down: who decides, and how the old system takes over again.
