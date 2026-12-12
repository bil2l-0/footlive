<?php

namespace App\Http\Middleware;


use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class TrackVisitors
{
    public function handle(Request $request, Closure $next): Response
    {
        // Track public page visits only.
        if (
            !$request->isMethod('GET') ||
            $request->is('admin/*') ||
            $request->is('api/*')
        ) {
            return $next($request);
        }

        $visitorId = $request->cookie('footlive_visitor_id');

        if (!$visitorId || !Str::isUuid($visitorId)) {
            $visitorId = (string) Str::uuid();
        }

        DB::table('visitors')->updateOrInsert(
            ['visitor_id' => $visitorId],
            [
                'last_activity' => now(),
                'updated_at' => now(),
            ]
        );

        $response = $next($request);

        return $response->cookie(
            'footlive_visitor_id',
            $visitorId,
            60 * 24 * 365,
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            'lax'
        );
    }
}
