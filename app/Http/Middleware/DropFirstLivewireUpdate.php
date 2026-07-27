<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class DropFirstLivewireUpdate
{
    /**
     * Plays the role of iOS Safari 18+: the first Livewire update POST in any
     * 10-second window resolves as HTTP 200 with a zero-byte body, mimicking a
     * request sent over a dead keep-alive socket.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('POST')
            && str_ends_with((string) $request->route()?->getName(), 'livewire.update')
            && Cache::add('dropped-livewire-update', 1, 10)) {
            return response('', 200, ['Content-Type' => 'application/json']);
        }

        return $next($request);
    }
}
