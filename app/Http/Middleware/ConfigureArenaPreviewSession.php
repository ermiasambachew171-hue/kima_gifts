<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ConfigureArenaPreviewSession
{
    public function __construct(private readonly Application $app) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->app->environment('local')
            && config('preview.arena') === true
            && in_array($request->server->get('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)) {
            // Arena embeds the HTTPS preview cross-site. CHIPS also allows browsers
            // blocking ordinary third-party cookies to retain this partitioned session.
            config()->set('session.secure', true);
            config()->set('session.same_site', 'none');
            config()->set('session.partitioned', true);
        }

        return $next($request);
    }
}
