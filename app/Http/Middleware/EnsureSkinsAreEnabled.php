<?php

namespace App\Http\Middleware;

use App\Settings\SkinSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// the routes of the skins of the names, refused while the skins are turned off in the admin (SkinSettings::$enabled)
class EnsureSkinsAreEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(app(SkinSettings::class)->enabled, Response::HTTP_FORBIDDEN, __('server.skins.disabled'));

        return $next($request);
    }
}
