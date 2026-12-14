<template>
  <div>
    <AdminBackNav />
    <h1>Audit log</h1>
    <p class="muted">Request and activity history. Passwords and tokens are omitted from new entries.</p>

    <div class="card">
      <div class="filters">
        <label>Date
          <input v-model="filters.date" type="date" />
        </label>
        <label>Causer user id
          <input v-model="filters.causer" inputmode="numeric" placeholder="User id" />
        </label>
        <label>Log name
          <input v-model="filters.log_name" placeholder="Frontend Request" />
        </label>
      </div>
      <button type="button" class="primary" :disabled="loading" @click="load">
        {{ loading ? 'Loading…' : 'Load' }}
      </button>
      <p v-if="err" class="error">{{ err }}</p>
    </div>

    <div class="card">
      <p v-if="!loading && rows.length === 0" class="muted">No matching activity.</p>
      <div v-if="rows.length" class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>When</th>
              <th>Log</th>
              <th>Description</th>
              <th>Causer</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in rows" :key="row.id">
              <td>{{ row.created_at }}</td>
              <td>{{ row.log_name }}</td>
              <td>{{ row.description }}</td>
              <td>{{ row.causer_id || '—' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue'
import api from '../../api/client'
import AdminBackNav from '../../components/AdminBackNav.vue'

const filters = reactive({
  date: '',
  causer: '',
  log_name: '',
})
const rows = ref([])
const loading = ref(false)
const err = ref('')

async function load() {
  loading.value = true
  err.value = ''
  try {
    const params = {}
    if (filters.date) params.date = filters.date
    if (filters.causer) params.causer = filters.causer
    if (filters.log_name) params.log_name = filters.log_name
    const { data } = await api.get('/efsc/audit-log', { params })
    rows.value = Array.isArray(data?.data) ? data.data : []
  } catch (e) {
    rows.value = []
    err.value = e.response?.data?.message || 'Failed to load audit log'
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<style scoped>
.muted { color: #71717a; }
.error { color: #b91c1c; }
.filters { display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: flex-end; margin-bottom: 0.75rem; }
.filters label { min-width: 10rem; }
.table-wrap { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
th, td { text-align: left; padding: 0.4rem 0.5rem; border-bottom: 1px solid #eee; }
</style>
