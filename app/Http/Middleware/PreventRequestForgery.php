<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery as Base;

/** CSRF melindungi sesi cookie. Permintaan bertoken bearer (aplikasi native) tidak membawa cookie, jadi tidak ada yang dipalsukan. */
class PreventRequestForgery extends Base
{
    protected function inExceptArray($request)
    {
        return $request->attributes->has('mobile_token') || parent::inExceptArray($request);
    }
}
