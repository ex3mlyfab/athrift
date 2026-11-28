# 05 — PWA Capability

Session task #7 — **completed**. This document records what shipped, why it is built the
way it is, and what remains for future work.

---

## What shipped

| Asset | Path | Purpose |
| --- | --- | --- |
| Web app manifest | `public/manifest.webmanifest` | Install identity, icons, shortcuts |
| Service worker | `public/sw.js` | Static caching + offline navigation fallback |
| Offline page | `public/offline.html` | Branded, self-contained offline screen |
| Client module | `resources/js/pwa.ts` | SW registration + install prompt |
| Entry wiring | `resources/js/app.tsx` | Calls both registration functions |
| Document head | `resources/views/app.blade.php` | Manifest link, theme colors, iOS meta |
| Icons | `public/icons/icon-{192,512,1024}.png`, `icon-maskable-512.png` | Install surfaces |
| Apple icon | `public/apple-touch-icon.png` (180×180) | iOS home screen |
| Tests | `tests/Feature/PwaTest.php` | 6 tests / 46 assertions |

No new npm or Composer dependencies were added. Everything is platform-native.

---

## 1. Manifest

`public/manifest.webmanifest`:

- `id: "/"`, `name: "Athrift Cooperative"`, `short_name: "Athrift"`, `lang: "en-NG"`.
- `start_url: "/portal/dashboard"`, `scope: "/"`, `display: "standalone"`.
- `theme_color: "#4f46e5"`, `background_color: "#ffffff"`.
- Icons: 192/512/1024 `any` + 512 `maskable` (80% safe zone).
- Shortcuts: Dashboard, Savings, Loans.
- `categories: ["finance", "productivity"]`.

Changing the name or start URL later requires bumping the service worker `VERSION` so
clients refresh cached manifests. The manifest itself is precached.

---

## 2. Service worker (`public/sw.js`)

**Privacy rule (non-negotiable):** authenticated HTML is never cached. The worker only
intercepts:

1. **Navigations** (`request.mode === 'navigate'`) → network-first. On failure it serves
   the cached `/offline.html`. It never writes the navigation response to the cache.
2. **Static assets** under `/build/`, `/icons/`, `/fonts/`, or with a static extension
   (`css|js|mjs|woff2?|ttf|otf|png|jpe?g|gif|svg|webp|ico`) → stale-while-revalidate.

Everything else (API-ish requests, POST/PUT/DELETE, cross-origin, range requests) passes
through untouched. This prevents member statements, KYC data, and admin screens from
persisting on shared devices.

Lifecycle:

- `install`: precache offline page, manifest, favicon, and icons; `skipWaiting()`.
- `activate`: delete all caches except the current `athrift-v1-static`; `clients.claim()`.
- `message`: honours `SKIP_WAITING` for forced updates.
- `controllerchange` in `pwa.ts` reloads once when a new worker takes control, guarded
  so the first install does not reload the page.

**Bump `VERSION`** whenever `PRECACHE_URLS` changes or you need to invalidate all static
assets.

---

## 3. Offline page

`public/offline.html` is fully self-contained: inline CSS (light/dark via
`prefers-color-scheme`), inline SVG mark, "You are offline" message, retry button, and a
link to `/portal/dashboard`. It listens for `online` and reloads automatically. No fonts,
no bundles, no network dependency.

---

## 4. Registration and install prompt

`resources/js/pwa.ts`:

- `registerServiceWorker()`
  - Bails out when the API is unavailable.
  - In development (`import.meta.env.DEV`) it **unregisters** existing workers so HMR is
    never served stale assets.
  - Registers `/sw.js` with scope `/` on `window.load`.
  - Logs registration errors without breaking the app.
- `registerInstallPrompt()`
  - Captures `beforeinstallprompt`, calls `preventDefault()`, and offers a toast after
    4 seconds: **Install Athrift** with Install / dismiss.
  - Remembers dismissal in `sessionStorage` so it does not nag within a session.
  - On `appinstalled`, shows a success toast and stops prompting.

`resources/js/app.tsx` calls both after theme initialisation. The module is imported from
`@/pwa`.

---

## 5. Document head

`resources/views/app.blade.php`:

- `viewport` includes `viewport-fit=cover` for notched devices.
- Meta description, two `theme-color` tags (light `#4f46e5`, dark `#020617`).
- `mobile-web-app-capable`, `apple-mobile-web-app-capable`,
  `apple-mobile-web-app-status-bar-style=black-translucent`,
  `apple-mobile-web-app-title=Athrift`.
- `<link rel="manifest" href="/manifest.webmanifest">` before the icon links.

---

## 6. Tests and verification

`tests/Feature/PwaTest.php` asserts:

1. Manifest declares required install fields and valid JSON.
2. Every declared icon exists with the exact size in the manifest; a maskable icon exists.
3. `app.tsx` imports `@/pwa` and calls both registration functions.
4. The worker precaches `/offline.html`, uses network-first navigations, only caches
   static paths, and contains exactly one `cache.put(` call.
5. The app shell links the manifest and sets installable meta tags.
6. `offline.html` exists with the retry behaviour.

Results:

```
Pest:     6 passed (46 assertions)
Vite:     npm run build ✓ (1m 56s)
TypeScript: no errors in pwa.ts or app.tsx
```

The 46 pre-existing TypeScript errors elsewhere are tracked in OPS-05.

---

## 7. Manual acceptance checklist

Run through this after any PWA-related change:

- [ ] Chrome/Edge desktop: install icon appears; prompt installs; app opens standalone.
- [ ] Android Chrome: "Add to Home screen" works; splash uses brand colors; shortcuts
      open the right routes.
- [ ] iOS Safari: Share → Add to Home Screen; standalone launch; status bar translucent.
- [ ] DevTools → Application → Service Workers: active, scope `/`.
- [ ] Go offline, navigate: offline page appears; back online reloads.
- [ ] Log in, go offline, hard reload: **no** authenticated content is served from cache.
- [ ] Run `npm run dev`: no stale assets and no active worker (dev unregisters).
- [ ] Lighthouse PWA audit passes installability.
- [ ] After deploy with a `VERSION` bump: one automatic reload, no loops.

---

## PWA-05 — Push notifications (shipped) and remaining backlog

Push notifications shipped 2026-11-28: `laravel-notification-channels/webpush` with VAPID
keys (`config/webpush.php`, `webpush:vapid`), the package `push_subscriptions` table,
portal subscription endpoints (`POST`/`DELETE /portal/push/subscriptions`), a
user-initiated "Enable notifications" toggle in settings/profile, push payloads on loan
approval/disbursement/repayment and order-ready, and `push`/`notificationclick`/
`pushsubscriptionchange` service-worker handlers (`VERSION` = `athrift-v2`). The worker
still caches only public static assets.

| Item | Notes |
| --- | --- |
| Background sync | Only for **safe, replayable** actions (e.g. KYC draft upload). Never auto-post money movements; server idempotency keys are mandatory. |
| Offline draft forms | Cache form drafts in IndexedDB for KYC/profile, never statements. |
| App badge | `navigator.setAppBadge()` for unread notifications where supported. |
| Update UX | Replace the automatic reload with a "New version available" toast that calls `SKIP_WAITING`. |
| Screenshots in manifest | Add `screenshots` for richer install UI on Android. |
| Share target | Optional `share_target` for receipts. |

## Guardrails for future PWA work

- Never add a navigation response to a cache.
- Never cache anything under `/portal`, `/admin`, `/settings`, `/api`, or `/auth`.
- Any new precache entry requires a `VERSION` bump and a test update.
- Do not add `vite-plugin-pwa` or Workbox without user approval; the current worker is
  intentionally dependency-free and small enough to audit.
