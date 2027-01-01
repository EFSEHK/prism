<?php

namespace App\Http\Controllers\Api\Efsc;

use App\Http\Controllers\Controller;
use App\Services\ModuleCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PermissionsMatrixController extends Controller
{
    public function __construct(
        private readonly ModuleCatalogService $catalog,
    ) {}

    public function show(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasRole('superadmin'), 403);

        return response()->json($this->catalog->permissionsMatrix());
    }

    public function update(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasRole('superadmin'), 403);

        $validated = $request->validate([
            'access' => 'required|array',
            'access.*' => 'array',
        ]);

        foreach ($validated['access'] as $roleMap) {
            if (! is_array($roleMap)) {
                abort(422, 'Invalid permissions matrix.');
            }
            foreach ($roleMap as $cell) {
                if (is_string($cell) && in_array($cell, ['none', 'read', 'write'], true)) {
                    continue;
                }
                if (! is_array($cell) || ! in_array($cell['access'] ?? null, ['none', 'read', 'write'], true)) {
                    abort(422, 'Invalid permissions matrix.');
                }
            }
        }

        return response()->json([
            'message' => 'Role permissions saved.',
            ...$this->catalog->syncPermissionsMatrix($validated['access']),
        ]);
    }
}
