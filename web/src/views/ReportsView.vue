<template>
  <div>
    <h1>Reports</h1>
    <p class="muted">Read-only school reports. Export writes an audit entry for the signed-in user.</p>

    <div v-if="!available.length" class="card">
      <p class="muted">You do not have permission to run these reports.</p>
    </div>

    <template v-else>
      <div class="card">
        <div class="tabs">
          <button
            v-for="report in available"
            :key="report.id"
            type="button"
            :class="{ primary: active === report.id }"
            @click="active = report.id"
          >
            {{ report.label }}
          </button>
        </div>
        <div class="filters">
          <label>Academic year id
            <input v-model="filters.academic_year_id" inputmode="numeric" placeholder="Optional" />
          </label>
          <label>As of
            <input v-model="filters.as_of" type="date" />
          </label>
          <label>From
            <input v-model="filters.from" type="date" />
          </label>
          <label>To
            <input v-model="filters.to" type="date" />
          </label>
          <label class="check">
            <input v-model="filters.include_inactive" type="checkbox" />
            Include inactive students
          </label>
        </div>
        <p class="muted small">
          Active students only, unless you include inactive or choose a past academic year.
        </p>
        <div class="actions">
          <button type="button" class="primary" :disabled="loading" @click="run">
            {{ loading ? 'Loading…' : 'Run report' }}
          </button>
          <button type="button" class="secondary" :disabled="exporting" @click="downloadCsv">
            {{ exporting ? 'Exporting…' : 'Download CSV' }}
          </button>
        </div>
        <p v-if="err" class="error">{{ err }}</p>
      </div>

      <div v-if="can('view_marks_reports')" class="card">
        <h2>Report card</h2>
        <p class="muted small">PDF for one student. A past academic year includes inactive students.</p>
        <div class="filters">
          <label>Student id
            <input v-model="card.student_id" inputmode="numeric" placeholder="Student id" />
          </label>
          <label>Academic year id
            <input v-model="card.academic_year_id" inputmode="numeric" placeholder="Optional" />
          </label>
          <label class="check">
            <input v-model="card.include_inactive" type="checkbox" />
            Include inactive
          </label>
        </div>
        <button type="button" class="secondary" :disabled="cardBusy || !card.student_id" @click="downloadReportCard">
          {{ cardBusy ? 'Preparing…' : 'Download PDF' }}
        </button>
        <p v-if="cardErr" class="error">{{ cardErr }}</p>
      </div>

      <div class="card">
        <p v-if="metaLine" class="muted">{{ metaLine }}</p>
        <p v-if="ran && !loading && !err && rows.length === 0" class="muted">No rows for these filters.</p>
        <div v-if="rows.length" class="table-wrap">
          <table>
            <thead>
              <tr>
                <th v-for="col in columns" :key="col">{{ col }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(row, index) in rows" :key="index">
                <td v-for="col in columns" :key="col">{{ display(row[col]) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </template>
  </div>
</template>

<script setup>
import { computed, reactive, ref } from 'vue'
import api from '../api/client'
import { usePermissions } from '../composables/usePermissions'

const { can } = usePermissions()

const catalog = [
  { id: 'attendance-below-threshold', label: 'Attendance below threshold', permission: 'view_attendance_reports' },
  { id: 'class-result', label: 'Class result', permission: 'view_marks_reports' },
  { id: 'fee-defaulters', label: 'Fee defaulters', permission: 'view_fee_accounting' },
]

const available = computed(() => catalog.filter((report) => can(report.permission)))
const active = ref(available.value[0]?.id || 'attendance-below-threshold')
const filters = reactive({
  academic_year_id: '',
  as_of: '',
  from: '',
  to: '',
  include_inactive: false,
})
const rows = ref([])
const meta = ref(null)
const loading = ref(false)
const exporting = ref(false)
const err = ref('')
const ran = ref(false)
const card = reactive({
  student_id: '',
  academic_year_id: '',
  include_inactive: false,
})
const cardBusy = ref(false)
const cardErr = ref('')

const columns = computed(() => (rows.value[0] ? Object.keys(rows.value[0]) : []))

const metaLine = computed(() => {
  if (!meta.value) return ''
  const parts = []
  if (meta.value.school_name) parts.push(meta.value.school_name)
  if (meta.value.count != null) parts.push(`${meta.value.count} rows`)
  if (meta.value.threshold_percent != null) parts.push(`threshold ${meta.value.threshold_percent}%`)
  if (meta.value.pass_mark != null) parts.push(`pass mark ${meta.value.pass_mark}`)
  if (meta.value.include_inactive) parts.push('including inactive')
  if (meta.value.from || meta.value.to) parts.push(`${meta.value.from || '…'} to ${meta.value.to || '…'}`)
  return parts.join(' · ')
})

function params() {
  const query = {}
  if (filters.academic_year_id) query.academic_year_id = filters.academic_year_id
  if (filters.as_of) query.as_of = filters.as_of
  if (filters.from) query.from = filters.from
  if (filters.to) query.to = filters.to
  if (filters.include_inactive) query.include_inactive = 1
  return query
}

function display(value) {
  if (value === null || value === undefined || value === '') return '—'
  if (typeof value === 'boolean') return value ? 'yes' : 'no'
  return value
}

async function run() {
  loading.value = true
  err.value = ''
  ran.value = true
  try {
    const { data } = await api.get(`/efsc/reports/${active.value}`, { params: params() })
    rows.value = Array.isArray(data?.data) ? data.data : []
    meta.value = data?.meta || null
  } catch (e) {
    rows.value = []
    meta.value = null
    err.value = e.response?.data?.message || 'Failed to load report'
  } finally {
    loading.value = false
  }
}

async function downloadReportCard() {
  cardBusy.value = true
  cardErr.value = ''
  try {
    const query = {}
    if (card.academic_year_id) query.academic_year_id = card.academic_year_id
    if (card.include_inactive) query.include_inactive = 1
    const { data } = await api.get(`/efsc/students/${card.student_id}/report-card`, {
      params: query,
      responseType: 'blob',
    })
    const url = URL.createObjectURL(data)
    const link = document.createElement('a')
    link.href = url
    link.download = `report-card-${card.student_id}.pdf`
    link.click()
    URL.revokeObjectURL(url)
  } catch (e) {
    cardErr.value = e.response?.data?.message || 'Report card download failed'
  } finally {
    cardBusy.value = false
  }
}

async function downloadCsv() {
  exporting.value = true
  err.value = ''
  try {
    const { data } = await api.get(`/efsc/reports/${active.value}`, {
      params: { ...params(), format: 'csv' },
      responseType: 'blob',
    })
    const url = URL.createObjectURL(data)
    const link = document.createElement('a')
    link.href = url
    link.download = `${active.value}.csv`
    link.click()
    URL.revokeObjectURL(url)
  } catch (e) {
    err.value = e.response?.data?.message || 'CSV export failed'
  } finally {
    exporting.value = false
  }
}
</script>

<style scoped>
.muted { color: #71717a; }
.small { font-size: 0.85rem; }
.error { color: #b91c1c; }
.tabs, .actions, .filters { display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: flex-end; }
.filters label { min-width: 10rem; }
.check { display: flex; align-items: center; gap: 0.4rem; font-weight: 600; margin-bottom: 1rem; }
.check input { width: auto; margin: 0; }
.table-wrap { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
th, td { text-align: left; padding: 0.4rem 0.5rem; border-bottom: 1px solid #eee; white-space: nowrap; }
</style>
