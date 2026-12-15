<?php

namespace App\Modules\Platform\Domain\Models;

use App\Core\Authentication\PlatformPersonalAccessToken;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Model administrator Platform Console KTipen (Pendekatan B).
 * Berada pada database `ktipen_platform` dengan token & guard terpisah
 * dari pengguna operasional tenant (`ktipen_operational.users`).
 */
class PlatformUser extends Authenticatable
{
    use HasApiTokens, Notifiable;

    protected $connection = 'platform';

    protected $table = 'platform_users';

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'is_active',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    /**
     * Gunakan tabel token khusus platform di database `ktipen_platform`.
     */
    public function tokens(): MorphMany
    {
        return $this->morphMany(PlatformPersonalAccessToken::class, 'tokenable');
    }
}
