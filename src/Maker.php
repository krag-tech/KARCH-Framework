<?php

declare(strict_types=1);

namespace Krag\Karch;

use Krag\Sroute\SrouteException;

/** Writes files for "karch". It never replaces a file that exists. */
class Maker
{
    private const KINDS = ['text' => 'text', 'email' => 'email', 'long' => 'textarea', 'int' => 'number', 'number' => 'number', 'date' => 'date', 'bool' => 'checkbox'];

    private const SQL = ['select', 'order', 'group', 'table', 'index', 'key', 'user', 'where', 'from', 'to', 'like', 'id', 'created_at', 'updated_at'];

    /** @var list<string> */
    public array $made = [];

    public function __construct(private readonly string $folder) {}

    /** A new project: a home page, settings, and the folders. */
    public function start(): void
    {
        foreach (['public/index.php', 'site/routes.php'] as $file) {
            if (file_exists("$this->folder/$file")) {
                throw new SrouteException("This folder already has $file. Nothing was changed.");
            }
        }
        foreach ($this->stubs('new') as $file => $text) {
            // "_" stands for the dot, because Git and Composer skip some hidden files.
            $this->write((string) preg_replace('~(^|/)_(?=(htaccess|gitignore))~', '$1.', $file), $text, true);
        }
        foreach (['database', 'storage/cache', 'site/models'] as $folder) {
            is_dir("$this->folder/$folder") || mkdir("$this->folder/$folder", 0775, true);
        }
        chmod("$this->folder/karch", 0755);
    }

    /** Sign in, sign up, sign out and change password, as files you can edit. */
    public function login(): void
    {
        $this->needsProject();
        $files = $this->stubs('login');
        $table = $this->tableFile('users');
        $this->refuse(array_diff(array_keys($files), ['table.php', 'routes.php']), $table);
        $this->write($table, $files['table.php']);
        foreach ($files as $name => $text) {
            if (! in_array($name, ['table.php', 'routes.php'], true)) {
                $this->write($name, $text);
            }
        }
        $this->route($files['routes.php']);
    }

    /**
     * A working section: table, model, list, search, add, change and delete.
     *
     * @param  list<string>  $fields  such as name:text or price:int?
     */
    public function crud(string $table, array $fields): void
    {
        $this->needsProject();
        if (! preg_match('/^[a-z][a-z0-9_]{0,40}$/D', $table) || in_array($table, self::SQL, true) || $table === 'users') {
            throw new SrouteException("\"$table\" can't be used as a name. Try a plural such as products, in small letters.");
        }
        $columns = [];
        foreach ($fields as $field) {
            if (! preg_match('/^([a-z][a-z0-9_]{0,40}):([a-z]+)(\?)?$/D', $field, $m) || ! isset(self::KINDS[$m[2]]) || in_array($m[1], self::SQL, true) || isset($columns[$m[1]])) {
                throw new SrouteException("Can't read \"$field\". Write name:kind, such as price:int. Kinds: ".implode(', ', array_keys(self::KINDS)).'. End with ? if it may be empty.');
            }
            $columns[$m[1]] = [$m[2], isset($m[3])];
        }
        if (! $columns) {
            throw new SrouteException('Add at least one field, such as name:text.');
        }
        $model = Names::model($table);
        $title = array_key_first($columns);
        $words = array_keys(array_filter($columns, fn ($c) => in_array($c[0], ['text', 'email', 'long'], true)));
        $label = fn (string $name) => ucfirst(str_replace('_', ' ', $name));
        $make = $rules = $inputs = $cells = $heads = $types = [];
        foreach ($columns as $name => [$kind, $empty]) {
            $method = $kind === 'email' ? 'text' : $kind;
            $make[] = "            \$t->$method('$name')".($kind === 'bool' ? '->default(false)' : ($empty ? '->null()' : '')).';';
            $rules[] = "        '$name' => '".implode('|', array_filter([$empty || $kind === 'bool' ? '' : 'required', match ($kind) { 'long' => 'max:5000', 'email' => 'email|max:255', 'text' => 'max:255', default => $kind }]))."',";
            $heads[] = "        <th scope=\"col\">{$label($name)}</th>";
            $cells[] = $name === $title ? "        <td><a href=\"{{ '/$table'|link(item.id, 'edit') }}\">{{ item.$name }}</a></td>" : '        <td>'.match ($kind) { 'bool' => "{% if item.$name %}Yes{% else %}No{% endif %}", 'int' => "{{ item.$name|number }}", 'number' => "{{ item.$name|number(2) }}", 'date' => "{% if item.$name %}{{ item.$name|date }}{% endif %}", default => "{{ item.$name }}" }.'</td>';
            $need = $empty ? '' : ' required';
            // After a mistake, show what was typed instead of what is saved.
            $value = "{% if errors %}{{ old.$name }}{% else %}{{ item.$name }}{% endif %}";
            $input = match ($kind) {
                'long' => "<textarea name=\"$name\" rows=\"5\" maxlength=\"5000\"$need>$value</textarea>",
                'bool' => "<input type=\"checkbox\" name=\"$name\" value=\"1\"{% if (errors and old.$name) or (not errors and item.$name) %} checked{% endif %}>",
                default => '<input type="'.self::KINDS[$kind]."\" name=\"$name\" value=\"$value\"".($kind === 'number' ? ' step="0.01"' : '').(in_array($kind, ['text', 'email'], true) ? ' maxlength="255"' : '')."$need>",
            };
            $inputs[] = $kind === 'bool' ? "    <label class=\"check\">$input {$label($name)}</label>" : "    <label>{$label($name)} $input</label>\n    {% if errors.$name %}<p class=\"error\">{{ errors.$name }}</p>{% endif %}";
            if (in_array($kind, ['bool', 'int'], true)) {
                $types[] = "'$name' => '$kind'";
            }
        }
        $swap = [
            '__TABLE__' => $table, '__MODEL__' => $model, '__MANY__' => $label($table), '__ONE__' => strtolower(trim((string) preg_replace('/[A-Z]/', ' $0', $model))), '__TITLE__' => $title,
            '__MAKE__' => implode("\n", $make), '__RULES__' => implode("\n", $rules), '__INPUTS__' => implode("\n", $inputs), '__CELLS__' => implode("\n", $cells), '__HEADS__' => implode("\n", $heads),
            '__FIELDS__' => "'".implode("', '", array_keys($columns))."'", '__TYPES__' => $types ? "\n    protected static array \$types = [".implode(', ', $types)."];\n" : '',
            '__BLANK__' => $words ? "->search(\$words, '".implode("', '", $words)."')" : '',
            '__SEARCH__' => $words ? "<form class=\"search\"><label>Search <input type=\"search\" name=\"q\" value=\"{{ words }}\"></label> <button>Search</button></form>\n" : '',
        ];
        $files = [];
        foreach ($this->stubs('crud') as $name => $text) {
            $files[strtr($name, ['MODEL' => $model, 'TABLE' => $table])] = strtr($text, $swap);
        }
        $tableFile = $this->tableFile($table);
        $this->refuse(array_diff(array_keys($files), ['table.php', 'routes.php']), $tableFile);
        $this->write($tableFile, $files['table.php']);
        $this->route($files['routes.php']);
        unset($files['table.php'], $files['routes.php']);
        foreach ($files as $name => $text) {
            $this->write($name, $text);
        }
    }

    public function table(string $name): void
    {
        $this->needsProject();
        Names::check($name);
        $this->write($this->tableFile($name), "<?php\n\nuse Krag\\Karch\\Schema;\nuse Krag\\Karch\\Table;\n\nreturn [\n    'up' => function (Schema \$schema) {\n        \$schema->create('$name', function (Table \$t) {\n            \$t->id();\n            \$t->text('name');\n            \$t->times();\n        });\n    },\n    'down' => fn (Schema \$schema) => \$schema->drop('$name'),\n];\n");
    }

    public function page(string $name): void
    {
        $this->needsProject();
        if (! preg_match('~^[a-z0-9-]+(/[a-z0-9-]+)*$~D', $name)) {
            throw new SrouteException('Use small letters, numbers, - and / in a page name.');
        }
        $this->refuse(["site/pages/$name.php", "site/views/$name.html"]);
        $this->write("site/pages/$name.php", "<?php\n\nuse function Krag\\Sroute\\page;\n\nreturn page('$name', ['title' => '".ucfirst(str_replace(['-', '/'], ' ', $name))."']);\n");
        $this->write("site/views/$name.html", "{% layout 'layout' %}\n<h1>{{ title }}</h1>\n");
        $this->route("\$app->get('/$name', '$name');\n");
    }

    private function needsProject(): void
    {
        if (! is_file("$this->folder/site/routes.php")) {
            throw new SrouteException('Run this in a Karch project. Start one with: vendor/bin/karch new');
        }
    }

    /** @param array<string> $files */
    private function refuse(array $files, string $table = ''): void
    {
        foreach ($files as $file) {
            if (file_exists("$this->folder/$file")) {
                throw new SrouteException("$file already exists. Nothing was changed.");
            }
        }
        $end = substr($table, strpos($table, '_create_') ?: 0);
        if ($table !== '' && glob("$this->folder/database/*$end")) {
            throw new SrouteException("There is already a table file ending in $end. Nothing was changed.");
        }
    }

    private function tableFile(string $table): string
    {
        // Numbers follow the last file, so tables are made in the order you asked for them.
        $numbers = array_map(fn ($f) => (int) basename($f), glob("$this->folder/database/*.php") ?: []);

        return sprintf('database/%04d_create_%s.php', max([0, ...$numbers]) + 1, $table);
    }

    private function route(string $lines): void
    {
        file_put_contents("$this->folder/site/routes.php", "\n".trim($lines)."\n", FILE_APPEND);
        $this->made[] = 'site/routes.php (added lines)';
    }

    private function write(string $file, string $text, bool $skip = false): void
    {
        $path = "$this->folder/$file";
        if (file_exists($path)) {
            if ($skip) {
                return;
            }
            throw new SrouteException("$file already exists.");
        }
        is_dir(dirname($path)) || mkdir(dirname($path), 0775, true);
        file_put_contents($path, $text);
        $this->made[] = $file;
    }

    /** @return array<string, string> */
    private function stubs(string $set): array
    {
        $root = dirname(__DIR__)."/stubs/$set";
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $files[substr($file->getPathname(), strlen($root) + 1)] = (string) file_get_contents($file->getPathname());
        }
        ksort($files);

        return $files;
    }
}
