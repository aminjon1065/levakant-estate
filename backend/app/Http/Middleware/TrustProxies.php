<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;

/**
 * Доверенные прокси берутся из config('crm.trusted_proxies') в момент запроса
 * (env() внутри bootstrap/app.php не видит значений из .env).
 * Пусто — не доверять никому; `*` — всем; иначе список IP/CIDR через запятую.
 */
class TrustProxies extends Middleware
{
    protected function proxies(): array|string|null
    {
        $value = trim((string) config('crm.trusted_proxies', ''));

        if ($value === '') {
            return null;
        }

        return $value === '*'
            ? '*'
            : array_values(array_filter(array_map('trim', explode(',', $value))));
    }
}
