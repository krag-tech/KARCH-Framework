<?php

use Krag\Karch\Schema;
use Krag\Karch\Table;

return [
    'up' => function (Schema $schema) {
        $schema->create('__TABLE__', function (Table $t) {
            $t->id();
__MAKE__
            $t->times();
        });
    },
    'down' => fn (Schema $schema) => $schema->drop('__TABLE__'),
];
