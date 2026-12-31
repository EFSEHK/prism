<template>
  <div>
    <AdminBackNav />
    <h1>Settings</h1>
    <p class="muted">School defaults used by reports, and which notification types are active.</p>

    <div class="card">
      <h2>School</h2>
      <label>School name <input v-model="form.school_name" :disabled="!canWrite" /></label>
      <label>Address <textarea v-model="form.address" rows="3" :disabled="!canWrite" /></label>
      <label>Contact <input v-model="form.contact" :disabled="!canWrite" /></label>
      <label>Attendance threshold %
        <input v-model.number="form.attendance_threshold_percent" type="number" min="0" max="100" :disabled="!canWrite" />
      </label>
      <label>Pass mark
        <input v-model.number="form.pass_mark" type="number" min="0" max="100" :disabled="!canWrite" />
      </label>
      <button v-if="canWrite" type="button" class="primary" :disabled="saving" @click="save">
        {{ saving ? 'Saving…' : 'Save settings' }}
      </button>
      <p v-if="msg" class="ok">{{ msg }}</p>
      <p v-if="err" class="error">{{ err }}</p>
    </div>

    <div class="card">
      <h2>Notification features</h2>
      <p v-if="featuresLoading" class="muted">Loading…</p>
      <p v-else-if="!features.length" class="muted">No notification features.</p>
      <div v-for="feature in features" :key="feature.id" class="item">
        <div>
          <strong>{{ feature.name }}</strong>
          <p class="muted small">{{ feature.module_code }} · {{ feature.feature_key }}</p>
        </div>
        <label class="check">
          <input
            type="checkbox"
            :checked="feature.is_active"
            :disabled="!canWrite || featureBusy === feature.id"
            @change="toggle(feature, $event.target.checked)"
          />
          Active
        </label>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import api from '../../api/client'
import AdminBackNav from '../../components/AdminBackNav.vue'
import { useModulesStore } from '../../stores/modules'

const modules = useModulesStore()
const canWrite = computed(() => modules.canWriteModule('settings', false))

const form = reactive({
  school_name: '',
  address: '',
  contact: '',
  attendance_threshold_percent: 75,
  pass_mark: 40,
})
const features = ref([])
const featuresLoading = ref(true)
const featureBusy = ref(null)
const saving = ref(false)
const msg = ref('')
const err = ref('')

function applySettings(data) {
  form.school_name = data?.school_name || ''
  form.address = data?.address || ''
  form.contact = data?.contact || ''
  form.attendance_threshold_percent = data?.attendance_threshold_percent ?? 75
  form.pass_mark = data?.pass_mark ?? 40
}

async function loadSettings() {
  const { data } = await api.get('/efsc/school-settings')
  applySettings(data)
}

async function loadFeatures() {
  featuresLoading.value = true
  try {
    const { data } = await api.get('/efsc/notification-features')
    features.value = Array.isArray(data) ? data : (data?.data || [])
  } finally {
    featuresLoading.value = false
  }
}

async function save() {
  saving.value = true
  msg.value = ''
  err.value = ''
  try {
    const { data } = await api.put('/efsc/school-settings', {
      school_name: form.school_name || null,
      address: form.address || null,
      contact: form.contact || null,
      attendance_threshold_percent: form.attendance_threshold_percent,
      pass_mark: form.pass_mark,
    })
    applySettings(data)
    msg.value = 'Settings saved.'
  } catch (e) {
    err.value = e.response?.data?.message || 'Failed to save settings'
  } finally {
    saving.value = false
  }
}

async function toggle(feature, isActive) {
  featureBusy.value = feature.id
  err.value = ''
  try {
    const { data } = await api.patch(`/efsc/notification-features/${feature.id}`, { is_active: isActive })
    feature.is_active = data.is_active
  } catch (e) {
    err.value = e.response?.data?.message || 'Failed to update notification feature'
    await loadFeatures()
  } finally {
    featureBusy.value = null
  }
}

onMounted(async () => {
  try {
    await Promise.all([loadSettings(), loadFeatures()])
  } catch (e) {
    err.value = e.response?.data?.message || 'Failed to load settings'
    featuresLoading.value = false
  }
})
</script>

<style scoped>
.muted { color: #71717a; }
.small { font-size: 0.8rem; margin: 0.15rem 0 0; }
.ok { color: #15803d; }
.error { color: #b91c1c; }
.item { display: flex; justify-content: space-between; gap: 1rem; align-items: center; padding: 0.65rem 0; border-bottom: 1px solid #eee; }
.check { display: flex; align-items: center; gap: 0.4rem; font-weight: 600; }
.check input { width: auto; margin: 0; }
textarea { max-width: 320px; }
</style>
