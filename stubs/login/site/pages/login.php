<?php

use Krag\Karch\App;

use function Krag\Karch\auth;
use function Krag\Sroute\{page, redirect, sent, validate};

if (sent()) {
    $form = validate(['email' => 'required|email', 'password' => 'required']);
    $wanted = App::current()->wanted('/');
    auth()->login($form['email'], $form['password']);

    return redirect($wanted);
}

return page('login', ['title' => 'Sign in']);
