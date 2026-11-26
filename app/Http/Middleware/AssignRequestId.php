<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AssignRequestId
{
    /**
     * Give every web request one identifier.
     *
     * It groups the several audit rows a single action can write — completing a
     * visit writes the visit and its follow-up — and is echoed back as a response
     * header so a support conversation can be tied to the request that caused it.
     *
     * The logger also reads its presence to tell a real request from a console
     * run: there is no client to identify, so a console entry records no address.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->attributes->has('request_id')) {
            $request->attributes->set('request_id', (string) Str::uuid());
        }

        $response = $next($request);

        $response->headers->set('X-Request-Id', (string) $request->attributes->get('request_id'));

        return $response;
    }
}
