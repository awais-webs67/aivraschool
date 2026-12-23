<?php

namespace App\Support;

use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Whether the database is behind the code (new version uploaded, "Run updates" not pressed yet).
 */
class DatabaseStatus
{
    protected static ?array $pending = null;

    /** @return list<string> migration names not run yet */
    public static function pending(): array
    {
        if (static::$pending !== null) {
            return static::$pending;
        }

        // Once the database is up to date for this set of migration files, remember it (in the file cache, so
        // no database query): every page used to ask information_schema and the migrations table.
        $key = static::cacheKey();
        if (Cache::store('file')->get($key)) {
            return static::$pending = [];
        }

        try {
            $migrator = app(Migrator::class);

            if (! $migrator->repositoryExists()) {
                return static::$pending = ['(migrations table missing — import database/skooline.sql first)'];
            }

            $pending = array_values(array_diff(array_keys($migrator->getMigrationFiles([database_path('migrations')])), $migrator->getRepository()->getRan()));
            if ($pending === []) {
                Cache::store('file')->forever($key, true);
            }

            return static::$pending = $pending;
        } catch (Throwable) {
            return static::$pending = [];
        }
    }

    public static function isOutdated(): bool
    {
        return static::pending() !== [];
    }

    /** Forget the answer (after running updates, or when the database was restored from a backup). */
    public static function forget(): void
    {
        static::$pending = null;
        Cache::store('file')->forget(static::cacheKey());
    }

    protected static function cacheKey(): string
    {
        $files = glob(database_path('migrations/*.php')) ?: [];

        return 'database-up-to-date:'.md5(implode('|', array_map('basename', $files)));
    }
}
