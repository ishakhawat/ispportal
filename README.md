# ISP Portal

Management system for an internet service provider: an admin console and a customer
portal, with MikroTik and FreeRADIUS control, bandwidth packages and automated payments
(bKash, Nagad, cards).

Built with Laravel 13, Inertia, Vue 3, TypeScript, Tailwind CSS 4 and shadcn-vue.

- [Build workflow](docs/WORKFLOW.md): the ordered plan, slice by slice
- [Code conventions](docs/CONVENTIONS.md): how code in this repository is written

## Local setup

```bash
composer setup   # install, .env, key, migrate, build
composer dev     # app, queue, logs and Vite
```

Colours, fonts and light/dark themes are set in one place: `resources/css/app.css`.
