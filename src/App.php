<?php

declare(strict_types=1);

namespace Krag\Karch;

use Krag\Sroute\Db;
use Krag\Sroute\HttpException;
use Krag\Sroute\Request;
use Krag\Sroute\Session;
use Krag\Sroute\Site;
use Krag\Sroute\SrouteException;

use function Krag\Sroute\redirect;

/** A Sroute site with a database, a login and the rest. Everything from Sroute works here too. */
class App extends Site
{
    private ?Auth $auth = null;

    private ?Cache $cache = null;

    private bool $ready = false;

    /** @param array<string, mixed> $config */
    public function __construct(string $folder, array $config = [])
    {
        parent::__construct($folder, $config + ['public' => "$folder/public"]);
        // App\Models\Product is site/models/Product.php.
        spl_autoload_register(function (string $class) use ($folder): void {
            if (preg_match('/^App\\\\Models\\\\(\w+)$/', $class, $m) && is_file($file = "$folder/site/models/$m[1].php")) {
                require_once $file;
            }
        });
        $this->guard('login', function (Request $request) {
            if ($this->auth()->user()) {
                return true;
            }
            if ($request->wantsJson() || $request->isJson()) {
                throw new HttpException(401, 'Please sign in first.');
            }
            if ($request->method === 'GET') {
                $_SESSION['_karch_wanted'] = $request->path.($request->query ? '?'.http_build_query($request->query) : '');
            }

            return redirect('/login');
        });
        $this->guard('guest', fn () => $this->auth()->user() ? redirect('/') : true);
        $this->views->filter('pages', fn ($pages) => $pages instanceof Pages ? $pages->links($this->request) : '');
    }

    /** Reads site/routes.php, where $app is this app. */
    public function routes(): static
    {
        $app = $this;
        require $this->folder.'/site/routes.php';

        return $this;
    }

    public function db(): Db
    {
        $db = parent::db();
        if (! $this->ready) {
            $this->ready = true;
            if ($db->pdo()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                $db->run('PRAGMA foreign_keys = ON');
                $db->run('PRAGMA busy_timeout = 5000');
            }
        }

        return $db;
    }

    public function auth(): Auth
    {
        return $this->auth ??= new Auth($this);
    }

    public function cache(): Cache
    {
        return $this->cache ??= new Cache((string) $this->setting('cache', $this->folder.'/storage/cache'));
    }

    public function tables(): Tables
    {
        return new Tables($this->db(), $this->folder.'/database');
    }

    public static function current(): self
    {
        $site = parent::current();

        return $site instanceof self ? $site : throw new SrouteException('This needs Karch. Use new Krag\Karch\App(...) instead of new Krag\Sroute\Site(...).');
    }

    /** The page someone wanted before they had to sign in. */
    public function wanted(string $otherwise = '/'): string
    {
        Session::start();
        $wanted = $_SESSION['_karch_wanted'] ?? $otherwise;
        unset($_SESSION['_karch_wanted']);

        return is_string($wanted) ? $wanted : $otherwise;
    }
}
