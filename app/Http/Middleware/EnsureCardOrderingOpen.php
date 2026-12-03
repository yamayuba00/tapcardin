<?php

namespace App\Http\Middleware;

use App\Support\CardOrdering;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Menolak (503, `card_ordering_closed`) aksi pemesanan kartu fisik selama saklarnya ditutup dari panel. */
class EnsureCardOrderingOpen
{
    public function handle(Request $request, Closure $next): Response
    {
        CardOrdering::ensureOpen();

        return $next($request);
    }
}
