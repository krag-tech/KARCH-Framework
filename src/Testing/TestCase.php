<?php

declare(strict_types=1);

namespace Krag\Karch\Testing;

use Krag\Karch\App;
use Krag\Karch\Model;
use Krag\Sroute\Request;
use Krag\Sroute\Response;
use Krag\Sroute\Session;

/** Tests pages without a web server, on an empty database kept in memory. */
abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    protected App $app;

    protected ?Response $response = null;

    /** The project's folder. */
    protected function folder(): string
    {
        return (string) getcwd();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION = $_FILES = [];
        $cache = sys_get_temp_dir().'/karch-test-'.bin2hex(random_bytes(6));
        $this->app = (new App($this->folder(), ['debug' => true, 'database' => ['dsn' => 'sqlite::memory:'], 'cache' => $cache]))->routes();
        $this->app->tables()->migrate();
    }

    protected function tearDown(): void
    {
        $cache = (string) $this->app->setting('cache');
        array_map('unlink', glob("$cache/*") ?: []);
        is_dir($cache) && rmdir($cache);
        parent::tearDown();
    }

    /** Opens a page. */
    protected function visit(string $address, bool $json = false): static
    {
        return $this->ask('GET', $address, [], $json);
    }

    /** Sends a form, with its token.
     * @param array<string, mixed> $fields */
    protected function send(string $address, array $fields = [], string $method = 'POST'): static
    {
        return $this->ask($method, $address, $fields + ['_token' => Session::token()]);
    }

    /** @param array<string, mixed> $body */
    protected function ask(string $method, string $address, array $body = [], bool $json = false): static
    {
        $parts = parse_url($address);
        parse_str($parts['query'] ?? '', $query);
        // Every request starts fresh, as it does on a server.
        $this->app->auth()->forget();
        $this->response = $this->app->handle(new Request($method, $parts['path'] ?? '/', $query, $body, ['accept' => $json ? 'application/json' : 'text/html', 'host' => 'localhost']));

        return $this;
    }

    protected function signIn(Model $user): static
    {
        $this->app->auth()->enter($user);

        return $this;
    }

    /** Goes where the last answer pointed. */
    protected function follow(): static
    {
        $this->assertArrayHasKey('Location', $this->response->headers ?? [], 'The last page didn\'t send anyone anywhere.');

        return $this->visit($this->response->headers['Location']);
    }

    protected function sees(string $text): static
    {
        $this->assertStringContainsString(htmlspecialchars($text, ENT_QUOTES), $this->response->body ?? '');

        return $this;
    }

    protected function misses(string $text): static
    {
        $this->assertStringNotContainsString(htmlspecialchars($text, ENT_QUOTES), $this->response->body ?? '');

        return $this;
    }

    protected function gets(int $status): static
    {
        $this->assertSame($status, $this->response?->status, strip_tags(substr($this->response->body ?? '', 0, 400)));

        return $this;
    }

    protected function goesTo(string $address): static
    {
        $this->assertSame($address, $this->response->headers['Location'] ?? null);

        return $this;
    }
}
