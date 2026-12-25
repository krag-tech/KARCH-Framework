<?php

use App\Models\__MODEL__;

use function Krag\Sroute\{notice, page, redirect, sent, stop, validate};

// The same page adds a new one and changes an old one.
$item = isset($id) ? (__MODEL__::find($id) ?? stop(404)) : new __MODEL__;

if (sent()) {
    $form = validate([
__RULES__
    ]);
    $item->update($form);
    notice('Saved.');

    return redirect('/__TABLE__');
}

return page('__TABLE__/form', ['title' => isset($id) ? 'Change __ONE__' : 'New __ONE__', 'item' => $item]);
