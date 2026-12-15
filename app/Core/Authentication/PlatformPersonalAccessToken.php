<?php

namespace App\Core\Authentication;

use Laravel\Sanctum\PersonalAccessToken;

/**
 * Token autentikasi khusus administrator Platform Console (Pendekatan B).
 * Disimpan terpisah di database `ktipen_platform` agar sesi Platform Console
 * terisolasi penuh dari database operasional tenant (`ktipen_operational`).
 */
class PlatformPersonalAccessToken extends PersonalAccessToken
{
    protected $connection = 'platform';

    protected $table = 'platform_personal_access_tokens';
}
