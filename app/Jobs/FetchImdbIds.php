<?php

namespace App\Jobs;

use App\Services\TmdbService;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Collects a show's IMDB ids once its page has been sent, and leaves them in the cache for the editor to pick up.
 */
class FetchImdbIds
{
    use Queueable;

    /**
     * @param  array<mixed>  $seasons
     */
    public function __construct(private readonly string $showId, private readonly array $seasons) {}

    public static function cacheKey(string $showId): string
    {
        return "imdb-ids:{$showId}";
    }

    public function handle(TmdbService $tmdb): void
    {
        try {
            Cache::put(self::cacheKey($this->showId), $tmdb->fetchImdbIds($this->showId, $this->seasons), now()->addWeek());
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
