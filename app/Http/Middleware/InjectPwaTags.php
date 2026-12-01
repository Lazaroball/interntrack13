<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/**
 * Most pages have their own <head>, so the phone app (PWA) tags
 * are added here once instead of in every view.
 */
class InjectPwaTags
{
    public function handle(Request $request, Closure $next): BaseResponse
    {
        $response = $next($request);

        if (! $response instanceof Response
            || ! str_contains((string) ($response->headers->get('Content-Type') ?? 'text/html'), 'text/html')) {
            return $response;
        }

        $html = (string) $response->getContent();
        $head = stripos($html, '</head>');
        $body = strripos($html, '</body>');

        // Skip partial HTML such as AJAX fragments.
        if ($head === false || $body === false || $body < $head) {
            return $response;
        }

        // Insert at the end first so the earlier position stays correct.
        $html = substr_replace($html, view('pwa.install')->render(), $body, 0);
        $html = substr_replace($html, view('pwa.head')->render(), $head, 0);

        $original = $response->original;
        $response->setContent($html);
        $response->original = $original;

        return $response;
    }
}
