<?php

declare(strict_types=1);

namespace Krag\Karch\Tests;

use PHPUnit\Framework\TestCase;

/** Runs the real command, then uses the app through a real web server. */
class ServerTest extends TestCase
{
    public function test_from_an_empty_folder_to_a_working_section(): void
    {
        $folder = Project::make(false);
        $karch = function (string $words) use ($folder): string {
            exec("cd $folder && ".escapeshellarg(PHP_BINARY)." karch $words 2>&1", $out, $code);
            $this->assertSame(0, $code, implode("\n", $out));

            return implode("\n", $out);
        };
        $karch('add login');
        $karch('add crud products name:text price:int');
        $this->assertStringContainsString('0002_create_products', $karch('migrate'));
        $port = random_int(20000, 40000);
        $server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', "$folder/public", "$folder/public/index.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        for ($i = 0; $i < 50 && ! @fsockopen('127.0.0.1', $port); $i++) {
            usleep(100_000);
        }
        $cookie = '';
        $ask = function (string $path, array $form = []) use ($port, &$cookie): array {
            $body = file_get_contents("http://127.0.0.1:$port$path", false, stream_context_create(['http' => ['method' => $form ? 'POST' : 'GET', 'header' => ["Cookie: $cookie", 'Content-Type: application/x-www-form-urlencoded'], 'content' => http_build_query($form), 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 10]]));
            $head = implode("\n", $http_response_header);
            if (preg_match_all('/Set-Cookie: ([^;]+)/i', $head, $m)) {
                $cookie = end($m[1]);
            }
            preg_match('/_token" value="(\w+)/', (string) $body, $token);

            return ['status' => (int) explode(' ', $head)[1], 'body' => (string) $body, 'head' => $head, 'token' => $token[1] ?? ''];
        };
        try {
            $this->assertStringContainsString('It works', $ask('/')['body']);
            $this->assertStringContainsString('--main', $ask('/css/app.css')['body']);
            foreach (['/site/config.php', '/../site/config.php', '/%2e%2e/site/config.php', '/storage/app.sqlite', '/karch', '/.htaccess'] as $private) {
                $this->assertSame(404, $ask($private)['status'], $private);
            }
            $this->assertStringContainsString('Location: /login', $ask('/products')['head']);
            $before = $cookie;
            $page = $ask('/register');
            $planted = $cookie ?: $before;
            $this->assertSame(303, $ask('/register', ['_token' => $page['token'], 'name' => 'A', 'email' => 'a@example.com', 'password' => 'a long password'])['status']);
            $this->assertNotSame($planted, $cookie, 'The session number must change at login.');
            $page = $ask('/products/new');
            $this->assertSame(303, $ask('/products/new', ['_token' => $page['token'], 'name' => 'Teapot', 'price' => '900'])['status']);
            $this->assertStringContainsString('Teapot', $ask('/products')['body']);
            $signedIn = $cookie;
            $cookie = $planted;
            $this->assertSame(303, $ask('/products')['status'], 'The old session must be worthless.');
            $cookie = $signedIn;
            $this->assertStringContainsString('admin', $karch('role a@example.com admin'));
        } finally {
            proc_terminate($server);
            Project::remove($folder);
        }
    }
}
