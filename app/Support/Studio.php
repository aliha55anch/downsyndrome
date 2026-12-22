<?php

namespace App\Support;

/**
 * The activity editor is shared by administrators and doctors. These helpers keep its links and
 * layout inside whichever portal the request came from.
 */
class Studio
{
    public static function isDoctor(): bool
    {
        return (bool) request()->route()?->named('doctor.*');
    }

    public static function route(string $name, mixed $parameters = []): string
    {
        return route((self::isDoctor() ? 'doctor.' : 'admin.').$name, $parameters);
    }

    public static function layout(): string
    {
        return self::isDoctor() ? 'layouts.doctor-studio' : 'layouts.admin';
    }
}
