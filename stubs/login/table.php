<?php

use Krag\Karch\Schema;
use Krag\Karch\Table;

return [
    'up' => function (Schema $schema) {
        $schema->create('users', function (Table $t) {
            $t->id();
            $t->text('name', 80);
            $t->text('email', 190)->unique();
            $t->text('password');
            $t->text('role', 20)->default('user');
            $t->times();
        });
    },
    'down' => fn (Schema $schema) => $schema->drop('users'),
];
