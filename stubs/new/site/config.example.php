<?php

// Copy this to config.php on a new computer or server, and fill it in.
return [
    // Shows what went wrong on the page. Turn it off on a real website.
    'debug' => false,

    'database' => ['dsn' => 'sqlite:'.dirname(__DIR__).'/storage/app.sqlite'],

    // MySQL or MariaDB:
    // 'database' => ['dsn' => 'mysql:host=localhost;dbname=shop;charset=utf8mb4', 'user' => '', 'password' => ''],
];
