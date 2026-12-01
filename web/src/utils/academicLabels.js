/** Turn stored uppercase tokens into sentence case: 10TH → 10th, WHITE → White. */
export function sentenceCaseToken(value) {
  if (value == null) return ''
  const s = String(value).trim()
  if (!s) return ''
  if (/^\d/.test(s)) return s.toLowerCase()
  return s.charAt(0).toUpperCase() + s.slice(1).toLowerCase()
}

/** Area names like "Matric Boys" → display gender only. */
export function classGender(areaName) {
  if (!areaName) return ''
  return String(areaName).toLowerCase().includes('boy') ? 'Boys' : 'Girls'
}

/** e.g. 10TH + Matric Boys → "10th Boys" */
export function formatClassLabel(className, areaName) {
  if (!className) return '—'
  const grade = sentenceCaseToken(className)
  const gender = classGender(areaName)
  return gender ? `${grade} ${gender}` : grade
}

/** e.g. WHITE → "White" */
export function formatSectionLabel(sectionName) {
  if (!sectionName) return '—'
  return sentenceCaseToken(sectionName)
}

/** e.g. 10TH + WHITE + Matric Boys → "10th White Boys" */
export function formatClassSectionLabel(className, sectionName, areaName) {
  const parts = []
  if (className) parts.push(sentenceCaseToken(className))
  if (sectionName) parts.push(sentenceCaseToken(sectionName))
  const gender = classGender(areaName)
  if (gender) parts.push(gender)
  return parts.length ? parts.join(' ') : '—'
}

/** e.g. "10TH WHITE BOYS" → "10th White Boys" */
export function formatStudyGroupLabel(name) {
  if (!name) return '—'
  return String(name)
    .trim()
    .split(/\s+/)
    .map(sentenceCaseToken)
    .join(' ')
}
