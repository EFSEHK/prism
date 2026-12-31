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
            'access.*.*' => 'string|in:none,read,write',
        ]);

        return response()->json([
            'message' => 'Role permissions saved.',
            ...$this->catalog->syncPermissionsMatrix($validated['access']),
        ]);
    }
}
