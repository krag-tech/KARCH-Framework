<?php

declare(strict_types=1);

namespace Krag\Karch;

use App\Models\User;
use Krag\Sroute\InvalidInput;
use Krag\Sroute\Session;

/** Signing in and out. Needs the users table from "karch add login". */
class Auth
{
    private ?Model $user = null;

    private bool $looked = false;

    public function __construct(private readonly App $app) {}

    public function user(): ?Model
    {
        if ($this->looked) {
            return $this->user;
        }
        $this->looked = true;
        Session::start();
        [$id, $mark] = ($_SESSION['_karch_user'] ?? null) ?: [null, ''];
        if ($id === null) {
            return null;
        }
        $user = User::find($id);

        // The mark changes with the password, so a new password signs every other device out.
        return $this->user = $user && hash_equals($this->mark($user), (string) $mark) ? $user : null;
    }

    /** Signs in, or throws the same message for a wrong email and a wrong password. */
    public function login(string $email, #[\SensitiveParameter] string $password): Model
    {
        $email = mb_strtolower(trim($email));
        $from = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $cache = $this->app->cache();
        // Count before checking, so many tries at the same moment don't slip through.
        if ($cache->count("login:$email|$from", 60) > 5 || $cache->count("login:$from", 60) > 30) {
            throw new InvalidInput(['email' => 'Too many tries. Wait a minute and try again.']);
        }
        $user = User::where('email', $email)->first();
        // Making a hash takes as long as checking one, so a wrong email can't be told by the time it takes.
        $right = $user ? password_verify($password, (string) $user->password) : password_hash($password, PASSWORD_DEFAULT) === '';
        if (! $user || ! $right) {
            throw new InvalidInput(['email' => 'That email and password don\'t match.']);
        }
        $cache->forget("login:$email|$from");
        if (password_needs_rehash((string) $user->password, PASSWORD_DEFAULT)) {
            $user->password = password_hash($password, PASSWORD_DEFAULT);
            $user->save();
        }
        $this->enter($user);

        return $user;
    }

    public function register(string $name, string $email, #[\SensitiveParameter] string $password): Model
    {
        $this->check($password);
        $email = mb_strtolower(trim($email));
        if (User::where('email', $email)->first()) {
            throw new InvalidInput(['email' => 'There is already an account with that email.']);
        }
        $user = User::fromRow([]);
        $user->name = $name;
        $user->email = $email;
        $user->password = password_hash($password, PASSWORD_DEFAULT);
        $user->save();
        $this->enter($user);

        return $user;
    }

    public function changePassword(#[\SensitiveParameter] string $old, #[\SensitiveParameter] string $new): void
    {
        $user = $this->user();
        if (! $user || ! password_verify($old, (string) $user->password)) {
            throw new InvalidInput(['current_password' => 'That isn\'t your current password.']);
        }
        $this->check($new);
        $user->password = password_hash($new, PASSWORD_DEFAULT);
        $user->save();
        $this->enter($user);
    }

    /** Signs this person in without a password. Only after you have checked who they are. */
    public function enter(Model $user): void
    {
        Session::start();
        if (session_status() === PHP_SESSION_ACTIVE) {
            // A new session number, so one that was planted before the login is worthless.
            session_regenerate_id(true);
        }
        unset($_SESSION['_sroute_token']);
        $_SESSION['_karch_user'] = [$user->id, $this->mark($user)];
        [$this->user, $this->looked] = [$user, true];
    }

    public function logout(): void
    {
        Session::start();
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        [$this->user, $this->looked] = [null, true];
    }

    /** @internal for tests */
    public function forget(): void
    {
        [$this->user, $this->looked] = [null, false];
    }

    private function check(#[\SensitiveParameter] string $password): void
    {
        // bcrypt reads 72 bytes and silently ignores the rest.
        if (mb_strlen($password) < 10 || strlen($password) > 72) {
            throw new InvalidInput(['password' => 'Use a password of 10 to 72 letters.']);
        }
    }

    private function mark(Model $user): string
    {
        return hash('sha256', (string) $user->password);
    }
}
