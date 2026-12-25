<?php

$folder = dirname(__DIR__);
require $folder.'/vendor/autoload.php';

return (new Krag\Karch\App($folder))->routes()->run();
