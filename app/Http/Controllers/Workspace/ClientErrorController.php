<?php

namespace App\Http\Controllers\Workspace;

use App\Support\ClientErrors;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** POST /api/client-errors — laporan error JavaScript dari browser pengguna (dikelompokkan, tanpa data pribadi). */
class ClientErrorController extends WorkspaceController
{
    public function store(Request $request): Response
    {
        ClientErrors::record($request, 'app');

        return response()->noContent();
    }
}
