<?php

use App\Models\__MODEL__;

use function Krag\Sroute\{input, page};

$words = is_string(input('q')) ? input('q') : '';

return page('__TABLE__/list', [
    'title' => '__MANY__',
    'words' => $words,
    'items' => __MODEL__::query()__BLANK__->order('id', 'desc')->pages(20),
])->share('items');
