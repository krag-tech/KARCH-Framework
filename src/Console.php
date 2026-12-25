<?php

declare(strict_types=1);

namespace Krag\Karch;

use Krag\Sroute\SrouteException;

/** The "karch" command. */
class Console
{
    public function __construct(private readonly string $folder) {}

    /** @param list<string> $words */
    public function run(array $words): int
    {
        [$command, $what, $name] = $words + ['help', '', ''];
        try {
            match (true) {
                $command === 'new' => $this->new($what),
                $command === 'add' && $what === 'login' => $this->made(fn (Maker $m) => $m->login(), "Next: ./karch migrate, then open /register"),
                $command === 'add' && $what === 'crud' => $this->made(fn (Maker $m) => $m->crud($name, array_slice($words, 3)), "Next: ./karch migrate, then open /$name".(is_file("$this->folder/site/pages/login.php") ? '' : "\nIt asks visitors to sign in, so also run: ./karch add login")),
                $command === 'add' && $what === 'page' => $this->made(fn (Maker $m) => $m->page($name), "Open /$name"),
                $command === 'add' && $what === 'table' => $this->made(fn (Maker $m) => $m->table($name), 'Describe the columns in that file, then run: ./karch migrate'),
                $command === 'migrate' => $this->list($this->app()->tables()->migrate(), 'made', 'Everything is up to date.'),
                $command === 'undo' => $this->list($this->app()->tables()->undo(), 'undone', 'There is nothing to undo.'),
                $command === 'tables' => $this->tables(),
                $command === 'role' => $this->role($what, $name),
                $command === 'start' => $this->start((int) ($what ?: 8000)),
                $command === 'test' => $this->test(),
                default => $this->help(),
            };

            return $command === 'help' || $command === '--help' || $command !== '' && $this->known($command, $what) ? 0 : 1;
        } catch (SrouteException|\PDOException $e) {
            fwrite(STDERR, $this->color($e->getMessage(), 31)."\n");

            return 1;
        }
    }

    private function known(string $command, string $what): bool
    {
        return in_array($command, ['new', 'migrate', 'undo', 'tables', 'role', 'start', 'test'], true) || ($command === 'add' && in_array($what, ['login', 'crud', 'page', 'table'], true));
    }

    private function app(): App
    {
        if (! is_file("$this->folder/site/routes.php")) {
            throw new SrouteException('Run this in a Karch project. Start one with: vendor/bin/karch new');
        }

        return new App($this->folder);
    }

    private function new(string $what): void
    {
        if ($what !== '') {
            throw new SrouteException('Make a folder, go into it, run "composer require krag/karch", then "vendor/bin/karch new".');
        }
        $this->made(fn (Maker $m) => $m->start(), 'Next: ./karch start');
    }

    /** @param callable(Maker): void $work */
    private function made(callable $work, string $next): void
    {
        $work($maker = new Maker($this->folder));
        foreach ($maker->made as $file) {
            echo $this->color('made', 32)."  $file\n";
        }
        echo "\n$next\n";
    }

    /** @param list<string> $names */
    private function list(array $names, string $word, string $none): void
    {
        foreach ($names as $name) {
            echo $this->color($word, 32)."  $name\n";
        }
        echo $names ? '' : "$none\n";
    }

    private function tables(): void
    {
        foreach ($this->app()->tables()->status() as $name => $done) {
            echo $this->color($done ? 'made   ' : 'waiting', $done ? 32 : 33)."  $name\n";
        }
    }

    private function role(string $email, string $role): void
    {
        if ($email === '' || ! preg_match('/^[a-z]{2,20}$/D', $role)) {
            throw new SrouteException('Write: ./karch role someone@example.com admin');
        }
        $app = $this->app();
        $app->db();
        if (table('users')->where('email', mb_strtolower($email))->update(['role' => $role]) === 0) {
            throw new SrouteException("There is no user with that email, or they already are \"$role\".");
        }
        echo "$email is now \"$role\".\n";
    }

    private function start(int $port): void
    {
        echo "Open http://localhost:$port  (Ctrl+C stops it). For your own computer only.\n";
        passthru(escapeshellarg(PHP_BINARY)." -S localhost:$port -t ".escapeshellarg("$this->folder/public").' '.escapeshellarg("$this->folder/public/index.php"));
    }

    private function test(): void
    {
        $phpunit = "$this->folder/vendor/bin/phpunit";
        if (! is_file($phpunit)) {
            throw new SrouteException('First run: composer require --dev phpunit/phpunit');
        }
        passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg($phpunit).' '.escapeshellarg("$this->folder/tests"), $code);
        if ($code !== 0) {
            exit($code);
        }
    }

    private function help(): void
    {
        echo <<<'TEXT'
        Karch

          new                              start a project in this folder
          start [port]                     run it on your computer

          add login                        sign in, sign up, change password
          add crud products name:text price:int about:long?
                                           a whole section: list, search, add, change, delete
          add page about                   one page
          add table orders                 an empty table file

          migrate                          make the tables in database/
          undo                             undo the last migrate
          tables                           show which tables are made
          role someone@example.com admin   change what a user may do
          test                             run the tests

        Kinds of fields: text email long int number date bool. End with ? if it may be empty.

        TEXT;
    }

    private function color(string $text, int $code): string
    {
        return stream_isatty(STDOUT) && getenv('NO_COLOR') === false ? "\033[{$code}m$text\033[0m" : $text;
    }
}
