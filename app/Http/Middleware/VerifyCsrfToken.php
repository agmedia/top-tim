<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array
     */
    protected $except = [
        //
        'mypos/notify',
        'mypos/cancel',
        'mypos/uspjeh',
        'en/mypos/notify',
        'en/mypos/cancel',
        'en/mypos/uspjeh',
        'hr/mypos/notify',
        'hr/mypos/cancel',
        'hr/mypos/uspjeh',
    ];
}
