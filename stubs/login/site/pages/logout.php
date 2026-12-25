<?php

use function Krag\Karch\auth;
use function Krag\Sroute\redirect;

auth()->logout();

return redirect('/login');
