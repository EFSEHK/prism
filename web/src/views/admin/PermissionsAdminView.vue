<template>
  <div>
    <AdminBackNav />
    <h1>Roles and permissions</h1>
    <p class="muted">
      Superadmin only. First column is the role. Each feature cell is
      <strong>—</strong> (hidden), <strong>Read</strong> (can see), or
      <strong>Write</strong> (can see and add/edit).
    </p>

    <div class="tabs">
      <button type="button" :class="{ active: tab === 'role' }" @click="tab = 'role'">By role</button>
      <button type="button" :class="{ active: tab === 'user' }" @click="tab = 'user'">By user</button>
    </div>

    <div v-if="err" class="error">{{ err }}</div>
    <div v-if="msg" class="ok">{{ msg }}</div>

    <div v-if="tab === 'role'" class="card matrix-card">
      <div class="toolbar">
        <button type="button" class="primary" :disabled="saving || loading" @click="saveMatrix">
          {{ saving ? 'Saving…' : 'Save permissions' }}
        </button>
        <button type="button" :disabled="loading || saving" @click="loadMatrix">Refresh</button>
      </div>

      <p v-if="loading" class="muted">Loading…</p>

      <div v-else class="matrix-wrap">
        <table class="matrix">
          <thead>
            <tr>
              <th class="role-col">Role</th>
              <th v-for="feature in features" :key="feature.id" :title="feature.label">
                <span>{{ feature.label }}</span>
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="role in roles" :key="role.name">
              <th class="role-col" scope="row">{{ role.label }}</th>
              <td v-for="feature in features" :key="`${role.name}-${feature.id}`">
                <select
                  class="access-select"
                  :class="`level-${cellValue(role.name, feature.id)}`"
                  :value="cellValue(role.name, feature.id)"
                  :disabled="saving || cellLocked(role.name, feature)"
                  :aria-label="`${role.label} ${feature.label}`"
                  @change="setCell(role.name, feature.id, $event.target.value)"
                >
                  <option value="none">—</option>
                  <option value="read">Read</option>
                  <option v-if="!feature.read_only" value="write">Write</option>
                </select>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <div v-else class="card">
      <label class="field-label">User</label>
      <SearchableSelect
        v-model="selectedUserId"
        :options="userOptions"
        placeholder="Select…"
        search-placeholder="Search users…"
        @change="loadUserPerms"
      />
      <p v-if="userRoles.length"><strong>Roles:</strong> {{ userRoles.map((r) => r.name).join(', ') }}</p>
      <p class="muted small">Check permissions granted directly to this user (in addition to role access).</p>
      <div v-if="selectedUserId" class="perm-grid">
        <label v-for="p in permissions" :key="p.id" class="perm-item">
          <input type="checkbox" :value="p.id" v-model="userDirectPermIds" />
          {{ p.name }}
        </label>
      </div>
      <button v-if="selectedUserId" type="button" class="primary" :disabled="saving" @click="saveUserPerms">
        {{ saving ? 'Saving…' : 'Save direct permissions' }}
      </button>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import api from '../../api/client'
import SearchableSelect from '../../components/SearchableSelect.vue'
import AdminBackNav from '../../components/AdminBackNav.vue'
import { useModulesStore } from '../../stores/modules'

const modulesStore = useModulesStore()
const tab = ref('role')
const roles = ref([])
const features = ref([])
const access = ref({})
const permissions = ref([])
const users = ref([])
const selectedUserId = ref('')
const userRoles = ref([])
const userDirectPermIds = ref([])
const loading = ref(false)
const saving = ref(false)
const err = ref('')
const msg = ref('')

const userOptions = computed(() =>
  users.value.map((u) => ({ value: u.id, label: `${u.name} (${u.email})` })),
)

onMounted(async () => {
  await Promise.all([loadMatrix(), loadUsers()])
})

async function loadMatrix() {
  loading.value = true
  err.value = ''
  try {
    const { data } = await api.get('/efsc/permissions-matrix')
    roles.value = data?.roles ?? []
    features.value = data?.features ?? []
    access.value = data?.access ?? {}
  } catch (e) {
    err.value = e.response?.data?.message || 'Failed to load permissions'
  } finally {
    loading.value = false
  }
}

async function loadUsers() {
  try {
    const [p, u] = await Promise.all([
      api.get('/permissions'),
      api.get('/users'),
    ])
    permissions.value = p.data?.data ?? p.data ?? []
    users.value = u.data ?? []
  } catch (e) {
    if (!err.value) err.value = e.response?.data?.message || 'Failed to load users'
  }
}

function cellValue(roleName, featureId) {
  return access.value?.[featureId]?.[roleName] || 'none'
}

function cellLocked(roleName, feature) {
  if (roleName === 'superadmin') return true
  if (feature.editable === false) return true
  return (feature.locked_roles || []).includes(roleName)
}

function setCell(roleName, featureId, value) {
  const next = { ...(access.value[featureId] || {}) }
  next[roleName] = value
  access.value = { ...access.value, [featureId]: next }
}

async function saveMatrix() {
  saving.value = true
  err.value = ''
  msg.value = ''
  try {
    const { data } = await api.put('/efsc/permissions-matrix', { access: access.value })
    roles.value = data?.roles ?? roles.value
    features.value = data?.features ?? features.value
    access.value = data?.access ?? access.value
    msg.value = data?.message || 'Role permissions saved.'
    try {
      await modulesStore.fetchModules('web')
    } catch {
      /* nav refresh best-effort */
    }
  } catch (e) {
    err.value = e.response?.data?.message || 'Save failed'
  } finally {
    saving.value = false
  }
}

async function loadUserPerms() {
  if (!selectedUserId.value) return
  const { data: r } = await api.get(`/users/${selectedUserId.value}/roles`)
  userRoles.value = r?.data ?? r ?? []
  const { data: perms } = await api.get(`/users/${selectedUserId.value}/permissions`)
  const direct = perms?.direct_permissions ?? perms?.direct ?? perms ?? []
  userDirectPermIds.value = (Array.isArray(direct) ? direct : []).map((x) => x.id)
}

async function saveUserPerms() {
  saving.value = true
  err.value = ''
  msg.value = ''
  try {
    const { data: perms } = await api.get(`/users/${selectedUserId.value}/permissions`)
    const direct = perms?.direct_permissions ?? perms?.direct ?? perms ?? []
    const existing = (Array.isArray(direct) ? direct : []).map((x) => x.id)
    for (const pid of existing) {
      if (!userDirectPermIds.value.includes(pid)) {
        await api.post('/permissions/remove-from-user', { user_id: selectedUserId.value, permission_id: pid })
      }
    }
    for (const pid of userDirectPermIds.value) {
      if (!existing.includes(pid)) {
        await api.post('/permissions/assign-to-user', { user_id: selectedUserId.value, permission_id: pid })
      }
    }
    msg.value = 'Direct permissions saved.'
  } catch (e) {
    err.value = e.response?.data?.message || 'Save failed'
  } finally {
    saving.value = false
  }
}
</script>

<style scoped>
.muted { color: #71717a; }
.small { font-size: 0.85rem; }
.ok { color: #15803d; font-size: 0.9rem; }
.error { color: #b91c1c; margin: 0.5rem 0; }
.tabs { display: flex; gap: 0.5rem; margin: 1rem 0; }
.tabs button { padding: 0.5rem 1rem; border: 1px solid #d4d4d8; background: #fff; cursor: pointer; border-radius: 6px; }
.tabs button.active { background: #2563eb; color: #fff; border-color: #2563eb; }
.toolbar { display: flex; gap: 0.5rem; margin: 0 0 1rem; flex-wrap: wrap; }
.matrix-card { overflow: hidden; }
.matrix-wrap { overflow: auto; max-height: min(70vh, 720px); border: 1px solid #e4e4e7; border-radius: 8px; }
.matrix { border-collapse: separate; border-spacing: 0; min-width: 100%; font-size: 0.82rem; }
.matrix th, .matrix td { border-bottom: 1px solid #e4e4e7; border-right: 1px solid #f4f4f5; padding: 0.4rem 0.45rem; text-align: center; background: #fff; }
.matrix thead th { position: sticky; top: 0; z-index: 2; background: #f4f4f5; font-weight: 600; vertical-align: bottom; }
.matrix thead th span { display: inline-block; max-width: 5.5rem; line-height: 1.2; }
.role-col {
  position: sticky;
  left: 0;
  z-index: 3;
  text-align: left !important;
  min-width: 10.5rem;
  background: #1e3a5f !important;
  color: #f8fafc;
  font-weight: 700;
}
.matrix thead .role-col { z-index: 4; background: #172554 !important; }
.access-select {
  width: 5.6rem;
  padding: 0.2rem 0.3rem;
  border-radius: 6px;
  border: 1px solid #d4d4d8;
  background: #fff;
}
.access-select.level-none { color: #71717a; }
.access-select.level-read { background: #eff6ff; border-color: #93c5fd; color: #1d4ed8; }
.access-select.level-write { background: #ecfdf5; border-color: #6ee7b7; color: #047857; }
.access-select:disabled { opacity: 0.75; cursor: not-allowed; }
.perm-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 0.35rem; margin: 1rem 0; max-height: 360px; overflow: auto; }
.perm-item {
  font-size: 0.85rem;
  display: flex;
  gap: 0.35rem;
  align-items: flex-start;
  justify-content: flex-start;
  text-align: left;
  width: 100%;
  cursor: pointer;
}
.perm-item input[type="checkbox"] {
  display: inline-block;
  width: auto;
  margin: 0.15rem 0 0;
  flex-shrink: 0;
}
.field-label {
  display: block;
  font-size: 0.85rem;
  font-weight: 600;
}
</style>
