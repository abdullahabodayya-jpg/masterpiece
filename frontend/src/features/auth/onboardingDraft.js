const prefix = 'frame:onboarding:'
const draftFields = [
  'name', 'display_name', 'bio', 'creator_niche', 'professional_title',
  'content_type_ids', 'editing_tool_ids', 'experience_level', 'is_open_to_work', 'audience_size', 'years_of_experience',
]

export function readDraft(user) {
  try {
    const stored = JSON.parse(sessionStorage.getItem(prefix + user.id + ':' + user.role))
    return {
      step: Number.isInteger(stored?.step) && stored.step >= 0 && stored.step <= 2 ? stored.step : 0,
      fields: Object.fromEntries(draftFields.filter(key => Object.hasOwn(stored?.fields ?? {}, key)).map(key => [key, stored.fields[key]])),
    }
  } catch {
    return { step: 0, fields: {} }
  }
}

export function writeDraft(user, step, fields) {
  sessionStorage.setItem(prefix + user.id + ':' + user.role, JSON.stringify({
    step,
    fields: Object.fromEntries(draftFields.filter(key => Object.hasOwn(fields, key)).map(key => [key, fields[key]])),
  }))
}

export function clearDrafts(keepUser) {
  try {
    for (const key of Object.keys(sessionStorage)) {
      if (key.startsWith(prefix) && !key.startsWith(prefix + keepUser + ':')) sessionStorage.removeItem(key)
    }
  } catch {
    // Storage can be unavailable in a restricted browser context.
  }
}
