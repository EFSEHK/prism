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
        abort_unless(app(\App\Services\FeatureAccess::class)->canRead($request->user(), 'settings'), 403);

        return response()->json(
            NotificationFeature::query()->orderBy('module_code')->orderBy('name')->get()
        );
    }

    public function update(Request $request, NotificationFeature $notificationFeature)
    {
        $access = app(\App\Services\FeatureAccess::class);
        abort_unless(
            $access->canWrite($request->user(), 'settings') || $access->canWrite($request->user(), 'configuration'),
            403
        );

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
