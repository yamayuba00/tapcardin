<?php

namespace App\Http\Controllers\Mobile\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * GET /api/mobile/v1/openapi.json — spesifikasi OpenAPI 3.1 API aplikasi native (tanpa login, bisa di-cache).
 * Sumber kanonik: docs/mobile/openapi.json (dilacak git, ikut ke produksi). Salinan YAML (docs/mobile/openapi.yaml) dibuat darinya
 * dengan `php docs/mobile/json-to-yaml.php` — tidak ada pustaka YAML di server, jadi JSON-lah yang dilayani.
 */
class OpenApiController extends Controller
{
    public function show(Request $request): Response
    {
        $path = base_path('docs/mobile/openapi.json');
        abort_unless(is_file($path), 404);
        $body = (string) file_get_contents($path);
        $res = response($body, 200, ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'public, max-age=300']);
        $res->setEtag(substr(hash('xxh3', $body), 0, 16));
        $res->isNotModified($request);

        return $res;
    }
}
