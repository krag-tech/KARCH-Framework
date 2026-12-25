<?php

use function Krag\Karch\auth;
use function Krag\Sroute\{page, redirect, sent, validate};

if (sent()) {
    $form = validate(['name' => 'required|max:80', 'email' => 'required|email|max:190', 'password' => 'required']);
    auth()->register($form['name'], $form['email'], $form['password']);

    return redirect('/');
}

return page('register', ['title' => 'Create an account']);
