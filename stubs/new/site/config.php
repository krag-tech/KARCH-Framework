<?php

// Your own settings. This file isn't kept in Git.
return [
    // Shows what went wrong on the page. Turn it off on a real website.
    'debug' => true,

    'database' => ['dsn' => 'sqlite:'.dirname(__DIR__).'/storage/app.sqlite'],

    // MySQL or MariaDB:
    // 'database' => ['dsn' => 'mysql:host=localhost;dbname=shop;charset=utf8mb4', 'user' => '', 'password' => ''],
];
