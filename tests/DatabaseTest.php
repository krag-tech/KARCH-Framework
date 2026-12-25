<?php

declare(strict_types=1);

namespace Krag\Karch\Tests;

use Krag\Karch\App;
use Krag\Karch\Model;
use Krag\Karch\Names;
use Krag\Karch\Relation;
use Krag\Karch\Schema;
use Krag\Karch\Table;
use Krag\Sroute\SrouteException;
use PHPUnit\Framework\TestCase;

/** Runs on SQLite, and on MySQL or PostgreSQL when KARCH_DSN is set. */
class DatabaseTest extends TestCase
{
    private App $app;

    private string $folder;

    protected function setUp(): void
    {
        $this->folder = Project::make(false);
        $this->app = new App($this->folder, ['database' => ['dsn' => getenv('KARCH_DSN') ?: 'sqlite::memory:', 'user' => getenv('KARCH_USER') ?: null, 'password' => getenv('KARCH_PASSWORD') ?: null]]);
        $s = new Schema($this->app->db());
        foreach (['posts', 'writers', 'karch_tables', 'later'] as $t) {
            $s->drop($t);
        }
        $s->create('writers', function (Table $t) {
            $t->id();
            $t->text('name', 50)->unique();
            $t->bool('active')->default(true);
            $t->text('mood')->default("it's fine");
            $t->json('extra')->null();
            $t->times();
        });
        $s->create('posts', function (Table $t) {
            $t->id();
            $t->belongs('writers', whenGone: 'delete');
            $t->text('title')->index();
            $t->number('price', 8, 2)->default(1.5);
            $t->date('day')->null();
            $t->long('body')->null();
            $t->unique('writer_id', 'title');
        });
    }

    protected function tearDown(): void
    {
        Project::remove($this->folder);
    }

    public function test_saving_and_reading(): void
    {
        $w = Writer::create(['name' => 'Amara', 'extra' => ['likes' => ['tea', 'සිංහල']]]);
        $this->assertSame(["it's fine", true, ['tea', 'සිංහල']], [$w->mood, $w->active, $w->extra['likes']]);
        $w->update(['name' => 'Amara B', 'active' => false]);
        $w = Writer::find($w->id);
        $this->assertSame(['Amara B', false], [$w->name, $w->active]);
        $this->assertNull($w->nothing);
        $this->assertArrayNotHasKey('mood', $w->toArray());
        $w->delete();
        $this->assertNull(Writer::find(1));
        $this->expectException(SrouteException::class);
        Writer::create(['name' => 'X', 'mood' => 'not allowed']);
    }

    public function test_relations_load_together(): void
    {
        [$a, $b] = [Writer::create(['name' => 'A']), Writer::create(['name' => 'B'])];
        foreach ([[$a, 'one'], [$a, 'two'], [$b, 'three']] as [$w, $title]) {
            Post::create(['writer_id' => $w->id, 'title' => $title]);
        }
        $this->assertSame('A', Post::where('title', 'one')->first()->writer->name);
        $this->assertCount(2, $a->posts);
        $posts = Post::query()->with('writer')->order('id')->get();
        // The writers are already here, so changing the table makes no difference.
        $this->app->db()->run("UPDATE writers SET name = 'changed' WHERE name = 'B'");
        $this->assertSame(['A', 'A', 'B'], array_map(fn ($p) => $p->writer->name, $posts));
        $this->assertSame([2, 1], array_map(fn ($w) => count($w->posts), Writer::query()->with('posts')->order('id')->get()));
        $a->delete();
        $this->assertSame(1, Post::query()->count());
        $this->expectException(SrouteException::class);
        Post::query()->with('delete')->get();
    }

    public function test_queries(): void
    {
        foreach (['Ann', 'Ben', 'Cat_1', 'Catx1'] as $n) {
            Writer::create(['name' => $n]);
        }
        $names = fn ($q) => array_map(fn ($w) => $w->name, $q->order('name')->get());
        $this->assertSame(['Ann', 'Ben'], $names(Writer::query()->whereIn('name', ['Ann', 'Ben'])));
        $this->assertSame([], $names(Writer::query()->whereIn('name', [])));
        $this->assertSame(['Cat_1'], $names(Writer::query()->search('t_', 'name')));
        $this->assertSame(['Ben'], $names(Writer::query()->limit(1, 1)));
        $this->assertCount(4, Writer::where('extra', null)->get());
        $this->assertCount(0, Writer::where('extra', '!=', null)->get());
        $this->assertSame(1, Writer::where('name', 'Ann')->update(['name' => 'Anna']));
        $this->assertSame(3, Writer::where('name', '!=', 'Anna')->delete());
    }

    public function test_mistakes_that_would_hurt_are_refused(): void
    {
        Writer::create(['name' => 'A']);
        foreach ([fn () => Writer::query()->delete(), fn () => Writer::query()->update(['name' => 'x']), fn () => Writer::where('name', 'A')->limit(1)->delete(), fn () => Writer::where('name; --', 1)->get(), fn () => Writer::query()->order('name desc')->get(),
            fn () => Writer::where('name', 'LIKE', 'x'), fn () => Writer::where('name', '<', null), fn () => Names::check("a\n"), fn () => Names::check(str_repeat('a', 64))] as $try) {
            try {
                $try();
                $this->fail();
            } catch (SrouteException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(1, Writer::query()->everything()->delete());
    }

    public function test_table_files_run_once_and_can_be_undone(): void
    {
        file_put_contents("$this->folder/database/0001_a.php", '<?php return ["up" => fn ($s) => $s->create("later", function ($t) { $t->id(); $t->text("name"); }), "down" => fn ($s) => $s->drop("later")];');
        $this->assertSame(['0001_a'], $this->app->tables()->migrate());
        file_put_contents("$this->folder/database/0002_b.php", '<?php return ["up" => fn ($s) => $s->add("later", function ($t) { $t->int("age")->default(3)->index(); $t->text("code")->null()->unique(); $t->belongs("writers", whenGone: "clear"); }), "down" => fn ($s) => $s->dropColumn("later", "nope")];');
        $this->assertSame(['0002_b'], $this->app->tables()->migrate());
        $this->assertSame([], $this->app->tables()->migrate());
        $this->app->db()->insert('later', ['name' => 'x']);
        $this->assertSame(3, (int) $this->app->db()->value('SELECT age FROM later'));
        file_put_contents("$this->folder/database/0002_b.php", '<?php return ["up" => fn () => 1, "down" => fn () => 1];');
        $this->assertSame(['0002_b'], $this->app->tables()->undo());
        $this->assertSame(['0001_a'], $this->app->tables()->undo());
        $this->assertSame([], $this->app->tables()->undo());
        file_put_contents("$this->folder/database/0001_a.php", '<?php return 5;');
        $this->expectException(SrouteException::class);
        $this->app->tables()->migrate();
    }

    public function test_model_names(): void
    {
        foreach (['products' => 'Product', 'order_items' => 'OrderItem', 'categories' => 'Category', 'boxes' => 'Box', 'classes' => 'Class', 'buses' => 'Buse', 'news' => 'New', 'glass' => 'Glass'] as $table => $model) {
            $this->assertSame($model, Names::model($table));
        }
    }
}

class Writer extends Model
{
    protected static string $table = 'writers';

    protected static array $fields = ['name', 'active', 'extra'];

    protected static array $hidden = ['mood'];

    protected static array $types = ['active' => 'bool', 'extra' => 'json'];

    public function posts(): Relation
    {
        return $this->hasMany(Post::class, 'writer_id');
    }
}

class Post extends Model
{
    protected static string $table = 'posts';

    protected static array $fields = ['writer_id', 'title', 'price', 'day', 'body'];

    protected static bool $times = false;

    public function writer(): Relation
    {
        return $this->belongsTo(Writer::class, 'writer_id');
    }
}
