<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;

/**
 * An upstream subscription source whose nodes can be imported into v2_server.
 *
 * The subscription URL is a credential: it is encrypted at rest and is never
 * exposed through model serialization.
 */
class UpstreamSubscription extends Model
{
    protected $table = 'v2_upstream_subscription';

    protected $guarded = ['id'];

    protected $hidden = ['url_encrypted'];

    protected $appends = ['url_hint'];

    protected $casts = [
        'group_ids' => 'array',
        'route_ids' => 'array',
        'tags' => 'array',
        'rate' => 'float',
        'show' => 'boolean',
        'enabled' => 'boolean',
        'sync_interval_minutes' => 'integer',
        'last_sync_at' => 'datetime',
        'node_count' => 'integer',
    ];

    public function servers(): HasMany
    {
        return $this->hasMany(Server::class, 'upstream_subscription_id');
    }

    public function setUrl(string $url): void
    {
        $this->url_encrypted = Crypt::encryptString($url);
    }

    public function getUrl(): string
    {
        try {
            return Crypt::decryptString((string) $this->url_encrypted);
        } catch (\Throwable $e) {
            throw new RuntimeException('Upstream subscription URL cannot be decrypted.');
        }
    }

    protected function urlHint(): Attribute
    {
        return Attribute::make(get: function () {
            try {
                $url = $this->getUrl();
            } catch (\Throwable $e) {
                return null;
            }

            $scheme = parse_url($url, PHP_URL_SCHEME) ?: 'https';
            $host = parse_url($url, PHP_URL_HOST) ?: '';
            $port = parse_url($url, PHP_URL_PORT);

            return $scheme . '://' . $host . ($port ? ':' . $port : '') . '/…';
        });
    }
}
