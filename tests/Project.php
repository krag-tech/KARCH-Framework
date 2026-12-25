<?php

declare(strict_types=1);

namespace Krag\Karch\Tests;

use Krag\Karch\Maker;

/** Makes a throwaway project with the real generators. */
final class Project
{
    public static function make(bool $sections = true): string
    {
        $folder = sys_get_temp_dir().'/karch-'.bin2hex(random_bytes(5));
        mkdir($folder);
        $maker = new Maker($folder);
        $maker->start();
        mkdir("$folder/vendor");
        file_put_contents("$folder/vendor/autoload.php", '<?php return require '.var_export(dirname(__DIR__).'/vendor/autoload.php', true).';');
        if ($sections) {
            $maker->login();
            $maker->crud('products', ['name:text', 'price:number', 'stock:int', 'about:long?', 'sold_on:date?', 'featured:bool']);
        }

        return $folder;
    }

    public static function remove(string $folder): void
    {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            $f->isDir() && ! $f->isLink() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($folder);
    }
}
