/** Spatie permission name → feature module and required access level. */
export const FEATURE_PERMISSION_MAP = {
  view_dashboard: { modules: ['dashboard'], level: 'read' },
  view_parent_dashboard: { modules: ['dashboard'], level: 'read', roles: ['parent'] },
  view_student_dashboard: { modules: ['dashboard'], level: 'read', roles: ['student'] },
  manage_users: { modules: ['users'], level: 'write' },
  manage_roles: { modules: ['permissions'], level: 'write' },
  manage_permissions: { modules: ['permissions'], level: 'write' },
  manage_academic_structure: { modules: ['configuration'], level: 'write' },
  manage_student_roster: { modules: ['configuration'], level: 'write' },
  import_aims_data: { modules: ['aims-import'], level: 'write' },
  mark_attendance: { modules: ['attendance'], level: 'write', action: 'mark' },
  verify_attendance: { modules: ['attendance'], level: 'write', action: 'approve' },
  view_attendance_reports: { modules: ['attendance', 'reports'], level: 'read' },
  view_own_attendance: { modules: ['attendance'], level: 'read', roles: ['parent', 'student'] },
  manage_assessments: { modules: ['marks'], level: 'write', action: 'assessments' },
  enter_marks: { modules: ['marks'], level: 'write', action: 'enter' },
  verify_marks: { modules: ['marks'], level: 'write', action: 'verify' },
  view_marks_reports: { modules: ['marks', 'reports'], level: 'read' },
  view_own_marks: { modules: ['marks'], level: 'read', roles: ['parent', 'student'] },
  post_homework: { modules: ['homework'], level: 'write', action: 'post' },
  approve_homework: { modules: ['homework'], level: 'write', action: 'approve' },
  view_own_homework: { modules: ['homework'], level: 'read', roles: ['parent', 'student'] },
  manage_timetable: { modules: ['timetable'], level: 'write' },
  manage_online_classes: { modules: ['online'], level: 'write', action: 'create' },
  approve_online_classes: { modules: ['online'], level: 'write', action: 'approve' },
  view_own_online_classes: { modules: ['online'], level: 'read', roles: ['parent', 'student'] },
  manage_fee_vouchers: { modules: ['fees'], level: 'write' },
  view_fee_accounting: { modules: ['fees', 'reports'], level: 'read' },
  publish_user_broadcasts: { modules: ['notifications'], level: 'write' },
  manage_leave_requests: { modules: ['leave'], level: 'write', action: 'decide', roles: ['superadmin', 'admin', 'developer', 'section_head', 'principal', 'vice_principal', 'class_incharge', 'teacher', 'computer_operator'] },
  approve_notification_dispatches: { modules: ['approvals'], level: 'write' },
}

export function accessMeets(actual, required) {
  const rank = { none: 0, read: 1, write: 2 }
  return (rank[actual] ?? 0) >= (rank[required] ?? 0)
}
