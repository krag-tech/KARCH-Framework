<?php

use function Krag\Karch\auth;
use function Krag\Sroute\{notice, page, redirect, sent, validate};

if (sent()) {
    $form = validate(['current_password' => 'required', 'password' => 'required']);
    auth()->changePassword($form['current_password'], $form['password']);
    notice('Your password is changed. Other devices are signed out.');

    return redirect('/password');
}

return page('password', ['title' => 'Change password']);
