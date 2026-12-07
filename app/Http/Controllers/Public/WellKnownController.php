<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * Universal Links (iOS) & App Links (Android): tautan kartu `https://tap.domain/c/{token}` terbuka langsung di aplikasi bila terpasang.
 * Diisi dari config tapcard.mobile (ID aplikasi & sidik jari tanda tangan); kosong = 404 (fitur mati).
 */
class WellKnownController extends Controller
{
    /** GET /.well-known/apple-app-site-association */
    public function apple(): JsonResponse
    {
        $ids = (array) config('tapcard.mobile.ios_app_ids');
        abort_unless($ids, 404);

        return response()->json([
            'applinks' => ['details' => [['appIDs' => array_values($ids), 'components' => [['/' => '/c/*'], ['/' => '/\*']]]]],
        ])->header('Cache-Control', 'public, max-age=3600');
    }

    /** GET /.well-known/assetlinks.json */
    public function android(): JsonResponse
    {
        $pkg = (string) config('tapcard.mobile.android_package');
        $sha = array_values((array) config('tapcard.mobile.android_sha256'));
        abort_unless($pkg !== '' && $sha, 404);

        return response()->json([[
            'relation' => ['delegate_permission/common.handle_all_urls'],
            'target' => ['namespace' => 'android_app', 'package_name' => $pkg, 'sha256_cert_fingerprints' => $sha],
        ]])->header('Cache-Control', 'public, max-age=3600');
    }
}
