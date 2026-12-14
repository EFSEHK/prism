<template>
  <div>
    <!-- Refresh the AIMS source before promotion day. History here is admin-only; do not fold this into Aims import. -->
    <div class="card">
      <h2>Year-end promotion</h2>
      <p class="warn">
        Refresh the AIMS source export and re-import it before promotion day.
        Section and study group on the student stay the current mirror AIMS writes.
        This screen only updates admin enrollment history.
      </p>

      <label>
        Source section
        <select v-model="sourceSectionId" @change="loadStudents">
          <option value="">Select section…</option>
          <option v-for="section in sections" :key="section.id" :value="String(section.id)">
            {{ sectionLabel(section) }}
          </option>
        </select>
      </label>

      <label>
        Target session year
        <select v-model="toYearId">
          <option value="">Select year…</option>
          <option v-for="year in years" :key="year.id" :value="String(year.id)">
            {{ year.name }}{{ year.is_current ? ' (current)' : '' }}
          </option>
        </select>
      </label>

      <label>
        Promote into section
        <select v-model="targetSectionId">
          <option value="">Select section…</option>
          <option v-for="section in sections" :key="`to-${section.id}`" :value="String(section.id)">
            {{ sectionLabel(section) }}
          </option>
        </select>
      </label>

      <label>
        Promote into study group
        <select v-model="targetStudyGroupId">
          <option value="">Select study group…</option>
          <option v-for="group in studyGroups" :key="group.id" :value="String(group.id)">
            {{ group.name }}
          </option>
        </select>
      </label>

      <p v-if="studentsLoading" class="muted">Loading students…</p>
      <table v-else-if="students.length">
        <thead>
          <tr>
            <th></th>
            <th>Student</th>
            <th>Admission</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="student in students" :key="student.id">
            <td>
              <input v-model="picks[student.id].selected" type="checkbox" />
            </td>
            <td>{{ studentName(student) }}</td>
            <td>{{ student.admission_no || '—' }}</td>
            <td>
              <select v-model="picks[student.id].action">
                <option value="promote">Promote</option>
                <option value="detain">Detain / repeat</option>
                <option value="graduate">Graduate</option>
              </select>
            </td>
          </tr>
        </tbody>
      </table>
      <p v-else-if="sourceSectionId" class="muted">No active students in this section.</p>

      <div class="actions">
        <button type="button" class="secondary" :disabled="busy" @click="runPreview">Dry run</button>
        <button type="button" class="primary" :disabled="busy || !preview" @click="runApply">Apply batch</button>
        <button type="button" class="secondary" :disabled="busy" @click="runRollback">Roll back last batch</button>
      </div>
      <p v-if="dirty" class="muted">The form changed after the dry run. Run it again before applying.</p>
      <p v-if="preview && previewHasDrift" class="warn">
        At least one student does not match their latest enrollment. Refresh AIMS before applying.
      </p>

      <table v-if="preview">
        <thead>
          <tr>
            <th>Student</th>
            <th>Action</th>
            <th>From section</th>
            <th>To section</th>
            <th>Stays active</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="change in preview.changes" :key="`${change.student_id}-${change.action}`">
            <td>{{ nameById(change.student_id) }}</td>
            <td>{{ change.action }}</td>
            <td>{{ sectionName(change.from_section_id) }}</td>
            <td>{{ sectionName(change.to_section_id) }}</td>
            <td>{{ change.student_is_active ? 'Yes' : 'No' }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="card">
      <h2>Section transfer</h2>
      <p class="muted">Move one student to another section or study group in the same session year.</p>
      <label>
        Student
        <select v-model="transferStudentId">
          <option value="">Select student…</option>
          <option v-for="student in students" :key="`tf-${student.id}`" :value="String(student.id)">
            {{ studentName(student) }}
          </option>
        </select>
      </label>
      <label>
        New section
        <select v-model="transferSectionId">
          <option value="">Select section…</option>
          <option v-for="section in sections" :key="`tf-s-${section.id}`" :value="String(section.id)">
            {{ sectionLabel(section) }}
          </option>
        </select>
      </label>
      <label>
        New study group
        <select v-model="transferStudyGroupId">
          <option value="">Select study group…</option>
          <option v-for="group in studyGroups" :key="`tf-g-${group.id}`" :value="String(group.id)">
            {{ group.name }}
          </option>
        </select>
      </label>
      <button type="button" class="primary" :disabled="busy" @click="runTransfer">Transfer student</button>
    </div>

    <div class="card">
      <h2>AIMS drift</h2>
      <p class="muted">Active enrollments whose section or study group does not match the student mirror.</p>
      <button type="button" class="secondary" :disabled="busy" @click="loadDrift">Refresh drift</button>
      <p v-if="drift && drift.count === 0" class="muted">No drift.</p>
      <table v-else-if="drift && drift.rows.length">
        <thead>
          <tr>
            <th>Student</th>
            <th>Admission</th>
            <th>Mirror section</th>
            <th>Enrollment section</th>
            <th>Mirror group</th>
            <th>Enrollment group</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in drift.rows" :key="row.enrollment_id">
            <td>{{ row.name }}</td>
            <td>{{ row.admission_no || '—' }}</td>
            <td>{{ sectionName(row.student_section_id) }}</td>
            <td>{{ sectionName(row.enrollment_section_id) }}</td>
            <td>{{ groupName(row.student_study_group_id) }}</td>
            <td>{{ groupName(row.enrollment_study_group_id) }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <p v-if="msg" class="ok">{{ msg }}</p>
    <p v-if="err" class="error">{{ err }}</p>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import api from '../../api/client'

// Refresh the AIMS source before promotion day. Do not fold this panel into Aims import.
const years = ref([])
const sections = ref([])
const studyGroups = ref([])
const students = ref([])
const studentsLoading = ref(false)
const sourceSectionId = ref('')
const toYearId = ref('')
const targetSectionId = ref('')
const targetStudyGroupId = ref('')
const transferStudentId = ref('')
const transferSectionId = ref('')
const transferStudyGroupId = ref('')
const picks = reactive({})
const preview = ref(null)
const previewKey = ref('')
const drift = ref(null)
const busy = ref(false)
const msg = ref('')
const err = ref('')

const dirty = computed(() => previewKey.value !== '' && previewKey.value !== JSON.stringify(currentBody()))
const previewHasDrift = computed(() => (preview.value?.changes || []).some((change) => change.mirror_drift))

function errorMessage(error, fallback) {
  const data = error?.response?.data
  if (data?.errors) {
    const first = Object.values(data.errors)[0]
    return Array.isArray(first) ? first[0] : String(first)
  }
  return data?.message || fallback
}

function sectionLabel(section) {
  const schoolClass = section.school_class
  const area = schoolClass?.area
  return [area?.academic_year?.name, area?.name, schoolClass?.name, section.name].filter(Boolean).join(' · ')
}

function sectionName(id) {
  if (id == null) return '—'
  const section = sections.value.find((item) => item.id === id)
  return section ? sectionLabel(section) : String(id)
}

function groupName(id) {
  if (id == null) return '—'
  return studyGroups.value.find((item) => item.id === id)?.name || String(id)
}

function studentName(student) {
  return [student.first_name, student.last_name].filter(Boolean).join(' ')
}

function nameById(id) {
  const student = students.value.find((item) => item.id === id)
  return student ? studentName(student) : String(id)
}

function currentBody() {
  const items = students.value
    .filter((student) => picks[student.id]?.selected)
    .map((student) => {
      const action = picks[student.id].action || 'promote'
      const item = { student_id: student.id, action }
      if (action === 'promote') {
        item.section_id = Number(targetSectionId.value)
        item.study_group_id = Number(targetStudyGroupId.value)
      }
      return item
    })

  return {
    to_academic_year_id: Number(toYearId.value),
    items,
  }
}

function validateBatch() {
  const body = currentBody()
  if (!body.to_academic_year_id) return 'Choose the target session year.'
  if (!body.items.length) return 'Select at least one student.'
  if (body.items.some((item) => item.action === 'promote') && (!targetSectionId.value || !targetStudyGroupId.value)) {
    return 'Choose a target section and study group for promotions.'
  }
  return ''
}

async function loadStudents() {
  preview.value = null
  previewKey.value = ''
  students.value = []
  transferStudentId.value = ''
  if (!sourceSectionId.value) return
  studentsLoading.value = true
  err.value = ''
  try {
    const { data } = await api.get('/efsc/students', { params: { section_id: sourceSectionId.value } })
    students.value = data
    for (const key of Object.keys(picks)) delete picks[key]
    for (const student of data) {
      picks[student.id] = { selected: true, action: 'promote' }
    }
  } catch (error) {
    err.value = errorMessage(error, 'Failed to load students')
  } finally {
    studentsLoading.value = false
  }
}

async function loadDrift() {
  try {
    const { data } = await api.get('/efsc/promotions/drift')
    drift.value = data
    if (err.value.includes('student_enrollments')) err.value = ''
  } catch (error) {
    err.value = errorMessage(error, 'Failed to load drift')
  }
}

async function runPreview() {
  const problem = validateBatch()
  if (problem) {
    err.value = problem
    return
  }
  busy.value = true
  err.value = ''
  msg.value = ''
  try {
    const body = currentBody()
    const { data } = await api.post('/efsc/promotions/preview', body)
    preview.value = data
    previewKey.value = JSON.stringify(body)
    msg.value = 'Dry run only — nothing was saved.'
  } catch (error) {
    preview.value = null
    previewKey.value = ''
    err.value = errorMessage(error, 'Dry run failed')
  } finally {
    busy.value = false
  }
}

async function runApply() {
  const problem = validateBatch()
  if (problem) {
    err.value = problem
    return
  }
  if (!preview.value || JSON.stringify(currentBody()) !== previewKey.value) {
    err.value = 'Run the dry run again before applying.'
    return
  }
  busy.value = true
  err.value = ''
  msg.value = ''
  try {
    const { data } = await api.post('/efsc/promotions', currentBody())
    preview.value = null
    previewKey.value = ''
    msg.value = `Saved batch ${data.batch_uuid}.`
    await loadStudents()
    await loadDrift()
  } catch (error) {
    err.value = errorMessage(error, 'Promotion failed')
  } finally {
    busy.value = false
  }
}

async function runRollback() {
  if (!window.confirm('Roll back the latest promotion batch? Graduated students are marked active again, but revoked logins are not restored.')) {
    return
  }
  busy.value = true
  err.value = ''
  msg.value = ''
  try {
    const { data } = await api.post('/efsc/promotions/rollback', {})
    msg.value = `Rolled back batch ${data.batch_uuid}.`
    preview.value = null
    previewKey.value = ''
    await loadStudents()
    await loadDrift()
  } catch (error) {
    err.value = errorMessage(error, 'Rollback failed')
  } finally {
    busy.value = false
  }
}

async function runTransfer() {
  if (!transferStudentId.value || !transferSectionId.value || !transferStudyGroupId.value) {
    err.value = 'Choose a student, section, and study group to transfer.'
    return
  }
  busy.value = true
  err.value = ''
  msg.value = ''
  try {
    await api.post(`/efsc/students/${transferStudentId.value}/transfer`, {
      section_id: Number(transferSectionId.value),
      study_group_id: Number(transferStudyGroupId.value),
    })
    msg.value = 'Student transferred.'
    preview.value = null
    previewKey.value = ''
    await loadStudents()
    await loadDrift()
  } catch (error) {
    err.value = errorMessage(error, 'Transfer failed')
  } finally {
    busy.value = false
  }
}

onMounted(async () => {
  try {
    const [optionsRes, driftRes] = await Promise.all([
      api.get('/efsc/promotions/options'),
      api.get('/efsc/promotions/drift'),
    ])
    years.value = optionsRes.data.years || []
    sections.value = optionsRes.data.sections || []
    studyGroups.value = optionsRes.data.study_groups || []
    drift.value = driftRes.data
  } catch (error) {
    err.value = errorMessage(error, 'Failed to load promotion data')
  }
})
</script>

<style scoped>
.warn {
  background: #fffbeb;
  border: 1px solid #fcd34d;
  border-radius: 6px;
  padding: 0.75rem 1rem;
  color: #92400e;
  font-size: 0.9rem;
}
.muted {
  color: #71717a;
}
.ok {
  color: #15803d;
}
.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
  margin-bottom: 0.75rem;
}
.actions button {
  margin-top: 0;
}
table {
  width: 100%;
  border-collapse: collapse;
  margin: 0.5rem 0 1rem;
}
th,
td {
  text-align: left;
  padding: 0.35rem 0.5rem;
  border-bottom: 1px solid #e4e4e7;
  font-size: 0.9rem;
  vertical-align: middle;
}
td select,
td input {
  margin: 0;
  max-width: 180px;
}
</style>
