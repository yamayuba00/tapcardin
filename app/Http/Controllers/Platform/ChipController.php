<?php

namespace App\Http\Controllers\Platform;

use App\Authz\PlatformAccess;
use App\Models\ChipModel;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Master seri chip: dibaca petugas produksi/katalog, diubah petugas katalog (catalog.manage). */
class ChipController extends PlatformController
{
    public function index(): JsonResponse
    {
        $access = app(PlatformAccess::class);
        if (! $access->has('catalog.manage') && ! $access->has('production.manage')) {
            $access->authorize('catalog.manage');
        }

        return $this->ok(ChipModel::orderBy('sort')->orderBy('id')->get()->map(fn ($c) => ChipModel::present($c))->values());
    }

    public function save(Request $request, ?string $id = null): JsonResponse
    {
        $this->can('catalog.manage');
        $chip = $id ? ChipModel::where('public_id', $id)->firstOrFail() : new ChipModel;
        $s = $id ? 'sometimes' : 'required';
        if (! $id && is_string($request->input('key'))) {
            $request->merge(['key' => strtolower(preg_replace('/\s+/', '', $request->input('key')))]); // "NTAG 424" → "ntag424"
        }
        $data = $request->validate([
            'key' => $id ? ['prohibited'] : ['required', 'string', 'max:16', 'regex:/^[a-z0-9_]+$/', Rule::unique('chip_models', 'key')],
            'name' => [$s, 'string', 'max:60'],
            'unit_cost' => ['sometimes', 'integer', 'min:0', 'max:100000000'],
            'direct_price' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000'],
            'sort' => ['sometimes', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'key.unique' => 'Kode seri ini sudah ada di daftar. Ubah baris yang ada, atau pakai kode lain.',
            'key.regex' => 'Kode seri hanya huruf kecil, angka, dan garis bawah (contoh: ntag424).',
            'key.max' => 'Kode seri maksimal 16 karakter.',
            'key.required' => 'Kode seri wajib diisi.',
            'name.required' => 'Nama seri wajib diisi.',
        ]);
        if ($id && ($data['is_active'] ?? true) === false && ChipModel::where('is_active', true)->whereKeyNot($chip->id)->doesntExist()) {
            throw ValidationException::withMessages(['is_active' => 'Minimal satu seri chip harus aktif.']);
        }
        $before = $chip->exists ? $chip->toArray() : null;
        $chip->fill($data)->save();
        Audit::platform($id ? 'chip.updated' : 'chip.created', $chip, $before, $chip->toArray());

        return $this->ok(ChipModel::orderBy('sort')->orderBy('id')->get()->map(fn ($c) => ChipModel::present($c))->values());
    }
}
