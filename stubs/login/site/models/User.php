<?php

namespace App\Models;

use Krag\Karch\Model;

class User extends Model
{
    protected static string $table = 'users';

    // "role" is left out on purpose, so nobody can make themselves an admin through a form.
    protected static array $fields = ['name', 'email'];

    protected static array $hidden = ['password'];
}
