<?php

namespace App\Http\Controllers\Api\Efsc;

use App\Http\Controllers\Controller;
use App\Models\NotificationFeature;
use App\Services\Notifications\NotificationPolicyResolver;
use Illuminate\Http\Request;

class NotificationFeatureController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeManage($request);

        return response()->json(
            NotificationFeature::query()->orderBy('module_code')->orderBy('name')->get()
        );
    }

    public function update(Request $request, NotificationFeature $notificationFeature)
    {
        $this->authorizeManage($request);

        $data = $request->validate([
            'is_active' => 'required|boolean',
        ]);

        $notificationFeature->update([
            'is_active' => $data['is_active'],
        ]);

        NotificationPolicyResolver::forgetFeatureCache($notificationFeature);

        return response()->json($notificationFeature->fresh());
    }

    private function authorizeManage(Request $request): void
    {
        $user = $request->user();
        abort_unless(
            $user->can('manage_academic_structure') || $user->hasAnyRole(['superadmin', 'admin']),
            403
        );
    }
}
