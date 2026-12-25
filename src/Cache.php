<?php

declare(strict_types=1);

namespace Krag\Karch;

use Krag\Sroute\SrouteException;

/** Keeps things for a while, in files. */
class Cache
{
    public function __construct(private readonly string $folder) {}

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->change($key, fn ($value) => null, $default);
    }

    public function put(string $key, mixed $value, int $seconds): void
    {
        $this->change($key, fn () => [$value, time() + $seconds]);
    }

    public function forget(string $key): void
    {
        @unlink($this->file($key));
    }

    /** Gives the kept value, or makes it and keeps it. */
    public function remember(string $key, int $seconds, callable $make): mixed
    {
        $none = new \stdClass;
        $value = $this->get($key, $none);
        if ($value !== $none) {
            return $value;
        }
        $value = $make();
        $this->put($key, $value, $seconds);

        return $value;
    }

    /** Counts up by one and gives the new number. Safe when many visitors come at once. */
    public function count(string $key, int $seconds): int
    {
        $count = 0;
        $this->change($key, function ($value, $until) use (&$count, $seconds) {
            $count = (int) $value + 1;

            return [$count, $value === null ? time() + $seconds : $until];
        });

        return $count;
    }

    private function change(string $key, callable $work, mixed $default = null): mixed
    {
        $path = $this->file($key);
        if (! is_dir($this->folder) && ! @mkdir($this->folder, 0770, true) && ! is_dir($this->folder)) {
            throw new SrouteException("Karch can't write to $this->folder. Give the web server permission.");
        }
        if (random_int(1, 500) === 1) {
            $this->sweep();
        }
        $file = @fopen($path, 'c+');
        if ($file === false) {
            throw new SrouteException("Karch can't write to $this->folder. Give the web server permission.");
        }
        try {
            flock($file, LOCK_EX);
            $saved = json_decode((string) stream_get_contents($file), true);
            [$value, $until] = is_array($saved) && ($saved[1] ?? 0) > time() ? $saved : [null, 0];
            $new = $work($value, $until);
            if ($new !== null) {
                // Plain data only: unlike PHP's own format, JSON can't bring objects back to life.
                $json = json_encode($new, JSON_THROW_ON_ERROR);
                ftruncate($file, 0);
                rewind($file);
                fwrite($file, $json);
            }

            return $until > 0 ? $value : $default;
        } finally {
            fclose($file);
        }
    }

    /** Removes what has run out. */
    public function sweep(): void
    {
        foreach (glob($this->folder.'/*.json') ?: [] as $file) {
            $saved = json_decode((string) @file_get_contents($file), true);
            if (! is_array($saved) || ($saved[1] ?? 0) < time()) {
                @unlink($file);
            }
        }
    }

    private function file(string $key): string
    {
        return $this->folder.'/'.hash('sha256', $key).'.json';
    }
}
