<?php

declare(strict_types=1);

namespace Krag\Karch;

use Krag\Sroute\Db;
use Krag\Sroute\SrouteException;

final class Names
{
    public static function quote(Db $db, string $name): string
    {
        self::check($name);
        $q = self::driver($db) === 'mysql' ? '`' : '"';

        return $q.$name.$q;
    }

    public static function check(string $name): string
    {
        if (! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]{0,62}$/D', $name)) {
            throw new SrouteException("\"$name\" is not a safe table or column name.");
        }

        return $name;
    }

    public static function driver(Db $db): string
    {
        return (string) $db->pdo()->getAttribute(\PDO::ATTR_DRIVER_NAME);
    }

    /** products gives Product, order_items gives OrderItem. */
    public static function model(string $table): string
    {
        $words = explode('_', self::check($table));
        $last = (string) array_pop($words);
        $last = match (true) {
            (bool) preg_match('/ies$/', $last) => substr($last, 0, -3).'y',
            (bool) preg_match('/(ss|sh|ch|x|z)es$/', $last) => substr($last, 0, -2),
            (bool) preg_match('/[^s]s$/', $last) => substr($last, 0, -1),
            default => $last,
        };

        return implode('', array_map('ucfirst', [...$words, $last]));
    }
}
