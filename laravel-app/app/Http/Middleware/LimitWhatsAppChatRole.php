<?php

namespace App\Http\Middleware;

use App\Services\WhatsApp\WhatsAppChatAccess;
use Closure;

/**
 * A scanned WhatsApp login stays inside chats.
 */
class LimitWhatsAppChatRole
{
    public function handle($request, Closure $next)
    {
        $user = $request->user();
        $access = app(WhatsAppChatAccess::class);
        if (! $user || (! $access->holds($user) && ! $access->sessionLimited())) {
            return $next($request);
        }
        if (\App\Support\MaiHost::isMainSite($request) && ! $this->backOffice($request)) {
            return $next($request);
        }
        $path = trim($request->path(), '/');
        if ((int) $user->role_id !== 1 && strpos($path, 'admin/whatsapp') === 0) {
            $target = '/whatsapp-mai/inbox';
            $query = $request->getQueryString();
            if ($query && $request->isMethod('get') && strpos($path, 'admin/whatsapp/chats') === 0) {
                $target .= '?'.$query;
            }

            return redirect($target);
        }
        if ($this->allowed($path)) {
            return $next($request);
        }
        if ((int) $user->role_id !== 1 || \App\Support\MaiHost::is($request)) {
            return redirect('/whatsapp-mai/inbox');
        }

        return redirect()->route('whatsapp.chats');
    }

    protected function backOffice($request)
    {
        $path = trim($request->path(), '/');

        return $path === 'admin'
            || $path === 'dashboard'
            || strpos($path, 'admin/') === 0
            || strpos($path, 'dashboard/') === 0;
    }

    protected function allowed($path)
    {
        if ($path === 'logout' || $path === 'login') {
            return true;
        }
        if (strpos($path, 'admin/whatsapp/chats') === 0) {
            return true;
        }
        if (strpos($path, 'whatsapp-mai') === 0) {
            return true;
        }
        if (preg_match('#^admin/whatsapp/conversations/[0-9]+/(enable-ai|takeover)$#', $path)) {
            return true;
        }
        if ($path === 'admin/whatsapp/brief' || preg_match('#^admin/whatsapp/brief/[0-9]+(/delete)?$#', $path)) {
            return true;
        }

        return false;
    }
}
