<?php

namespace App\Http\Controllers\Api\Efsc;

use App\Http\Controllers\Controller;
use App\Models\SchoolSetting;
use Illuminate\Http\Request;

class SchoolSettingsController extends Controller
{
    public function show(Request $request)
    {
        $this->authorizeManage($request);

        return response()->json(SchoolSetting::current());
    }

    public function update(Request $request)
    {
        $this->authorizeManage($request);

        $data = $request->validate([
            'school_name' => 'sometimes|nullable|string|max:255',
            'address' => 'sometimes|nullable|string|max:2000',
            'attendance_threshold_percent' => 'sometimes|integer|min:0|max:100',
            'pass_mark' => 'sometimes|integer|min:0|max:100',
            'contact' => 'sometimes|nullable|string|max:255',
        ]);

        $row = SchoolSetting::query()->orderBy('id')->first();
        if (! $row) {
            $row = new SchoolSetting([
                'attendance_threshold_percent' => 75,
                'pass_mark' => 40,
            ]);
        }

        $row->fill($data);
        $row->save();

        return response()->json($row->fresh());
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
