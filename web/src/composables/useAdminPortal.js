import { computed } from 'vue'
import { useRoles } from './useRoles'
import { usePermissions } from './usePermissions'
import { useModulesStore } from '../stores/modules'

/** Admin portal card id → module catalog id */
const PORTAL_MODULE_IDS = {
  apps: 'apps',
  'aims-import': 'aims-import',
  users: 'users',
  academic: 'configuration',
  'staff-assignments': 'configuration',
  permissions: 'permissions',
  settings: 'settings',
  audit: 'audit',
}

/**
 * Central registry for admin portal links.
 * Visibility follows the Apps page module catalog when loaded.
 */
export function useAdminPortal() {
  const {
    canManageUsers,
    canManageApps,
    isSuperadmin,
  } = useRoles()
  const { canConfigure, canImportAims, can, hasRole } = usePermissions()
  const modules = useModulesStore()

  const portalFallbacks = computed(() => ({
    apps: canManageApps.value,
    'aims-import': canImportAims.value,
    users: canManageUsers.value,
    academic: canConfigure.value,
    'staff-assignments': canConfigure.value,
    permissions: isSuperadmin.value,
    settings: can('manage_academic_structure') || hasRole('superadmin', 'admin'),
    audit: hasRole('superadmin', 'admin'),
  }))

  function linkVisible(linkId) {
    const moduleId = PORTAL_MODULE_IDS[linkId]
    return modules.canAccessModule(moduleId, portalFallbacks.value[linkId] ?? false)
  }

  const links = computed(() => [
    {
      id: 'apps',
      title: 'Apps',
      description: 'Control which modules each role can see and whether they are live or coming soon.',
      path: '/admin/apps',
      accent: '#7c3aed',
      icon: '◫',
      visible: linkVisible('apps'),
    },
    {
      id: 'aims-import',
      title: 'AIMS Import',
      description: 'Upload CSV exports from AIMS — students, attendance, fees, and results.',
      path: '/admin/aims-import',
      accent: '#2563eb',
      icon: '⇪',
      visible: linkVisible('aims-import'),
    },
    {
      id: 'users',
      title: 'Users',
      description: 'Manage staff accounts, roles, and impersonation for support.',
      path: '/admin/users',
      accent: '#0891b2',
      icon: '◎',
      visible: linkVisible('users'),
    },
    {
      id: 'academic',
      title: 'Academic config',
      description: 'Session years, areas, classes, sections, subjects, and enrollment.',
      path: '/admin/academic',
      accent: '#059669',
      icon: '▦',
      visible: linkVisible('academic'),
    },
    {
      id: 'staff-assignments',
      title: 'Staff assignments',
      description: 'Assign teachers to sections and subjects for report and approval scoping.',
      path: '/admin/staff-assignments',
      accent: '#0d9488',
      icon: '⊡',
      visible: linkVisible('staff-assignments'),
    },
    {
      id: 'permissions',
      title: 'Permissions',
      description: 'Set hidden, read, write, and action access for each role and feature.',
      path: '/admin/permissions',
      accent: '#d97706',
      icon: '⚿',
      visible: linkVisible('permissions'),
    },
    {
      id: 'settings',
      title: 'Settings',
      description: 'School name, attendance and pass-mark defaults, and notification toggles.',
      path: '/admin/settings',
      accent: '#4f46e5',
      icon: '⚙',
      visible: linkVisible('settings'),
    },
    {
      id: 'audit',
      title: 'Audit log',
      description: 'Who did what. Passwords and tokens are left out of new entries.',
      path: '/admin/audit-log',
      accent: '#64748b',
      icon: '☰',
      visible: linkVisible('audit'),
    },
  ])

  const visibleLinks = computed(() => links.value.filter((link) => link.visible))

  const canAccessAdminPortal = computed(() => visibleLinks.value.length > 0)

  return {
    links,
    visibleLinks,
    canAccessAdminPortal,
  }
}
