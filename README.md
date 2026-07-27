# Livewire #10424 — blank error modal when an update request returns an empty 200

This is a minimal, clone-and-run reproduction for [livewire/livewire#10424](https://github.com/livewire/livewire/issues/10424).

## Background: what the bug is

Every Livewire action is a `fetch()` POST to Livewire's update endpoint, and the response is always a JSON payload. That means a response with HTTP status 200 but a **completely empty body** can never be a valid Livewire response — something between the browser and the application swallowed it.

This genuinely happens in production. iOS Safari 18+ has a network regression: when it sends a POST over a pooled keep-alive connection that the server quietly closed while the tab was suspended (screen locked, tab backgrounded, Safari closed and reopened), it does not retry the request the way Chrome, Firefox, and Safari 17 do. Instead, `fetch()` resolves successfully with a **200 status and a zero-byte body**. Because Livewire's whole protocol is POST-based, Livewire apps are disproportionately affected: the first tap after a phone comes back from idle is the one that rides the dead socket.

When Livewire's JavaScript receives that empty response, here is what happens (all in `sendRequest` in `js/request/index.js`):

1. The `fetch()` promise resolves, so Livewire's network-failure handling never runs.
2. `response.text()` returns `""`.
3. The response is `ok` (status 200), so the error-response branch is skipped too.
4. `JSON.parse("")` throws `SyntaxError: Unexpected end of JSON input`.
5. The catch block treats this as "the server sent back an error page" and calls `showHtmlModal(responseBody)` — but the body is empty, so the user sees a **completely blank full-screen dialog**. No information for the user, nothing diagnostic for the developer.
6. The pending action promises are rejected with nothing catching them, so the console also fills with unhandled promise rejection noise.

The point of this reproduction: **the mishandling is a Livewire-side defect that can be triggered deterministically in any browser** — no iOS device, no waiting for a socket to die. We simply make the server return exactly what Safari manufactures: an empty 200.

## What's in this repo

A fresh `laravel new` plus `composer require livewire/livewire`, with three small additions:

- **[`app/Livewire/Counter.php`](app/Livewire/Counter.php)** — the most trivial possible component: a counter with an `increment` action on a `+` button.
- **[`app/Http/Middleware/DropFirstLivewireUpdate.php`](app/Http/Middleware/DropFirstLivewireUpdate.php)** — this plays the role of iOS Safari. For the **first** Livewire update POST in any 10-second window, it returns `response('', 200)` — an empty 200 — instead of letting the request through. Every other request passes through normally. It is appended to the `web` middleware group in [`bootstrap/app.php`](bootstrap/app.php).
- **[`resources/views/repro.blade.php`](resources/views/repro.blade.php)** — a plain HTML page that renders the counter. Livewire injects its own assets, so there is no Vite build step.

The 10-second window (a `Cache::add` with a 10s TTL) is there to mimic the real-world pattern: in production only the *first* request after an idle gap fails, and an immediate retry succeeds because the browser has replaced the dead connection by then.

## Running it

```bash
git clone https://github.com/austincarpenter/livewire-10424
cd livewire-10424
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan serve
```

Then open http://localhost:8000 (or serve it with Herd/Valet — anything works).

## Reproducing the bug

Open the browser dev tools console first, then:

1. **Click the `+` button.**

   What you'll see: the counter does not increment. Instead, a **blank full-screen dialog** (Livewire's `#livewire-error` modal, normally used to display a server error page) covers the viewport, showing nothing at all. The console logs `SyntaxError: Unexpected end of JSON input` thrown by `JSON.parse` in `sendRequest`, followed by unhandled promise rejections. The network tab confirms the update POST returned status 200 with a response size of 0 bytes.

2. **Press Escape (or click the ✕) to dismiss the modal, then click `+` again within 10 seconds.**

   The counter increments normally — this request passed through the middleware untouched. This mirrors the production behaviour where only the first request after idle fails.

3. **Wait 10+ seconds and click `+` again.**

   The blank modal is back — a new 10-second window has started.

If you'd rather have **every** click fail instead of one per window, open the middleware and replace the whole `Cache::add(...)` condition with `true`.

## Expected behaviour

An ok-status response with a zero-byte body can never be a valid Livewire payload, so it should be treated as a **transport failure** (the same path taken when `fetch()` itself rejects) rather than rendered into the error modal as an empty page. Ideally Livewire would retry once before failing: the request never produced a response, so a single retry cannot double-execute anything, and it would transparently fix this entire class of failure for every Livewire app running on iOS.
