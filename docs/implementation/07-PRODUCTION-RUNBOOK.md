# Production Runbook (OPS-08)

Operational checklist for deploying and running Athrift in production. Work top to
bottom for a new environment; revisit each section for every release.

---

## 1. Application configuration

- [ ] `APP_ENV=production`, `APP_DEBUG=false`.
- [ ] `APP_KEY` generated once (`php artisan key:generate --force`) and backed up in the
      secret store. Rotating it invalidates encrypted session data.
- [ ] `APP_URL` is the public HTTPS origin (e.g. `https://app.example.com`).
- [ ] Session cookies hardened:

  ```dotenv
  SESSION_SECURE_COOKIE=true
  SESSION_SAME_SITE=lax
  SESSION_ENCRYPT=true
  ```

- [ ] Trusted proxies limited to the load balancer ranges:

  ```dotenv
  TRUSTED_PROXIES=10.0.0.0/8,172.16.0.0/12
  ```

  `bootstrap/app.php` registers these via `TrustProxies`; leave empty when the app
  terminates TLS itself.
- [ ] Queue worker supervised: `php artisan queue:work --tries=3 --timeout=120`,
      restarted on every deploy. Use Supervisor/systemd so a crash respawns it.
- [ ] Scheduler runs `php artisan schedule:run` every minute (cron). It drives recurring
      debits (`02:00`), reconciliation (`athrift:reconcile`, `02:30`) and repayment
      reminders (`08:00`).
- [ ] Health endpoint `/up` monitored by the uptime checker.
- [ ] `LOG_LEVEL=warning`; logs shipped to the aggregator or rotated with logrotate.
- [ ] Error reporting (Sentry/Flare or equivalent) connected; scrub PII and secrets from
      payloads.
- [ ] Rate limits active on login (`throttle:5,1`), password reset, POS checkout and
      uploads.
- [ ] Backups: nightly database dump plus off-site copy; restore rehearsed quarterly.
- [ ] KYC documents live on the private disk (durable storage); the public disk only
      serves catalog images.
- [ ] Nightly `athrift:reconcile` scheduled; alert on non-zero exit.
- [ ] Fiscal periods exist for the current and next month
      (`php artisan db:seed --class=FiscalPeriodSeeder` is idempotent). Month-end close:
      post all pending journals, run reconciliation, then close the period.

### Seeding

- [ ] Never run `DemoSeeder` or `ManualTestSeeder` in production — both no-op outside
      `local`/`testing`.
- [ ] Bootstrap the first administrator with `ProductionSeeder`, which refuses missing or
      weak credentials:

  ```dotenv
  SEED_ADMIN_EMAIL=ops@example.com
  SEED_ADMIN_PASSWORD=<12+ chars, mixed case, digit, symbol>
  ```

  ```bash
  php artisan db:seed --class=ProductionSeeder
  ```

## 2. Web server and static assets

- [ ] Deploy `public/build` with the release; `npm run build` runs in CI.
- [ ] `public/sw.js` served with `Cache-Control: no-cache` so service-worker updates
      propagate. Never add long-lived caching to the worker.
- [ ] `public/manifest.webmanifest` served as `application/manifest+json` (add a server
      rule if it falls back to `application/octet-stream`).
- [ ] `offline.html` served as `text/html` with a short cache lifetime.
- [ ] HTTPS everywhere; HSTS enabled at the edge (the app also emits HSTS on secure
      requests).
- [ ] Security headers present: `X-Content-Type-Options`, `X-Frame-Options`,
      `Referrer-Policy`, `Permissions-Policy`, and a production CSP compatible with
      Inertia/Vite (emitted by `App\Http\Middleware\SecurityHeaders`).
- [ ] PWA icons cacheable long-term; the service worker's `VERSION` constant versions the
      precache.

Sample server rules (nginx):

```nginx
location = /sw.js {
    add_header Cache-Control "no-cache";
    types { } default_type application/javascript;
}

location = /manifest.webmanifest {
    default_type application/manifest+json;
    add_header Cache-Control "public, max-age=3600";
}

location = /offline.html {
    default_type text/html;
    add_header Cache-Control "public, max-age=300";
}
```

## 3. Release process

1. Run `composer ci:check` locally (lint, types, Pint/PHPStan, full suite).
2. Deploy code and `public/build`.
3. `php artisan migrate --force` — review destructive migrations manually first. Releases
   that add ledger accounts, mappings or permissions also run the idempotent reference
   seeders: `php artisan db:seed --class=ChartOfAccountsSeeder --force`,
   `php artisan db:seed --class=AccountMappingSeeder --force`, and
   `php artisan db:seed --class=RbacSeeder --force`.
4. `php artisan config:cache route:cache view:cache`.
5. Restart queue workers.
6. Run `php artisan athrift:reconcile` once; it must exit zero.
7. Bump `VERSION` in `public/sw.js` whenever static assets change.
8. Smoke test: member login, admin login, savings deposit, POS cash sale, a financial
   report, and the offline page.

**Static analysis policy.** `phpstan.neon` runs Larastan at level 7 with no baseline — the
codebase is at zero errors. Any new error fails CI. Do not reintroduce a baseline; fix the
typing instead.

## 4. Incident runbook (minimum)

- **Ledger mismatch** — stop postings (maintenance flag), run `athrift:reconcile`,
  identify the module from `journal_entries.source`, correct by reversal only, then
  re-run reconciliation.
- **Duplicate postings from a replayed job** — confirm the idempotency keys, reverse the
  duplicate entry, fix the job, replay. Never edit ledger lines in place.
- **Suspected account compromise** — purge the affected user's sessions, rotate
  credentials, review `activity_logs`, require a password change. Rotate `APP_KEY` only
  as a last resort (it signs every session).
- **PWA serving stale pages** — bump `VERSION` in `public/sw.js`, deploy, confirm
  `sw.js` is not cached by the CDN or browser.
