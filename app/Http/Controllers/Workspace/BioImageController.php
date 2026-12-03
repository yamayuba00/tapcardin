<?php

namespace App\Http\Controllers\Workspace;

use App\Models\Profile;
use App\Support\Bio\BioBlocks;
use App\Support\ImageResizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/profiles/{id}/bio-images — gambar untuk blok bio (gambar, galeri, produk) → disk `bio`.
 * Hanya JPG/PNG/WebP (MIME asli lewat finfo + getimagesize, bukan ekstensi; SVG/HTML ditolak), maks. 5 MB &
 * 6000 px, lalu di-encode ulang (EXIF/GPS & isi lain terbuang) ke WebP ≤ 1600 px dengan nama acak pilihan server.
 * Respons memuat width/height agar halaman publik memesan ruang gambar (tanpa lompatan tata letak).
 */
class BioImageController extends WorkspaceController
{
    public const MAX_KB = 5120;

    public const MAX_SIDE = 1600;

    public function store(Request $request, Profile $profile): JsonResponse
    {
        abort_unless($profile->user_id === $this->user()->id || $this->access()->has('profiles.edit.all'), 404);
        $request->validate(['image' => ['required', 'file', 'max:'.self::MAX_KB]], [
            'image.max' => 'Ukuran gambar maksimal 5 MB.', 'image.required' => 'Pilih gambar.', 'image.file' => 'Pilih gambar.',
        ]);
        $file = $request->file('image');
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        $size = @getimagesize($file->getRealPath());
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || ! $size || $size['mime'] !== $mime) {
            throw ValidationException::withMessages(['image' => 'Format gambar harus JPG, PNG, atau WebP.']);
        }
        if ($size[0] > 6000 || $size[1] > 6000) {
            throw ValidationException::withMessages(['image' => 'Ukuran gambar maksimal 6000 × 6000 piksel.']);
        }
        try {
            $img = ImageResizer::fit(ImageResizer::load($file), self::MAX_SIDE);
        } catch (ValidationException) {
            throw ValidationException::withMessages(['image' => 'Gambar tidak bisa dibaca.']);
        }
        $bytes = ImageResizer::webp($img, 82);
        $path = now()->format('Y/m').'/'.Str::lower(Str::random(32)).'.webp';
        $put = ['ContentType' => 'image/webp', 'CacheControl' => 'public, max-age=31536000, immutable'];
        Storage::disk('bio')->put($path, $bytes, $put);
        // versi kecil untuk srcset (ponsel memuat 480/960 px, bukan 1600): {path tanpa .webp}-{lebar}.webp
        $variants = [];
        foreach (BioBlocks::VARIANTS as $side) {
            if (imagesx($img) > $side + 40) {
                Storage::disk('bio')->put(BioBlocks::variantPath($path, $side), ImageResizer::webp(ImageResizer::fit($img, $side), 78), $put);
                $variants[] = $side;
            }
        }

        return response()->json(['data' => [
            'path' => $path, 'url' => BioBlocks::imageUrl($path), 'w' => imagesx($img), 'h' => imagesy($img), 'v' => $variants,
        ]], 201);
    }
}
