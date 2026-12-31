<template>
  <div>
    <AdminBackNav />
    <div class="head">
      <div>
        <h1>Staff assignments</h1>
        <p class="muted">Assign teachers to sections and subjects for scoping reports and approvals.</p>
      </div>
      <button v-if="canWrite" type="button" class="primary" @click="openCreate">Add assignment</button>
    </div>

    <div v-if="err" class="error">{{ err }}</div>
    <div v-if="msg" class="ok">{{ msg }}</div>

    <div v-if="canWrite" class="card">
      <h2>Backfill suggestions</h2>
      <p class="muted small">From who marked attendance or posted homework. Review before applying.</p>
      <button type="button" :disabled="loadingSuggestions" @click="loadSuggestions">
        {{ loadingSuggestions ? 'Loading…' : 'Load suggestions' }}
      </button>
      <div v-if="suggestions.length" class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>User</th>
              <th>Section</th>
              <th>Study group</th>
              <th>Source</th>
              <th>Status</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(s, i) in suggestions" :key="i">
              <td>{{ s.user?.name || s.user_id }}</td>
              <td>{{ s.section_id || '—' }}</td>
              <td>{{ s.study_group_id || '—' }}</td>
              <td>{{ s.source }}</td>
              <td>{{ s.already_assigned ? 'Already assigned' : 'New' }}</td>
              <td>
                <button
                  v-if="!s.already_assigned"
                  type="button"
                  class="linkish"
                  @click="applySuggestion(s)"
                >
                  Assign
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <div class="card table-wrap">
      <h2>Current assignments</h2>
      <table v-if="items.length" class="data-table">
        <thead>
          <tr>
            <th>User</th>
            <th>Role</th>
            <th>Section</th>
            <th>Subject</th>
            <th>Study group</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="a in items" :key="a.id">
            <td>{{ a.user?.name }} <span class="muted">{{ a.user?.email }}</span></td>
            <td>{{ a.role_in_class }}</td>
            <td>{{ a.section?.name || '—' }}</td>
            <td>{{ a.subject?.name || '—' }}</td>
            <td>{{ a.studyGroup?.name || a.study_group?.name || '—' }}</td>
            <td>
              <button v-if="canWrite" type="button" class="linkish danger" @click="remove(a)">Remove</button>
            </td>
          </tr>
        </tbody>
      </table>
      <p v-else class="muted">No assignments yet.</p>
    </div>

    <div v-if="showForm" class="card">
      <h2>New assignment</h2>
      <label>User id <input v-model.number="form.user_id" type="number" /></label>
      <label>Role
        <select v-model="form.role_in_class">
          <option value="teacher">teacher</option>
          <option value="class_incharge">class_incharge</option>
          <option value="section_head">section_head</option>
          <option value="assistant">assistant</option>
        </select>
      </label>
      <label>Section id <input v-model.number="form.section_id" type="number" /></label>
      <label>Subject id <input v-model.number="form.subject_id" type="number" /></label>
      <label>Study group id <input v-model.number="form.study_group_id" type="number" /></label>
      <div class="row-actions">
        <button type="button" class="primary" :disabled="saving" @click="save">{{ saving ? 'Saving…' : 'Save' }}</button>
        <button type="button" @click="showForm = false">Cancel</button>
      </div>
    </div>

    <div v-if="canWrite" class="card">
      <h2>Bulk assign</h2>
      <p class="muted small">One user, multiple section/subject rows (JSON array of objects with section_id, subject_id, …).</p>
      <label>User id <input v-model.number="bulk.user_id" type="number" /></label>
      <label>Role
        <select v-model="bulk.role_in_class">
          <option value="teacher">teacher</option>
          <option value="class_incharge">class_incharge</option>
          <option value="section_head">section_head</option>
        </select>
      </label>
      <label>Assignments JSON
        <textarea v-model="bulk.json" rows="4" placeholder='[{"section_id":1,"subject_id":2}]'></textarea>
      </label>
      <button type="button" class="primary" :disabled="savingBulk" @click="saveBulk">
        {{ savingBulk ? 'Saving…' : 'Bulk create' }}
      </button>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import api from '../../api/client'
import AdminBackNav from '../../components/AdminBackNav.vue'
import { useModulesStore } from '../../stores/modules'

const modules = useModulesStore()
const canWrite = computed(() => modules.canWriteModule('configuration', false))
const items = ref([])
const suggestions = ref([])
const err = ref('')
const msg = ref('')
const showForm = ref(false)
const saving = ref(false)
const savingBulk = ref(false)
const loadingSuggestions = ref(false)

const form = ref({
  user_id: null,
  role_in_class: 'teacher',
  section_id: null,
  subject_id: null,
  study_group_id: null,
})

const bulk = ref({
  user_id: null,
  role_in_class: 'teacher',
  json: '[{"section_id":1}]',
})

async function load() {
  err.value = ''
  try {
    const { data } = await api.get('/efsc/staff-assignments', { params: { per_page: 100 } })
    items.value = data.data || data
  } catch (e) {
    err.value = e.response?.data?.message || 'Failed to load assignments'
  }
}

async function loadSuggestions() {
  loadingSuggestions.value = true
  err.value = ''
  try {
    const { data } = await api.get('/efsc/staff-assignments/backfill-suggestions')
    suggestions.value = data.suggestions || []
  } catch (e) {
    err.value = e.response?.data?.message || 'Failed to load suggestions'
  } finally {
    loadingSuggestions.value = false
  }
}

function openCreate() {
  showForm.value = true
  msg.value = ''
}

async function save() {
  saving.value = true
  err.value = ''
  msg.value = ''
  try {
    const payload = {
      user_id: form.value.user_id,
      role_in_class: form.value.role_in_class,
      section_id: form.value.section_id || null,
      subject_id: form.value.subject_id || null,
      study_group_id: form.value.study_group_id || null,
    }
    await api.post('/efsc/staff-assignments', payload)
    msg.value = 'Assignment created'
    showForm.value = false
    await load()
  } catch (e) {
    err.value = e.response?.data?.message || 'Save failed'
  } finally {
    saving.value = false
  }
}

async function applySuggestion(s) {
  err.value = ''
  try {
    await api.post('/efsc/staff-assignments', {
      user_id: s.user_id,
      role_in_class: s.role_in_class || 'teacher',
      section_id: s.section_id,
      study_group_id: s.study_group_id,
    })
    msg.value = 'Suggestion applied'
    s.already_assigned = true
    await load()
  } catch (e) {
    err.value = e.response?.data?.message || 'Assign failed'
  }
}

async function remove(a) {
  if (!confirm(`Remove assignment for ${a.user?.name || a.user_id}?`)) return
  try {
    await api.delete(`/efsc/staff-assignments/${a.id}`)
    msg.value = 'Removed'
    await load()
  } catch (e) {
    err.value = e.response?.data?.message || 'Delete failed'
  }
}

async function saveBulk() {
  savingBulk.value = true
  err.value = ''
  try {
    const assignments = JSON.parse(bulk.value.json)
    await api.post('/efsc/staff-assignments/bulk', {
      user_id: bulk.value.user_id,
      role_in_class: bulk.value.role_in_class,
      assignments,
    })
    msg.value = 'Bulk assignments created'
    await load()
  } catch (e) {
    err.value = e.response?.data?.message || e.message || 'Bulk failed'
  } finally {
    savingBulk.value = false
  }
}

onMounted(load)
</script>

<style scoped>
.head { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; margin-bottom: 1rem; }
.card { background: #fff; border: 1px solid #e5e7eb; border-radius: 8px; padding: 1rem; margin-bottom: 1rem; }
.muted { color: #6b7280; }
.small { font-size: 0.875rem; }
.error { color: #b91c1c; margin-bottom: 0.5rem; }
.ok { color: #047857; margin-bottom: 0.5rem; }
.data-table { width: 100%; border-collapse: collapse; }
.data-table th, .data-table td { text-align: left; padding: 0.5rem; border-bottom: 1px solid #e5e7eb; }
.linkish { background: none; border: none; color: #2563eb; cursor: pointer; }
.danger { color: #b91c1c; }
label { display: block; margin-bottom: 0.75rem; }
input, select, textarea { display: block; width: 100%; max-width: 28rem; margin-top: 0.25rem; padding: 0.4rem; }
.row-actions { display: flex; gap: 0.5rem; }
.primary { background: #111827; color: #fff; border: none; padding: 0.5rem 0.9rem; border-radius: 6px; cursor: pointer; }
</style>
