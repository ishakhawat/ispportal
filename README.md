# ISP Portal

Management system for an internet service provider: an admin console and a customer
portal, with MikroTik and FreeRADIUS control, bandwidth packages and automated payments
(bKash, Nagad, cards).

Built with Laravel 13, Inertia, Vue 3, TypeScript, Tailwind CSS 4 and shadcn-vue.

- [Build workflow](docs/WORKFLOW.md): the ordered plan, slice by slice
- [Operations](docs/OPERATIONS.md): server setup, backups, monitoring and go-live
- [Code conventions](docs/CONVENTIONS.md): how code in this repository is written

## Local setup

```bash
composer setup   # install, .env, key, migrate, build
composer dev     # app, queue, logs and Vite
```

## Starting data

`php artisan db:seed` adds what every install needs: the regions, the staff roles and the
main admin (`database/seeders/AdminSeeder.php`). It is safe to run again. In development it
also adds the demo data below.

## Demo data

```bash
php artisan db:seed               # adds it to a new, empty database
php artisan migrate:fresh --seed  # wipes the local database and starts again
```

A made-up ISP with 48 customers and about three months of bills, payments, usage and
tickets. It only runs with `APP_ENV=local`. Every password is in `DemoSeeder::PASSWORD`.

**Staff**, at `/login`:

| Email                  | Role                                   |
| ---------------------- | -------------------------------------- |
| `test@example.com`     | Owner: sees everything                 |
| `manager@example.com`  | Manager                                |
| `billing@example.com`  | Billing officer                        |
| `support@example.com`  | Support agent, Dhaka only              |
| `noc@example.com`      | NOC engineer                           |
| `field@example.com`    | Field technician, Dhaka only           |
| `cash@example.com`     | Cash collector, Dhaka only             |
| `reseller@example.com` | Reseller: only the customers they sold |

**Customers**, at `/portal`:

| Mobile        | What to try                                                               |
| ------------- | ------------------------------------------------------------------------- |
| `01700000001` | A bill to pay, usage and tickets; also signs in as `customer@example.com` |
| `01700000002` | Two connections on one number, one with a static IP                       |
| `01700000003` | Suspended for an unpaid bill                                              |
| `01700000004` | No password yet: signs in with a code, then sets one                      |
| `01700000005` | A bill past its due date, still in the grace days                         |
| `01700000006` | Upgraded their package in the middle of a period                          |
| `01700000011` | Used up this month's fair use, so on half speed                           |

SMS and email codes are not sent locally: read them in `storage/logs/laravel.log`.
The demo also has technician jobs, a reseller wallet, fiber boxes and, on the live map, an
outage at Zindabazar and a box where everyone is offline (MRP-B4).
The demo routers do not exist, so checking or disconnecting on them fails.

Colours, fonts and light/dark themes are set in one place: `resources/css/app.css`.
