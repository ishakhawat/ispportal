<?php

namespace App\Models;

use App\Enums\RouterApi;
use App\Enums\RouterConnection;
use App\Enums\RouterStatus;
use Database\Factories\RouterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A MikroTik router (a RADIUS NAS) at a POP, reached through a RouterDriver.
 *
 * @property int $id
 * @property int $pop_id
 * @property string $name
 * @property RouterConnection $connection
 * @property string $host
 * @property int $port
 * @property RouterApi $api
 * @property string $username
 * @property string $password
 * @property string $radius_secret
 * @property bool $verify_tls
 * @property string|null $certificate PEM of the only certificate the portal accepts; null: not seen yet
 * @property string|null $wireguard_key
 * @property string|null $dns_servers comma separated
 * @property RouterStatus $status
 * @property string|null $problem
 * @property string|null $version
 * @property string|null $model
 * @property int|null $cpu_load
 * @property int|null $sessions
 * @property Carbon|null $checked_at
 * @property-read Pop $pop
 */
#[Fillable(['pop_id', 'name', 'connection', 'host', 'port', 'api', 'username', 'password', 'verify_tls', 'dns_servers'])]
#[Hidden(['password', 'radius_secret'])]
class Router extends Model
{
    /** @use HasFactory<RouterFactory> */
    use HasFactory;

    protected $attributes = ['connection' => 'lan'];

    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
            'radius_secret' => 'encrypted',
            'verify_tls' => 'boolean',
            'api' => RouterApi::class,
            'connection' => RouterConnection::class,
            'status' => RouterStatus::class,
            'checked_at' => 'datetime',
        ];
    }

    /** SHA-256 of the saved certificate, as RouterOS prints it. */
    public function fingerprint(): ?string
    {
        return $this->certificate === null ? null : (string) openssl_x509_fingerprint($this->certificate, 'sha256');
    }

    /** @return HasMany<IpBlock, $this> */
    public function ipBlocks(): HasMany
    {
        return $this->hasMany(IpBlock::class);
    }

    /** @return BelongsTo<Pop, $this> */
    public function pop(): BelongsTo
    {
        return $this->belongsTo(Pop::class);
    }

    /**
     * Routers at the POPs the viewer may see.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        $query->whereIn('pop_id', Pop::visibleTo($viewer)->select('id'));
    }
}
