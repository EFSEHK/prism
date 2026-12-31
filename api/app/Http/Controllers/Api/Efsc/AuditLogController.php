<?php

namespace App\Http\Controllers\Api\Efsc;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AuditRedactor;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(app(\App\Services\FeatureAccess::class)->canRead($request->user(), 'audit'), 403);

        $filters = $request->validate([
            'date' => 'nullable|date',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'causer' => 'nullable|integer',
            'log_name' => 'nullable|string|max:255',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $query = Activity::query()->latest('id');

        if (! empty($filters['date'])) {
            $query->whereDate('created_at', $filters['date']);
        }
        if (! empty($filters['from'])) {
            $query->whereDate('created_at', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->whereDate('created_at', '<=', $filters['to']);
        }
        if (! empty($filters['causer'])) {
            $query->where('causer_type', User::class)
                ->where('causer_id', (int) $filters['causer']);
        }
        if (! empty($filters['log_name'])) {
            $query->where('log_name', $filters['log_name']);
        }

        $page = $query->paginate((int) ($filters['per_page'] ?? 25));
        $page->getCollection()->transform(function (Activity $activity) {
            $properties = $activity->properties;
            $raw = is_object($properties) && method_exists($properties, 'toArray')
                ? $properties->toArray()
                : (array) $properties;
            $activity->setAttribute('properties', AuditRedactor::redact($raw));

            return $activity;
        });

        return response()->json($page);
    }
}
