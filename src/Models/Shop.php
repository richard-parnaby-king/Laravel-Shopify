<?php

declare(strict_types=1);

namespace RichardParnabyKing\LaravelShopify\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $domain
 * @property string|null $access_token
 * @property string|null $refresh_token
 * @property \Illuminate\Support\Carbon|null $access_token_expires_at
 * @property \Illuminate\Support\Carbon|null $refresh_token_expires_at
 * @property string|null $scopes
 * @property int $token_version
 * @property \Illuminate\Support\Carbon|null $installed_at
 * @property \Illuminate\Support\Carbon|null $uninstalled_at
 */
class Shop extends Model
{
    protected $fillable = [
        'domain',
        'access_token',
        'refresh_token',
        'access_token_expires_at',
        'refresh_token_expires_at',
        'scopes',
        'token_version',
        'installed_at',
        'uninstalled_at',
    ];

    protected $hidden = [
        'access_token',
        'refresh_token',
    ];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'access_token_expires_at' => 'datetime',
            'refresh_token_expires_at' => 'datetime',
            'token_version' => 'integer',
            'installed_at' => 'datetime',
            'uninstalled_at' => 'datetime',
        ];
    }

    public function getTable(): string
    {
        return config('shopify.table', 'shopify_shops');
    }

    public function isInstalled(): bool
    {
        return $this->access_token !== null && $this->uninstalled_at === null;
    }

    /** True when the token is an expiring one that is expired or about to be. */
    public function accessTokenNeedsRefresh(int $leewaySeconds = 0): bool
    {
        return $this->access_token_expires_at !== null
            && $this->access_token_expires_at->getTimestamp() <= time() + $leewaySeconds;
    }

    public function refreshTokenExpired(): bool
    {
        return $this->refresh_token === null
            || ($this->refresh_token_expires_at !== null && $this->refresh_token_expires_at->getTimestamp() <= time());
    }

    /** @return list<string> */
    public function scopeList(): array
    {
        return $this->scopes === null || $this->scopes === ''
            ? []
            : array_values(array_filter(array_map('trim', explode(',', $this->scopes))));
    }
}
