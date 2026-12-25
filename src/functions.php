<?php

declare(strict_types=1);

namespace Krag\Karch;

use Krag\Sroute\HttpException;
use Krag\Sroute\Request;

/** Starts a query on a table that has no model. */
function table(string $name): Query
{
    return new Query(App::current()->db(), $name);
}

/** The person who is signed in, or null. */
function user(): ?Model
{
    return App::current()->auth()->user();
}

function auth(): Auth
{
    return App::current()->auth();
}

function cache(): Cache
{
    return App::current()->cache();
}

/** Keeps a file sent in a form. Gives its address, or null when none was sent. */
function upload(string $field, string $kind = 'image', int $megabytes = 5): ?string
{
    $app = App::current();

    return Upload::save($_FILES[$field] ?? null, $field, (string) $app->setting('public'), $kind, $megabytes);
}

/** A guard that lets each visitor in a few times: $app->guard('slow', limit(5, 60)) */
function limit(int $times, int $seconds): callable
{
    // Counts per guard, not per address, so /item/1 and /item/2 share one limit.
    $at = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0];
    $name = ($at['file'] ?? '').':'.($at['line'] ?? '');

    return function (Request $request) use ($times, $seconds, $name): bool {
        $who = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (App::current()->cache()->count("limit:$name|$who", $seconds) > $times) {
            throw new HttpException(429, 'Too many tries. Wait a little and try again.', ['Retry-After' => (string) $seconds]);
        }

        return true;
    };
}
