<?php

namespace App\Http\Controllers\Api\Efsc;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\Request;

class ParentStudentLinkController extends Controller
{
    public function store(Request $request, Student $student)
    {
        abort_unless($request->user()->can('manage_student_roster'), 403);

        $data = $request->validate([
            'parent_user_id' => 'required|integer|exists:users,id',
        ]);

        $parent = User::query()->findOrFail($data['parent_user_id']);
        abort_unless($parent->hasRole('parent'), 422, 'User is not a parent.');

        $student->parents()->syncWithoutDetaching([$parent->id]);

        return response()->json([
            'student_id' => $student->id,
            'parents' => $this->parentPayload($student),
        ]);
    }

    public function destroy(Request $request, Student $student, User $user)
    {
        abort_unless($request->user()->can('manage_student_roster'), 403);

        $student->parents()->detach($user->id);

        return response()->json([
            'message' => 'Parent detached',
            'student_id' => $student->id,
            'parents' => $this->parentPayload($student),
        ]);
    }

    /**
     * @return list<array{id: int, name: string, email: string}>
     */
    private function parentPayload(Student $student): array
    {
        return $student->parents()
            ->get(['users.id', 'users.name', 'users.email'])
            ->map(fn (User $parent) => [
                'id' => $parent->id,
                'name' => $parent->name,
                'email' => $parent->email,
            ])
            ->values()
            ->all();
    }
}
