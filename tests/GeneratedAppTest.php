<?php

declare(strict_types=1);

namespace Krag\Karch\Tests;

use App\Models\Product;
use App\Models\User;
use Krag\Karch\Maker;
use Krag\Karch\Testing\TestCase;
use Krag\Sroute\SrouteException;

use function Krag\Karch\limit;
use function Krag\Karch\table;

/** Uses the app that the generators write. */
class GeneratedAppTest extends TestCase
{
    private static string $project;

    public static function setUpBeforeClass(): void
    {
        self::$project = Project::make();
    }

    public static function tearDownAfterClass(): void
    {
        Project::remove(self::$project);
    }

    protected function folder(): string
    {
        return self::$project;
    }

    protected function setUp(): void
    {
        ini_set('error_log', '/dev/null');
        parent::setUp();
    }

    private function join(string $email = 'nimal@example.com'): User
    {
        $this->send('/register', ['name' => 'Nimal', 'email' => $email, 'password' => 'a long password'])->gets(303);

        return User::where('email', strtolower($email))->first();
    }

    public function test_private_pages_ask_for_a_login_and_then_go_on(): void
    {
        foreach (['/products', '/products/new', '/products/1/edit', '/password'] as $page) {
            $this->visit($page)->gets(303)->goesTo('/login');
        }
        $this->send('/products/1/delete')->goesTo('/login');
        $this->visit('/products', json: true)->gets(401);
        $this->join();
        $this->send('/logout')->goesTo('/login');
        $this->visit('/products?q=a')->goesTo('/login');
        $this->send('/login', ['email' => 'NIMAL@example.com', 'password' => 'a long password'])->goesTo('/products?q=a');
        $this->follow()->gets(200);
        $this->visit('/login')->goesTo('/');
    }

    public function test_the_whole_section_works(): void
    {
        $this->join();
        $this->visit('/products')->sees('Nothing here yet.');
        $this->send('/products/new', ['name' => '<b>Teapot', 'price' => '2400.50', 'stock' => '3', 'about' => '', 'sold_on' => '2026-02-03', 'featured' => '1', 'id' => '99', 'created_at' => 'x'])->goesTo('/products');
        $this->follow()->sees('Saved.')->sees('<b>Teapot')->sees('2,400.50')->sees('3 Feb 2026')->sees('Yes');
        $p = Product::all()[0];
        $this->assertSame([1, true, 3, null], [$p->id, $p->featured, $p->stock, $p->about]);
        $this->assertNotNull($p->created_at);
        $this->visit('/products/1/edit')->sees('<b>Teapot');
        $this->send('/products/1/edit', ['name' => 'Lamp', 'price' => '10', 'stock' => '0'])->goesTo('/products');
        $this->assertSame(['Lamp', false, 0, null], [Product::find(1)->name, Product::find(1)->featured, Product::find(1)->stock, Product::find(1)->sold_on]);
        $this->visit('/products/2/edit')->gets(404);
        $this->send('/products/1/delete')->goesTo('/products');
        $this->assertSame(0, Product::query()->count());
    }

    public function test_mistakes_go_back_with_what_was_typed(): void
    {
        $this->join();
        $this->send('/products/new', ['name' => '', 'price' => 'cheap', 'stock' => '1.5', 'about' => 'typed "this"', 'sold_on' => '2026-02-30'])->goesTo('/products/new');
        $this->follow()->sees('Name is needed.')->sees('Price must be a number.')->sees('Stock must be a whole number.')->sees('Sold on is not a valid date.')->sees('typed "this"');
        $this->assertSame(0, Product::query()->count());
        $this->ask('POST', '/products/new', ['name' => 'x'])->gets(419);
    }

    public function test_searching_and_pages(): void
    {
        $this->join();
        for ($i = 1; $i <= 45; $i++) {
            Product::create(['name' => $i === 7 ? '100% cotton' : "Item no $i", 'price' => 1, 'stock' => 1]);
        }
        $this->visit('/products')->sees('Page 1 of 3')->sees('Item no 45')->misses('Item no 25');
        $this->visit('/products?page=3&q=Item')->sees('Item no 1')->sees('Page 3 of 3');
        $this->assertStringContainsString('page=2&amp;q=Item', $this->response->body);
        foreach (['0', '-5', '999', 'x', '1e9'] as $page) {
            $this->visit("/products?page=$page")->gets(200);
        }
        $this->visit('/products?page[]=1&q[]=x')->gets(200);
        $this->visit('/products?q=100%25')->sees('cotton')->misses('Item no');
        $this->visit('/products?q=%25')->sees('cotton')->misses('Item no');
        $this->visit("/products?q=' OR 1=1 --")->sees('Nothing here yet.');
        $json = json_decode($this->visit('/products?page=2', json: true)->response->body, true);
        $this->assertSame([20, 2, 45], [count($json['items']['items']), $json['items']['page'], $json['items']['total']]);
    }

    public function test_the_login_gives_nothing_away_and_slows_guessing(): void
    {
        $this->join();
        $this->send('/logout');
        foreach (['nobody@example.com', 'nimal@example.com'] as $email) {
            $this->send('/login', ['email' => $email, 'password' => 'wrong wrong'])->goesTo('/login');
            $this->follow()->sees('That email and password don\'t match.')->misses('wrong wrong');
        }
        for ($i = 0; $i < 5; $i++) {
            $this->send('/login', ['email' => 'nimal@example.com', 'password' => "guess $i ......"]);
        }
        $this->send('/login', ['email' => 'nimal@example.com', 'password' => 'a long password']);
        $this->follow()->sees('Too many tries.');
        $this->visit('/products')->goesTo('/login');
    }

    public function test_accounts(): void
    {
        $user = $this->join('Nimal@Example.com');
        $this->assertSame(['nimal@example.com', 'user'], [$user->email, $user->role]);
        $this->assertTrue(password_verify('a long password', $user->password));
        $this->assertStringNotContainsString('password', (string) json_encode($user));
        $this->send('/logout');
        $this->send('/register', ['name' => 'X', 'email' => 'nimal@example.com', 'password' => 'another password']);
        $this->follow()->sees('There is already an account');
        $this->send('/register', ['name' => 'X', 'email' => 'x@example.com', 'password' => 'short']);
        $this->follow()->sees('10 to 72 letters');
        $this->send('/register', ['name' => 'X', 'email' => 'x@example.com', 'password' => 'long enough pw', 'role' => 'admin']);
        $this->assertSame('user', User::where('email', 'x@example.com')->first()->role);
        $this->expectException(SrouteException::class);
        $user->update(['role' => 'admin']);
    }

    public function test_a_new_password_signs_other_devices_out(): void
    {
        $user = $this->join();
        $other = $_SESSION;
        $this->send('/password', ['current_password' => 'nope', 'password' => 'a newer password']);
        $this->follow()->sees('isn\'t your current password');
        $this->send('/password', ['current_password' => 'a long password', 'password' => 'a newer password'])->goesTo('/password');
        $this->visit('/products')->gets(200);
        $_SESSION = $other;
        $this->visit('/products')->goesTo('/login');
        $_SESSION['_karch_user'] = [$user->id, ''];
        $this->visit('/products')->goesTo('/login');
    }

    public function test_limits(): void
    {
        $this->app->guard('slow', limit(2, 60));
        $this->app->get('/slow/{n}', fn (string $n) => "ok $n")->guard('slow');
        $this->visit('/slow/1')->gets(200);
        $this->visit('/slow/2')->gets(200);
        $this->visit('/slow/3')->gets(429);
    }

    public function test_generators_refuse_unsafe_or_double_names(): void
    {
        $maker = new Maker(self::$project);
        $before = file_get_contents(self::$project.'/site/routes.php');
        foreach ([['products', ['a:text']], ['users', ['a:text']], ['Bad', ['a:text']], ['../x', ['a:text']], ['a;b', ['a:text']], ['things', []], ['things', ['a']], ['things', ['a:text;']], ['things', ['a:blob']], ['things', ["a'b:text"]], ['things', ['a:text', 'a:int']], ['things', ['id:int']]] as [$name, $fields]) {
            try {
                $maker->crud($name, $fields);
                $this->fail("$name ".implode(' ', $fields));
            } catch (SrouteException) {
                $this->addToAssertionCount(1);
            }
        }
        foreach ([fn () => $maker->login(), fn () => $maker->start(), fn () => $maker->page('../x'), fn () => $maker->table('a b')] as $try) {
            try {
                $try();
                $this->fail();
            } catch (SrouteException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame($before, file_get_contents(self::$project.'/site/routes.php'));
        $this->assertSame([], glob(self::$project.'/database/*things*'));
    }

    public function test_table_without_a_model(): void
    {
        $this->assertSame([], table('products')->where('price', '>', 1)->get());
    }
}
