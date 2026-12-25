<?php

declare(strict_types=1);

namespace Krag\Karch;

use Krag\Sroute\Db;
use Krag\Sroute\SrouteException;

/** Runs the files in database/ once each, in order. */
class Tables
{
    private readonly Schema $schema;

    public function __construct(private readonly Db $db, private readonly string $folder)
    {
        $this->schema = new Schema($db);
        $quoted = Names::quote($db, 'karch_tables');
        $db->run("CREATE TABLE IF NOT EXISTS $quoted (name VARCHAR(190) NOT NULL PRIMARY KEY, turn INTEGER NOT NULL)");
    }

    /** @return array<string, bool> file name, and whether it has run */
    public function status(): array
    {
        $done = array_column($this->db->all('SELECT name FROM karch_tables'), 'name');
        $files = array_map(fn ($f) => basename($f, '.php'), glob($this->folder.'/*.php') ?: []);
        sort($files);

        return array_combine($files, array_map(fn ($f) => in_array($f, $done, true), $files));
    }

    /** @return list<string> the files that ran */
    public function migrate(): array
    {
        $turn = 1 + (int) $this->db->value('SELECT MAX(turn) FROM karch_tables');
        $ran = [];
        foreach (array_keys(array_filter($this->status(), fn ($done) => ! $done)) as $name) {
            $this->run($name, 'up', fn () => $this->db->run('INSERT INTO karch_tables (name, turn) VALUES (?, ?)', [$name, $turn]));
            $ran[] = $name;
        }

        return $ran;
    }

    /** @return list<string> the files from the last migrate, undone */
    public function undo(): array
    {
        $last = $this->db->value('SELECT MAX(turn) FROM karch_tables');
        $names = $last === null ? [] : array_column($this->db->all('SELECT name FROM karch_tables WHERE turn = ? ORDER BY name DESC', [(int) $last]), 'name');
        foreach ($names as $name) {
            $this->run($name, 'down', fn () => $this->db->run('DELETE FROM karch_tables WHERE name = ?', [$name]));
        }

        return $names;
    }

    private function run(string $name, string $way, callable $note): void
    {
        $file = "$this->folder/$name.php";
        $steps = is_file($file) ? require $file : null;
        if (! is_array($steps) || ! is_callable($steps[$way] ?? null)) {
            throw new SrouteException("database/$name.php has no \"$way\" step.");
        }
        // MySQL saves every table change at once, so a transaction can't help there.
        if (Names::driver($this->db) === 'mysql') {
            $steps[$way]($this->schema);
            $note();
        } else {
            $this->db->together(function () use ($steps, $way, $note) {
                $steps[$way]($this->schema);
                $note();
            });
        }
    }
}
