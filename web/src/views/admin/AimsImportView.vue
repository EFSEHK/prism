<template>
  <div>
    <AdminBackNav />
    <h1>AIMS Import</h1>
    <p class="muted">Upload CSV files exported from AIMS for SAP import. One import can run at a time.</p>

    <div v-if="err" class="error">{{ err }}</div>

    <div class="import-layout">
      <section class="import-options" aria-label="Import options">
        <h2 class="panel-title">Import options</h2>
        <div class="options-list">
          <div
            v-for="card in importCards"
            :key="card.type"
            class="card import-card"
            :class="{
              'is-active': activeType === card.type,
              'is-disabled': isImporting && activeType !== card.type,
            }"
          >
            <h3>{{ card.title }}</h3>
            <p class="muted small">{{ card.description }}</p>
            <input
              :ref="(el) => setFileRef(card.type, el)"
              type="file"
              accept=".csv,text/csv"
              class="file-input"
              :disabled="isImporting"
              @change="onFileChange(card.type, $event)"
            />
            <button
              type="button"
              class="primary"
              :disabled="!files[card.type] || isImporting"
              @click="runImport(card.type)"
            >
              {{ loading[card.type] ? 'Importing…' : 'Import' }}
            </button>
          </div>
        </div>
      </section>

      <aside class="import-activity card" aria-label="Import activity">
        <h2 class="panel-title">What's happening</h2>

        <div v-if="isImporting" class="activity-block activity-busy">
          <p class="activity-status">
            Importing <strong>{{ activeCardTitle }}</strong>…
          </p>
          <p class="muted small">
            {{ activeFileName || 'Uploading file' }}. Other import options are locked until this finishes.
          </p>
          <div class="progress-bar" aria-hidden="true">
            <span class="progress-bar-indeterminate" />
          </div>
        </div>

        <div v-else-if="lastResult" class="activity-block">
          <p class="activity-status">
            Last import: <strong>{{ lastResultTitle }}</strong>
          </p>
          <div class="result-panel">
            <p>
              Processed: {{ lastResult.processed }} ·
              Succeeded: {{ lastResult.succeeded }} ·
              Skipped: {{ lastResult.skipped }} ·
              Failed: {{ lastResult.failed }}
            </p>
            <details v-if="lastResult.errors?.length">
              <summary>{{ lastResult.errors.length }} issue(s)</summary>
              <ul class="error-list">
                <li v-for="(e, i) in lastResult.errors.slice(0, 50)" :key="i">{{ e }}</li>
              </ul>
            </details>
          </div>
        </div>

        <div v-else class="activity-block activity-idle">
          <p class="muted">No import running. Choose a file on the left and click Import.</p>
        </div>

        <div class="activity-logs">
          <h3>Recent imports</h3>
          <div v-if="logsLoading" class="muted">Loading…</div>
          <div v-else-if="!logs.length" class="muted">No imports yet.</div>
          <div v-else class="table-wrap">
            <table class="data-table">
              <thead>
                <tr>
                  <th>When</th>
                  <th>Type</th>
                  <th>File</th>
                  <th>User</th>
                  <th>Result</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="log in logs" :key="log.id">
                  <td>{{ formatDate(log.created_at) }}</td>
                  <td>{{ log.data_type }}</td>
                  <td>{{ log.filename }}</td>
                  <td>{{ log.user?.name ?? '—' }}</td>
                  <td>
                    {{ log.stats?.succeeded ?? 0 }} ok /
                    {{ log.stats?.skipped ?? 0 }} skip /
                    {{ log.stats?.failed ?? 0 }} fail
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </aside>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import api from '../../api/client'
import AdminBackNav from '../../components/AdminBackNav.vue'

const importCards = [
  { type: 'students', title: 'Students', description: 'AIMS export: admission_no, cnic, full_name, father_name, class_label (e.g. 11TH BLUE BOYS), roll_no, status=ADMITTED. Also accepts uid / student name / father / class / roll no aliases.', endpoint: 'students' },
  { type: 'attendance', title: 'Attendance', description: 'AIMS daily attendance: student_uid, student_r_uid, student_cnic, student_id, attendance_date, attendance_status (1–4), status', endpoint: 'attendance' },
  { type: 'fee_vouchers', title: 'Fee vouchers', description: 'AIMS fee vouchers: student_uid…, voucher, voucher_type, voucher_no, voucher_month, due_date, voucher_status, total_due, total_paid', endpoint: 'fee-vouchers' },
  { type: 'fee_deposits', title: 'Fee deposits', description: 'AIMS fee deposits: student_uid…, voucher, amount, fee_date, voucher_month, voucher_status', endpoint: 'fee-deposits' },
  { type: 'test_results', title: 'Test results', description: 'AIMS student_tests_export: student_uid…, subject, test_number, test_date, total_marks, obtained_marks, status', endpoint: 'test-results' },
  { type: 'exam_results', title: 'Exam results', description: 'AIMS student_exams_export: student_uid…, exam_name, subject, exam_date, total_marks, obtained_marks, status', endpoint: 'exam-results' },
]

const files = reactive({})
const fileRefs = {}
const loading = reactive({})
const results = reactive({})
const lastResultType = ref(null)
const logs = ref([])
const logsLoading = ref(false)
const err = ref('')

const activeType = computed(() => importCards.find((c) => loading[c.type])?.type ?? null)
const isImporting = computed(() => !!activeType.value)
const activeCardTitle = computed(() => importCards.find((c) => c.type === activeType.value)?.title ?? '')
const activeFileName = computed(() => (activeType.value ? files[activeType.value]?.name : '') || '')
const lastResult = computed(() => (lastResultType.value ? results[lastResultType.value] : null))
const lastResultTitle = computed(() => importCards.find((c) => c.type === lastResultType.value)?.title ?? lastResultType.value)

function setFileRef(type, el) {
  if (el) fileRefs[type] = el
}

function onFileChange(type, event) {
  if (isImporting.value) return
  files[type] = event.target.files?.[0] ?? null
}

async function runImport(type) {
  const card = importCards.find((c) => c.type === type)
  if (!card || !files[type] || isImporting.value) return

  err.value = ''
  loading[type] = true
  results[type] = null
  lastResultType.value = null

  const form = new FormData()
  form.append('file', files[type])

  try {
    const { data } = await api.post(`/efsc/import/aims/${card.endpoint}`, form, {
      headers: { 'Content-Type': 'multipart/form-data' },
    })
    results[type] = data.stats
    lastResultType.value = type
    files[type] = null
    if (fileRefs[type]) fileRefs[type].value = ''
    await loadLogs()
  } catch (e) {
    err.value = e.response?.data?.message ?? e.message ?? 'Import failed'
  } finally {
    loading[type] = false
  }
}

async function loadLogs() {
  logsLoading.value = true
  try {
    const { data } = await api.get('/efsc/import/aims/logs', { params: { per_page: 20 } })
    logs.value = data.data ?? []
  } catch {
    logs.value = []
  } finally {
    logsLoading.value = false
  }
}

function formatDate(value) {
  if (!value) return '—'
  return new Date(value).toLocaleString()
}

onMounted(loadLogs)
</script>

<style scoped>
.admin-back {
  margin-bottom: 1rem;
}
.import-layout {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(280px, 0.95fr);
  gap: 1.25rem;
  align-items: start;
}
.panel-title {
  margin: 0 0 0.75rem;
  font-size: 1.05rem;
}
.options-list {
  display: grid;
  gap: 0.85rem;
}
.import-card h3 {
  margin: 0 0 0.25rem;
  font-size: 1.05rem;
}
.import-card.is-active {
  outline: 2px solid #2563eb;
  outline-offset: 1px;
}
.import-card.is-disabled {
  opacity: 0.55;
  pointer-events: none;
}
.file-input {
  display: block;
  margin: 0.75rem 0;
  width: 100%;
}
.import-activity {
  position: sticky;
  top: 1rem;
  min-height: 16rem;
}
.activity-block {
  margin-bottom: 1.25rem;
}
.activity-status {
  margin: 0 0 0.35rem;
}
.activity-busy {
  padding: 0.75rem 0.85rem;
  background: #eff6ff;
  border-radius: 8px;
}
.activity-idle {
  padding: 0.75rem 0.85rem;
  background: #f4f4f5;
  border-radius: 8px;
}
.progress-bar {
  position: relative;
  margin-top: 0.75rem;
  height: 6px;
  overflow: hidden;
  border-radius: 999px;
  background: #bfdbfe;
}
.progress-bar-indeterminate {
  position: absolute;
  inset: 0 auto 0 0;
  width: 40%;
  border-radius: inherit;
  background: #2563eb;
  animation: import-progress 1.1s ease-in-out infinite;
}
@keyframes import-progress {
  0% { left: -40%; }
  100% { left: 100%; }
}
.result-panel {
  margin-top: 0.5rem;
  padding: 0.5rem 0.75rem;
  background: #f4f4f5;
  border-radius: 6px;
  font-size: 0.85rem;
}
.error-list {
  margin: 0.5rem 0 0;
  padding-left: 1.25rem;
  font-size: 0.8rem;
  color: #b91c1c;
}
.activity-logs h3 {
  margin: 0 0 0.5rem;
  font-size: 0.95rem;
}
.muted { color: #71717a; }
.small { font-size: 0.85rem; }
.error { color: #b91c1c; margin-bottom: 1rem; }

@media (max-width: 960px) {
  .import-layout {
    grid-template-columns: 1fr;
  }
  .import-activity {
    position: static;
  }
}
</style>
