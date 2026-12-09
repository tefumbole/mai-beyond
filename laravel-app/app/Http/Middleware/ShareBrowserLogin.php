<?php

namespace App\Http\Middleware;

use App\Support\SiteSession;

class ShareBrowserLogin
{
    public function handle($request, $next)
    {
        $shared = SiteSession::apply($request->getHost());
        $response = $next($request);
        if ($response instanceof \Symfony\Component\HttpFoundation\Response) {
            SiteSession::dropShared($response);
            if ($shared) {
                SiteSession::keep($request, $response);
                SiteSession::dropHostOnly($response);
            }
        }

        return $response;
    }
}
