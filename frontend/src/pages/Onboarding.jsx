import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useAuth } from '../features/auth/useAuth.js'
import { clearDrafts, readDraft, writeDraft } from '../features/auth/onboardingDraft.js'
import { api } from '../services/api/client.js'
import Button from '../components/ui/Button.jsx'
import FormField from '../components/ui/FormField.jsx'
import { ErrorMessage, LoadingIndicator } from '../components/ui/feedback.jsx'
import ProfileImages from './ProfileImages.jsx'

const common = ['name', 'email', 'display_name', 'bio', 'content_type_ids']
const fieldsByRole = {
  creator: [...common, 'creator_niche', 'audience_size'],
  editor: [...common, 'professional_title', 'experience_level', 'years_of_experience', 'is_open_to_work', 'editing_tool_ids'],
}
const labels = {
  name: 'Name', email: 'Account email',
  display_name: 'Display name', bio: 'Short biography', creator_niche: 'Content niche',
  audience_size: 'Audience size', professional_title: 'Professional title', experience_level: 'Experience level',
  years_of_experience: 'Years of experience', is_open_to_work: 'Open to work', content_type_ids: 'Content categories',
  editing_tool_ids: 'Editing software',
}

async function catalog(path, signal) {
  const choices = []
  let page = 1
  while (true) {
    const { data } = await api.get(path, { signal, params: { page, per_page: 100 } })
    choices.push(...data.data)
    if (!data.meta.has_more) return choices
    page += 1
  }
}

function Choices({ label, choices, value = [], onChange }) {
  const [query, setQuery] = useState('')
  return <fieldset className="onboarding-choices">
    <legend>{label} <small>(optional)</small></legend>
    {choices.length > 8 && <input aria-label={'Search ' + label.toLowerCase()} value={query} onChange={event => setQuery(event.target.value)} placeholder="Search options" />}
    {!choices.length && <p>No options are available yet.</p>}
    <div className="chips">{choices.filter(option => option.name.toLowerCase().includes(query.toLowerCase())).map(({ id, name }) =>
      <label key={id}><input type="checkbox" checked={value.includes(id)}
        onChange={event => onChange(event.target.checked ? [...value, id] : value.filter(item => item !== id))} />{name}</label>
    )}</div>
  </fieldset>
}

function Wizard({ user, profile, types, tools }) {
  const navigate = useNavigate()
  const { refreshSession } = useAuth()
  const editor = user.role === 'editor'
  const [draft] = useState(() => readDraft(user))
  const [step, setStep] = useState(draft.step)
  const [changes, setChanges] = useState(draft.fields)
  const [feedback, setFeedback] = useState(draft.step || Object.keys(draft.fields).length ? 'Draft restored from this tab.' : '')
  const [error, setError] = useState('')
  const [saving, setSaving] = useState(false)
  const lock = useRef(false)
  const heading = useRef(null)
  const steps = ['Profile', editor ? 'Specialties & tools' : 'Content preferences', 'Review']
  const current = { name: user.name, email: user.email, ...profile, ...changes }
  const relations = { content_type_ids: types, editing_tool_ids: tools }

  function saveDraft(next, values) {
    try {
      writeDraft(user, next, values)
      setFeedback('Draft saved in this tab.')
    } catch {
      setFeedback('Draft could not be saved in this tab. Use Save and exit to save to FRAME.')
    }
  }

  function change(key, value) {
    const values = { ...changes, [key]: value }
    setChanges(values)
    saveDraft(step, values)
  }

  function go(next) {
    setStep(next)
    saveDraft(next, changes)
    heading.current?.focus()
  }

  async function save(finish) {
    if (lock.current) return
    lock.current = true
    setSaving(true)
    setError('')
    try {
      if (!current.name.trim()) {
        go(0)
        setError('Enter your name before saving your profile.')
        return
      }
      const values = changes
      if (Object.keys(values).length) {
        await api.get('csrf-cookie')
        await api.patch('me/profile', values)
      }
      if (finish) clearDrafts()
      else {
        try { writeDraft(user, step, {}) } catch { /* Profile is saved on FRAME. */ }
      }
      navigate('/account', { state: { profileSaved: true } })
      if (Object.hasOwn(values, 'name')) refreshSession()
    } catch (failure) {
      setError('Profile save failed. ' + (Object.values(failure.fields ?? {}).flat().join(' ') || failure.message))
    } finally {
      lock.current = false
      setSaving(false)
    }
  }

  function input(key, options) {
    return <FormField label={labels[key] + (options?.required ? '' : ' (optional)')} value={current[key] ?? ''}
      onChange={event => change(key, event.target.type === 'number' ? event.target.value === '' ? null : event.target.valueAsNumber : event.target.value)}
      {...options} />
  }

  const display = key => relations[key] ? current[key]?.map(id => relations[key].find(option => option.id === id)?.name).filter(Boolean).join(', ') :
    typeof current[key] === 'boolean' ? current[key] ? 'Yes' : 'No' : current[key]

  return <>
    <Link to="/account">← Your account</Link>
    <h1 ref={heading} tabIndex={-1}>{editor ? 'Introduce your editing craft' : 'Tell us about your content'}</h1>
    <small>Drafts stay in this browser tab. Save your profile to keep it in FRAME. Enter only information you want on your public profile.</small>
    <div className="wizard-progress">
      <strong>Step {step + 1} of {steps.length} · {steps[step]}</strong>
      <progress value={step + 1} max={steps.length} aria-label="Profile setup progress" />
    </div>
    <form className="stack" onSubmit={event => {
      event.preventDefault()
      if (event.nativeEvent.submitter?.value === 'exit') void save(false)
      else if (step === 2) void save(true)
      else go(step + 1)
    }}>
      <fieldset className="wizard-fields stack" disabled={saving}>
        {step === 0 && <>
          {input('name', { maxLength: 255, required: true, autoComplete: 'name' })}
          <FormField label="Account email" type="email" value={user.email} readOnly />
          {input('display_name', { maxLength: 255 })}
          <label className="form-field">Short biography (optional)
            <textarea maxLength={5000} rows={3} value={current.bio ?? ''} onChange={event => change('bio', event.target.value)} />
          </label>
          {editor && input('professional_title', { maxLength: 255 })}
        </>}
        {step === 1 && <>
          <Choices label="Content categories" choices={types} value={current.content_type_ids} onChange={value => change('content_type_ids', value)} />
          {editor ? <>
            <Choices label="Editing software" choices={tools} value={current.editing_tool_ids} onChange={value => change('editing_tool_ids', value)} />
            <label className="form-field">Experience level (optional)
              <select value={current.experience_level ?? ''} onChange={event => change('experience_level', event.target.value || null)}>
                <option value="">Select a level</option>
                {['junior', 'intermediate', 'senior', 'expert'].map(level => <option key={level} value={level}>{level[0].toUpperCase() + level.slice(1)}</option>)}
              </select>
            </label>
            {input('years_of_experience', { type: 'number', min: 0, max: 65535, step: 1 })}
            <label><input type="checkbox" checked={Boolean(current.is_open_to_work)} onChange={event => change('is_open_to_work', event.target.checked)} /> Open to work</label>
          </> : <>
            {input('creator_niche', { maxLength: 100 })}
            {input('audience_size', { type: 'number', min: 0, max: 4294967295, step: 1 })}
          </>}
        </>}
        {step === 2 && <>
          <h2>Review your profile</h2>
          <dl className="profile-review">{fieldsByRole[user.role].map(key =>
            <div key={key}><dt>{labels[key]}</dt><dd>{display(key) ?? 'Not provided'}</dd></div>
          )}</dl>
          <div className="workflow-actions">
            <button type="button" className="workflow-link" onClick={() => go(0)}>Edit profile</button>
            <button type="button" className="workflow-link" onClick={() => go(1)}>Edit {steps[1].toLowerCase()}</button>
          </div>
        </>}
      </fieldset>
      {feedback && <small role="status">{feedback}</small>}
      {saving && <p role="status">Saving your profile to FRAME…</p>}
      {error && <ErrorMessage>{error}</ErrorMessage>}
      <div className="workflow-actions">
        {step > 0 && <button type="button" className="workflow-link" disabled={saving} onClick={() => go(step - 1)}>Back</button>}
        <Button type="submit" loading={saving}>{saving ? 'Saving…' : step === 2 ? 'Save profile' : 'Continue'}</Button>
        <button type="submit" value="exit" className="workflow-link" disabled={saving}>Save and exit</button>
      </div>
    </form>
    {step === 0 && <ProfileImages profile={profile} />}
  </>
}

export default function Onboarding() {
  const { session: { user } } = useAuth()
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [attempt, setAttempt] = useState(0)
  const { id, role } = user
  useEffect(() => {
    const request = new AbortController()
    const { signal } = request
    Promise.all([
      api.get('me/profile', { signal }),
      catalog('content-types', signal),
      role === 'editor' ? catalog('editing-tools', signal) : [],
    ]).then(([response, types, tools]) => {
      if (signal.aborted) return
      const profile = response.data.data
      setData({ profile: {
        ...profile, content_type_ids: profile.content_types.map(item => item.id),
        editing_tool_ids: profile.editing_tools.map(item => item.id),
      }, types, tools })
    }).catch(failure => { if (!signal.aborted) setError(failure.message) })
    return () => request.abort()
  }, [id, role, attempt])

  if (error) return <><h1>Profile setup</h1><ErrorMessage>{error}</ErrorMessage><Button onClick={() => { setError(''); setAttempt(value => value + 1) }}>Try again</Button></>
  if (!data) return <LoadingIndicator>Loading your profile…</LoadingIndicator>
  return <Wizard user={user} {...data} />
}
