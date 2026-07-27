# Livewire #10424 reproduction

Minimal reproduction for [livewire/livewire#10424](https://github.com/livewire/livewire/issues/10424): a 2xx Livewire update response with a **zero-byte body** is rendered into `showHtmlModal` as a completely blank full-screen error dialog, with a `SyntaxError: Unexpected end of JSON input` from `JSON.parse` in `sendRequest` and unhandled promise rejections.

This reproduces the **Livewire-side handling defect deterministically in any browser** — no iOS device needed. In the wild, iOS Safari 18+ manufactures these zero-byte 200s when it reuses a keep-alive connection that the server closed while the tab was suspended; here, a middleware plays Safari's role by returning `response('', 200)` for the first Livewire update POST in any 10-second window.

## Setup

Fresh `laravel new` + `composer require livewire/livewire`, plus three small files:

- [`app/Livewire/Counter.php`](app/Livewire/Counter.php) — a trivial counter component
- [`app/Http/Middleware/DropFirstLivewireUpdate.php`](app/Http/Middleware/DropFirstLivewireUpdate.php) — returns a zero-byte 200 for the first `livewire.update` POST in any 10s window (appended to the `web` group in [`bootstrap/app.php`](bootstrap/app.php))
- [`resources/views/repro.blade.php`](resources/views/repro.blade.php) — plain page rendering the component (no Vite build required)

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan serve   # or serve via Herd/Valet
```

## Steps

1. Open the page and click **+**.

   **Actual:** blank full-screen `#livewire-error` dialog; console shows `SyntaxError: Unexpected end of JSON input` at `JSON.parse` in `sendRequest`, plus unhandled promise rejections from the rejected action promises.

   **Expected:** an ok-response with a zero-byte body can never be a valid Livewire payload, so it should take the transport-failure path (ideally with one retry, since the request never produced a response) rather than being rendered into the error modal as an empty page.

2. Dismiss the modal and click **+** again within 10 seconds — it increments normally, mirroring the real-world pattern where only the first request after an idle gap rides the dead socket.

3. Wait 10+ seconds and click again — it fails again.

To make **every** click fail instead, replace the `Cache::add(...)` condition in the middleware with `true`.
