<?php

declare(strict_types=1);

namespace App\Modules\Core\Http\Middleware;

use App\Modules\Auth\Models\User;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Symfony\Component\HttpFoundation\Response;

/**
 * Where a request's time went, for Admins only: the browser's Network tab shows
 * the `Server-Timing` header (whole request, database, number of queries), so a
 * slow screen on the live site can be measured instead of guessed. Nothing is
 * stored; nobody else gets the header.
 */
final class AddServerTiming
{
    private static int $queries = 0;

    private static float $database = 0.0;

    /** One listener per event dispatcher (tests run many requests, and apps, in one process). */
    private static ?int $listeningOn = null;

    public function handle(Request $request, Closure $next): Response
    {
        $started = microtime(true);
        self::$queries = 0;
        self::$database = 0.0;

        $events = Event::getFacadeRoot();

        if (self::$listeningOn !== spl_object_id($events)) {
            self::$listeningOn = spl_object_id($events);
            Event::listen(QueryExecuted::class, static function (QueryExecuted $query): void {
                self::$queries++;
                self::$database += $query->time;
            });
        }

        /** @var Response $response */
        $response = $next($request);

        $user = $request->user();

        if ($user instanceof User && $user->isGlobalAdmin()) {
            $response->headers->set('Server-Timing', sprintf(
                'app;dur=%.1f;desc="Whole request", db;dur=%.1f;desc="Database, %d queries"',
                (microtime(true) - $started) * 1000,
                self::$database,
                self::$queries,
            ));
        }

        return $response;
    }
}
