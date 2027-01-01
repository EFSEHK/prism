<?php

namespace App\Http\Middleware;

use App\Services\FeatureAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureFeatureAccess
{
    public function __construct(
        private readonly FeatureAccess $access,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        $moduleId = $this->moduleFor($request);
        if ($moduleId === null) {
            return $next($request);
        }

        $needsWrite = ! in_array(strtoupper($request->method()), ['GET', 'HEAD', 'OPTIONS'], true);

        if ($needsWrite && $this->isLearnerOwnedMutation($request, $user, $moduleId)) {
            abort_unless($this->access->canRead($user, $moduleId), 403, 'You do not have access to this feature.');
        } elseif ($needsWrite) {
            $action = $this->actionFor($request, $moduleId);
            $allowed = $action !== null
                ? $this->access->canAction($user, $moduleId, $action)
                : $this->access->canWrite($user, $moduleId);
            if (! $allowed && $moduleId === 'settings') {
                $allowed = $this->access->canWrite($user, 'configuration');
            }
            abort_unless($allowed, 403, 'Write access required.');
        } else {
            abort_unless($this->access->canRead($user, $moduleId), 403, 'You do not have access to this feature.');
        }

        return $next($request);
    }

    private function isLearnerOwnedMutation(Request $request, $user, string $moduleId): bool
    {
        if (! method_exists($user, 'hasAnyRole') || ! $user->hasAnyRole(['parent', 'student'])) {
            return false;
        }

        $path = trim($request->path(), '/');
        if (str_starts_with($path, 'api/')) {
            $path = substr($path, 4);
        }

        if ($moduleId === 'fees' && str_starts_with($path, 'efsc/fee-vouchers') && strtoupper($request->method()) === 'PATCH') {
            return true;
        }

        return false;
    }

    private function actionFor(Request $request, string $moduleId): ?string
    {
        $path = trim($request->path(), '/');
        if (str_starts_with($path, 'api/')) {
            $path = substr($path, 4);
        }
        return match ($moduleId) {
            'attendance' => str_contains($path, '/verify') ? 'approve' : 'mark',
            'marks' => str_starts_with($path, 'efsc/assessments')
                ? 'assessments'
                : (str_contains($path, '/verify') ? 'verify' : 'enter'),
            'homework' => preg_match('#/(approve|reject)$#', $path) === 1 ? 'approve' : 'post',
            'online' => preg_match('#/(approve|reject)$#', $path) === 1 ? 'approve' : 'create',
            'leave' => str_contains($path, '/decide') ? 'decide' : 'submit',
            default => null,
        };
    }

    private function moduleFor(Request $request): ?string
    {
        $path = trim($request->path(), '/');
        if (str_starts_with($path, 'api/')) {
            $path = substr($path, 4);
        }

        if ($this->isSharedPath($path)) {
            return null;
        }

        $map = [
            'users' => 'users',
            'efsc/apps' => 'apps',
            'efsc/permissions-matrix' => 'permissions',
            'efsc/aims-import' => 'aims-import',
            'efsc/import/aims' => 'aims-import',
            'efsc/attendance' => 'attendance',
            'efsc/assessments' => 'marks',
            'efsc/mark-sheets' => 'marks',
            'efsc/homework' => 'homework',
            'efsc/timetable' => 'timetable',
            'efsc/online-classes' => 'online',
            'efsc/fee-vouchers' => 'fees',
            'efsc/fee-deposits' => 'fees',
            'efsc/reports' => 'reports',
            'efsc/school-settings' => 'settings',
            'efsc/notification-features' => 'settings',
            'efsc/audit-log' => 'audit',
            'efsc/broadcasts' => 'notifications',
            'efsc/leave-requests' => 'leave',
            'efsc/notification-dispatches' => 'approvals',
            'efsc/staff-assignments' => 'configuration',
            'efsc/promotions' => 'configuration',
            'efsc/dashboard' => 'dashboard',
        ];

        foreach ($map as $prefix => $moduleId) {
            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                return $moduleId;
            }
        }

        if (preg_match('#^efsc/students/\d+/report-card$#', $path) === 1) {
            return 'reports';
        }

        if (str_starts_with($path, 'efsc/academic') && ! in_array(strtoupper($request->method()), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return 'configuration';
        }

        if (preg_match('#^efsc/students#', $path) === 1 && ! in_array(strtoupper($request->method()), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return 'configuration';
        }

        return null;
    }

    private function isSharedPath(string $path): bool
    {
        $shared = [
            'user',
            'logout',
            'view-as/roles',
            'efsc/modules',
            'efsc/learner/dashboard',
            'efsc/device-tokens',
            'efsc/in-app-notifications',
            'efsc/students/search',
            'navigations',
            'navigations/active',
        ];

        foreach ($shared as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                return true;
            }
        }

        if (preg_match('#^efsc/academic#', $path) === 1) {
            return in_array(strtoupper(request()->method()), ['GET', 'HEAD', 'OPTIONS'], true);
        }

        if (preg_match('#^efsc/students#', $path) === 1 && ! str_contains($path, 'report-card')) {
            return in_array(strtoupper(request()->method()), ['GET', 'HEAD', 'OPTIONS'], true);
        }

        return false;
    }
}
