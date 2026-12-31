import { computed } from 'vue'
import { useAuthStore } from '../stores/auth'
import { useViewAsStore } from '../stores/viewAs'
import { useModulesStore } from '../stores/modules'

export function useRoles() {
  const auth = useAuthStore()
  const viewAs = useViewAsStore()
  const modules = useModulesStore()

  const actualRoles = computed(() => (auth.user?.roles || []).map((r) => r.name))

  const roles = computed(() => {
    if (viewAs.isImpersonating) {
      return (viewAs.impersonateUser?.roles || []).map((r) => r.name)
    }
    if (viewAs.active) return [viewAs.role]
    return actualRoles.value
  })

  const isActuallySuperadmin = computed(() => actualRoles.value.includes('superadmin'))

  const canViewAs = computed(() =>
    !viewAs.isImpersonating
    && isActuallySuperadmin.value,
  )

  const canImpersonateUsers = computed(() =>
    isActuallySuperadmin.value && !viewAs.isImpersonating && !viewAs.active,
  )

  const canManageUsers = computed(() =>
    modules.canReadModule('users', roles.value.some((n) => ['superadmin', 'admin', 'computer_operator'].includes(n))),
  )

  const canManageApps = computed(() =>
    modules.canReadModule('apps', roles.value.some((n) => ['superadmin', 'developer'].includes(n))),
  )

  const canEditUsers = computed(() =>
    modules.canWriteModule('users', roles.value.some((n) => ['superadmin', 'admin'].includes(n))),
  )

  const isSuperadmin = computed(() => roles.value.includes('superadmin'))
  const isParent = computed(() => roles.value.includes('parent'))
  const isStudent = computed(() => roles.value.includes('student'))
  const isLearner = computed(() => isParent.value || isStudent.value)

  const canApprove = computed(() =>
    roles.value.some((n) =>
      ['superadmin', 'admin', 'principal', 'vice_principal', 'section_head', 'class_incharge'].includes(n)
    )
  )

  const canStaff = computed(() =>
    roles.value.some((n) =>
      ['superadmin', 'admin', 'principal', 'vice_principal', 'section_head', 'class_incharge', 'teacher', 'computer_operator'].includes(n)
    )
  )

  const canTimetable = computed(() =>
    roles.value.some((n) => ['superadmin', 'admin', 'computer_operator', 'teacher'].includes(n))
  )

  const canFees = computed(() =>
    roles.value.some((n) => ['superadmin', 'admin', 'accountant', 'computer_operator'].includes(n))
  )

  const canBroadcasts = computed(() =>
    roles.value.some((n) =>
      ['superadmin', 'admin', 'principal', 'vice_principal', 'section_head', 'class_incharge', 'teacher', 'computer_operator'].includes(n)
    )
  )

  const canLeave = computed(() =>
    roles.value.some((n) =>
      ['superadmin', 'admin', 'section_head', 'parent'].includes(n)
    )
  )

  return {
    roles,
    actualRoles,
    canViewAs,
    canImpersonateUsers,
    isActuallySuperadmin,
    canManageUsers,
    canManageApps,
    canEditUsers,
    isSuperadmin,
    isParent,
    isStudent,
    isLearner,
    canApprove,
    canStaff,
    canTimetable,
    canFees,
    canBroadcasts,
    canLeave,
  }
}
