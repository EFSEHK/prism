<?php

namespace App\Http\Middleware;

use App\Support\AuditRedactor;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class LogAllRequests
{
    /**
     * Routes you want to skip logging.
     */
    protected $exceptRoutes = [
        'login',
        'register',
        'password/reset',
        'password/email',
        'password/confirm',
        'sanctum/csrf-cookie',
    ];

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next)
    {
        // Check if current request should be skipped
        foreach ($this->exceptRoutes as $route) {
            if ($request->is($route)) {
                return $next($request); // Skip logging
            }
        }

        // Prepare to capture queries
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = [
                'sql' => $query->sql,
                'bindings' => $query->bindings,
                'time' => $query->time,
            ];
        });

        // Let the request proceed (this triggers DB queries)
        $response = $next($request);

        $input = AuditRedactor::redact($request->all());
        foreach ($input as $key => $value) {
            if ($value instanceof UploadedFile) {
                $input[$key] = [
                    'name' => $value->getClientOriginalName(),
                    'size' => $value->getSize(),
                    'mime' => $value->getMimeType(),
                ];
            }
        }

        $loggedQueries = [];
        foreach ($queries as $query) {
            $loggedQueries[] = [
                'sql' => $query['sql'],
                'bindings' => '[redacted]',
                'time' => $query['time'],
            ];
        }

        activity('Frontend Request')
            ->causedBy(Auth::check() ? Auth::user() : null)
            ->withProperties([
                'method' => $request->method(),
                'url' => $this->safeUrl($request),
                'input' => $input,
                'status' => $response->getStatusCode(),
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'query' => $loggedQueries,
            ])
            ->log('Request made');

        return $response;
    }

    private function safeUrl(Request $request): string
    {
        $parts = parse_url($request->fullUrl());
        if ($parts === false) {
            return $request->url();
        }

        $query = [];
        if (! empty($parts['query'])) {
            parse_str($parts['query'], $query);
            $query = AuditRedactor::redact($query);
        }

        $url = ($parts['scheme'] ?? 'http').'://'.($parts['host'] ?? 'localhost');
        if (! empty($parts['port'])) {
            $url .= ':'.$parts['port'];
        }
        $url .= $parts['path'] ?? '';
        if ($query !== []) {
            $url .= '?'.http_build_query($query);
        }

        return $url;
    }
}
