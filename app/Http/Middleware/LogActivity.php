<?php

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Records what signed-in users change, plus their dated searches and PDF downloads, for the super admin activity panel.
 */
class LogActivity
{
    /**
     * Form fields that must never be stored, matched by name: secrets and personal data such as the national ID at checkout.
     */
    private const SECRET_FIELDS = '/password|token|secret|code|card|cvc|cvv|iban|identity|gsm|phone|address|_method/i';

    /**
     * Read-only pages that are still worth recording.
     *
     * @var list<string>
     */
    private const LOGGED_PAGES = ['articles.archive', 'articles.archive.pdf'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $response = $next($request);
        // Login and registration sign the user in during this request.
        $user ??= $request->user();

        if ($user !== null && $this->shouldLog($request)) {
            ActivityLog::create([
                'user_id' => $user->id,
                'user_email' => $user->email,
                'action' => $request->route()->getName(),
                'method' => $request->method(),
                'path' => Str::limit($request->path(), 250),
                'status' => $response->getStatusCode(),
                'details' => $this->details($request),
                'ip' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 250),
            ]);
        }

        return $response;
    }

    private function shouldLog(Request $request): bool
    {
        $name = $request->route()?->getName();

        if ($name === null || str_starts_with($name, 'boost.')) {
            return false;
        }

        if (! $request->isMethodSafe()) {
            return true;
        }

        return in_array($name, self::LOGGED_PAGES, true) && ($name !== 'articles.archive' || $request->filled('q'));
    }

    /**
     * @return array{input?: array<string, mixed>, params?: array<string, mixed>}|null
     */
    private function details(Request $request): ?array
    {
        $input = Arr::where($request->except('_token'), fn (mixed $value, string $key): bool => ! preg_match(self::SECRET_FIELDS, $key));
        $params = array_map(
            fn (mixed $value): mixed => $value instanceof Model ? $value->getKey() : $value,
            $request->route()->parameters(),
        );

        return array_filter(['input' => $input, 'params' => $params]) ?: null;
    }
}
