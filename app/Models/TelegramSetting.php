<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TelegramSetting extends Model
{
    protected $hidden = ['bot_token'];

    protected function casts(): array
    {
        return ['bot_token' => 'encrypted', 'enabled' => 'boolean'];
    }

    public static function current(): self
    {
        return static::find(1) ?? new static;
    }

    public static function appBaseUrl(): ?string
    {
        $url = rtrim((string) config('app.url'), '/');
        $host = parse_url($url, PHP_URL_HOST);

        return filter_var($url, FILTER_VALIDATE_URL) && in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)
            && ! in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)
            ? $url : null;
    }
}
