<?php

declare(strict_types=1);

namespace App\Support;

class MemoryLimit
{
    /** Raises PHP's memory limit for a heavy task. Never lowers it; hosting may refuse. */
    public static function atLeast(int $megabytes): void
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));

        if ($limit > 0 && $limit < $megabytes * 1024 * 1024) {
            @ini_set('memory_limit', $megabytes.'M');
        }
    }
}
