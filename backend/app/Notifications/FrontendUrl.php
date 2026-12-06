<?php

declare(strict_types=1);

namespace App\Notifications;

final class FrontendUrl
{
    /** @param  array<string, scalar|null>  $query */
    public static function to(string $path, array $query = []): string
    {
        $base = rtrim((string) config('app.frontend_url'), '/');
        $qs = $query === [] ? '' : '?'.http_build_query($query);

        return $base.'/'.ltrim($path, '/').$qs;
    }
}
