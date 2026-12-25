<?php

declare(strict_types=1);

namespace Krag\Karch\Tests;

use Krag\Karch\Cache;
use Krag\Karch\Upload;
use Krag\Sroute\InvalidInput;
use PHPUnit\Framework\TestCase;

class ToolsTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir().'/karch-tools-'.bin2hex(random_bytes(5));
        mkdir($this->folder);
    }

    protected function tearDown(): void
    {
        Project::remove($this->folder);
    }

    public function test_cache(): void
    {
        $c = new Cache("$this->folder/c");
        $this->assertSame('none', $c->get('a', 'none'));
        $c->put('a', ['x' => 1], 60);
        $this->assertSame(['x' => 1], $c->get('a'));
        $c->put('gone', 1, -1);
        $this->assertNull($c->get('gone'));
        $made = 0;
        $make = function () use (&$made) { return ++$made; };
        $this->assertSame([1, 1], [$c->remember('n', 60, $make), $c->remember('n', 60, $make)]);
        $this->assertSame([1, 2, 3], [$c->count('k', 60), $c->count('k', 60), $c->count('k', 60)]);
        $c->sweep();
        $this->assertCount(3, glob("$this->folder/c/*"));
        $c->forget('a');
        $this->assertNull($c->get('a'));
        $c->put('../../x', 1, 60);
        $this->assertFileDoesNotExist("$this->folder/../x");
    }

    private function file(string $content, string $name = 'a.jpg', int $error = UPLOAD_ERR_OK): array
    {
        file_put_contents("$this->folder/tmp", $content);

        return ['name' => $name, 'type' => 'image/jpeg', 'tmp_name' => "$this->folder/tmp", 'error' => $error, 'size' => 1];
    }

    public function test_uploads_look_inside_the_file(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $address = Upload::save($this->file($png, '../../evil.php'), 'photo', $this->folder);
        $this->assertMatchesRegularExpression('~^/uploads/[a-f0-9]{32}\.png$~', (string) $address);
        $this->assertFileExists($this->folder.$address);
        $this->assertNull(Upload::save(null, 'photo', $this->folder));
        $this->assertNull(Upload::save($this->file('', '', UPLOAD_ERR_NO_FILE), 'photo', $this->folder));
        $bad = [$this->file('<?php system("id");'), $this->file('<svg xmlns="http://www.w3.org/2000/svg" onload="x"/>'), $this->file('<html><script>x</script>'), $this->file('just text'), $this->file($png, error: UPLOAD_ERR_PARTIAL), ['tmp_name' => ['a'], 'error' => [0]] + $this->file('')];
        foreach ($bad as $i => $file) {
            $i < 4 && file_put_contents("$this->folder/tmp", ['<?php system("id");', '<svg xmlns="http://www.w3.org/2000/svg" onload="x"/>', '<html><script>x</script>', 'just text'][$i]);
            try {
                Upload::save($file, 'photo', $this->folder);
                $this->fail("File $i was kept.");
            } catch (InvalidInput $e) {
                $this->assertArrayHasKey('photo', $e->errors);
            }
        }
        // A picture can hide code, so what matters is that it's never saved with a name that runs.
        $this->assertStringEndsWith('.gif', (string) Upload::save($this->file('GIF89a<?php system("id");', 'a.php'), 'photo', $this->folder));
        $big = $this->file($png.str_repeat('x', 1024 * 1024));
        $this->expectException(InvalidInput::class);
        Upload::save($big, 'photo', $this->folder, 'image', 1);
    }
}
