<?php

use App\Models\__MODEL__;

use function Krag\Sroute\{notice, redirect, stop};

(__MODEL__::find($id) ?? stop(404))->delete();
notice('Deleted.');

return redirect('/__TABLE__');
