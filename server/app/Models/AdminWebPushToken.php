<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A browser an administrator allowed the panel's notifications in (the bell on Firebase Web Push). */
class AdminWebPushToken extends Model
{
    /** the cookie that names this browser's row (the token's hash), so a sign-out can forget exactly this browser */
    public const BROWSER_COOKIE = 'admin_push_browser';

    protected $table = 'admin_web_push_tokens';

    protected $fillable = ['admin_id', 'token_hash', 'token'];

    /** the browser belongs to the administrator who is signed in now: the same token under another account moves to it */
    public static function remember(int $adminId, string $token): self
    {
        return self::updateOrCreate(['token_hash' => hash('sha256', $token)], ['admin_id' => $adminId, 'token' => $token]);
    }

    public static function forget(string $token): void
    {
        self::where('token_hash', hash('sha256', $token))->delete();
    }
}
