import { useCallback, useEffect, useRef, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import Button from '../components/ui/Button.jsx'
import FormField from '../components/ui/FormField.jsx'
import { ErrorMessage, LoadingIndicator, StatusBadge } from '../components/ui/feedback.jsx'
import { api } from '../services/api/client.js'
import { useAuth } from '../features/auth/useAuth.js'
import './verification.css'

const endpoint = 'verification-center/applications'
const steps = ['Personal information', 'Professional background', 'Specializations and skills', 'Software and proficiency', 'Portfolio and evidence', 'Review and submit']
const status = { draft: 'Draft', pending: 'Submitted', under_review: 'Under review', needs_changes: 'Needs evidence', approved: 'Approved', rejected: 'Rejected', expired: 'Expired', revoked: 'Revoked' }
const fields = {
  display_name: 'Display name', professional_title: 'Professional title', bio: 'Biography',
  experience_level: 'Experience level', years_of_experience: 'Years of experience', work_history: 'Work history',
  skills: 'Skills', tools: 'Editing software', availability: 'Open to work', preferences: 'Work preferences',
  portfolio_ids: 'Portfolio samples', external_url: 'External work sample URL',
}

function verificationError(error) {
  return Object.values(error.fields ?? {}).flat().join(' ') || error.message
}

function useVerificationData(path) {
  const [state, setState] = useState({})
  useEffect(() => {
    const controller = new AbortController()
    api.get(path, { signal: controller.signal }).then(({ data }) => {
      if (!controller.signal.aborted) setState({ path, data: data.data })
    }).catch(error => {
      if (!controller.signal.aborted) setState({ path, error: verificationError(error) })
    })
    return () => controller.abort()
  }, [path])
  return state.path === path ? state : {}
}

function DateText({ value }) {
  return value && <time dateTime={value}>{new Date(value).toLocaleDateString()}</time>
}

function Center({ data, open }) {
  const [query, setQuery] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const lock = useRef(false)
  const cases = new Map(data.applications.map(item => [item.specialty_id, item]))
  async function start(id) {
    if (lock.current) return
    lock.current = true
    setBusy(true)
    setError('')
    try {
      await api.get('csrf-cookie')
      const { data: { data: record } } = await api.post(endpoint, { specialty_id: id })
      open(record.id)
    } catch (failure) {
      setError(verificationError(failure))
    } finally {
      lock.current = false
      setBusy(false)
    }
  }
  const visible = data.specialties.filter(item => item.name.toLowerCase().includes(query.trim().toLowerCase()))
  return <>
    <h1>Professional verification</h1>
    <p>Apply for the specialties you work in. Each specialty has its own application, criteria, and decision.</p>
    {data.legacy.length > 0 && <aside className="account-panel"><strong>Previous general verification</strong><p>These decisions remain in your history. Apply for a specialty to receive a specialty decision.</p>
      {data.legacy.map(item => <div key={item.id}>{status[item.status] ?? item.status} · <DateText value={item.decided_at ?? item.submitted_at} /></div>)}</aside>}
    <FormField label="Find a specialty" type="search" value={query} onChange={event => setQuery(event.target.value)} />
    {!visible.length && <p>No specialties match your search.</p>}
    <div className="verification-cards">{visible.map(item => {
      const current = cases.get(item.id)
      return <article className="account-panel stack" key={item.id}>
        <h2>{item.name}</h2>
        <div><StatusBadge>{current ? status[current.status] : 'Not submitted'}</StatusBadge></div>
        {data.profile_specialties.includes(item.id) && <small>Listed on your profile</small>}
        <small>{current?.criteria_version || item.criteria?.version ? 'Criteria ' + (current?.criteria_version ?? item.criteria.version) : 'Published criteria unavailable'}</small>
        {item.criteria?.synthetic && <small>Synthetic evidence only</small>}
        {current?.submitted_at && <small>Applied <DateText value={current.submitted_at} /></small>}
        {current?.valid_until && <small>Valid until <DateText value={current.valid_until} /></small>}
        {current ? <Button onClick={() => open(current.id)}>{current.status === 'draft' ? 'Resume application' : current.status === 'needs_changes' ? 'Review requested changes' : 'View application'}</Button> :
          item.criteria && <Button disabled={busy} onClick={() => start(item.id)}>Start application</Button>}
      </article>
    })}</div>
    {error && <ErrorMessage>{error}</ErrorMessage>}
  </>
}

function MultiChoices({ label, choices, ids, onChange }) {
  const [query, setQuery] = useState('')
  const visible = choices.filter(choice => choice.name.toLowerCase().includes(query.trim().toLowerCase()))
  return <fieldset className="onboarding-choices">
    <legend>{label}</legend>
    <FormField label={'Search ' + label.toLowerCase()} type="search" value={query} onChange={event => setQuery(event.target.value)} />
    <div className="chips">{visible.map(choice => <label key={choice.id}>
      <input type="checkbox" checked={ids.includes(choice.id)} onChange={event => onChange(event.target.checked ?
        [...ids, choice.id] : ids.filter(id => id !== choice.id))} />{choice.name}
    </label>)}</div>
    {!visible.length && <p>No matching options.</p>}
  </fieldset>
}

export function EvidenceList({ files, path, onRemove, disabled }) {
  const [preview, setPreview] = useState(null)
  const [error, setError] = useState('')
  useEffect(() => () => { if (preview) URL.revokeObjectURL(preview.url) }, [preview])

  async function read(file, show) {
    setError('')
    try {
      const { data } = await api.get(path + '/evidence/' + file.id, { responseType: 'blob' })
      const url = URL.createObjectURL(show ? new Blob([data], { type: file.mime }) : data)
      if (show) {
        setPreview({ url, name: file.name })
      } else {
        const link = document.createElement('a')
        link.href = url
        link.download = file.name
        link.click()
        setTimeout(() => URL.revokeObjectURL(url), 1000)
      }
    } catch (failure) {
      setError(verificationError(failure))
    }
  }
  return <>
    <ul className="evidence-list">{files.map(file => <li className="account-panel" key={file.id}>
      <strong>{file.name}</strong><p>{Math.ceil(file.size / 1024)} KB{file.criterion && ' · ' + file.criterion}</p>
      <div className="workflow-actions">
        <button type="button" className="workflow-link" onClick={() => read(file, false)}>Download</button>
        {['image/jpeg', 'image/png'].includes(file.mime) && <button type="button" className="workflow-link" onClick={() => read(file, true)}>Preview image</button>}
        {onRemove && <button type="button" className="workflow-link" disabled={disabled} onClick={() => onRemove(file.id)}>Remove</button>}
      </div>
    </li>)}</ul>
    {preview && <figure className="evidence-preview"><img src={preview.url} alt={preview.name} /><button type="button" className="workflow-link" onClick={() => setPreview(null)}>Close preview</button></figure>}
    {error && <ErrorMessage>{error}</ErrorMessage>}
  </>
}

export function ApplicationSummary({ values, catalogs }) {
  const text = (key, value) => {
    if (key === 'skills') return value.map(id => catalogs?.skills.find(item => item.id === id)?.name ?? id).join(', ')
    if (key === 'tools') return value.map(tool => [catalogs?.tools.find(item => item.id === tool.id)?.name ?? tool.id, tool.proficiency].filter(Boolean).join(' · ')).join(', ')
    if (key === 'portfolio_ids') return value.map(id => catalogs?.portfolio.find(item => item.id === id)?.title ?? id).join(', ')
    return typeof value === 'boolean' ? value ? 'Yes' : 'No' : value
  }
  return <dl className="profile-review">{Object.entries(values ?? {}).map(([key, value]) =>
    <div key={key}><dt>{fields[key] ?? key}</dt><dd>{value == null ? 'Not provided' : text(key, value) || (value === 0 ? '0' : 'Not provided')}</dd></div>
  )}</dl>
}

function History({ entries, catalogs }) {
  if (!entries.length) return null
  return <section className="stack"><h2>Application history</h2>
    {entries.slice().reverse().map(entry => <article className="account-panel stack" key={entry.revision + ':' + entry.action}>
      <strong>{{ submitted: 'Submitted', claim: 'Review started', approve: 'Approved', reject: 'Rejected', revoke: 'Revoked', request_evidence: 'Changes requested' }[entry.action]} · <DateText value={entry.at} /></strong>
      {entry.reason && <p>{entry.reason}</p>}
      {entry.sections?.length > 0 && <small>Review sections: {entry.sections.join(', ')}</small>}
      {entry.snapshot && <details><summary>View submitted snapshot</summary><ApplicationSummary values={entry.snapshot.application} catalogs={catalogs} />
        <small>Criteria {entry.snapshot.criteria.version} · {entry.snapshot.evidence.length} attachments</small></details>}
    </article>)}
  </section>
}

function Wizard({ initial, catalogs, close }) {
  const { session: { user } } = useAuth()
  const [record, setRecord] = useState(initial)
  const [values, setValues] = useState(initial.application)
  const [step, setStep] = useState(initial.draft_step)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [autoStatus, setAutoStatus] = useState(null)
  const [progress, setProgress] = useState(null)
  const [file, setFile] = useState(null)
  const [criterion, setCriterion] = useState('')
  const [declaration, setDeclaration] = useState(false)
  const lock = useRef(false)
  const confirmed = useRef({ values: initial.application, step: initial.draft_step, revision: initial.revision })
  const saveQueue = useRef(Promise.resolve())
  const heading = useRef(null)
  const path = endpoint + '/' + record.id
  const editable = ['draft', 'needs_changes'].includes(record.status)
  const requested = record.status === 'needs_changes' ? record.history.slice().reverse().find(item => item.action === 'request_evidence') : null
  const checklist = record.requirements.evidence ?? []
  const required = record.requirements.fields ?? []
  const requirements = [
    ...required.map(key => ({ key, label: fields[key], ready: Array.isArray(values[key]) ? values[key].length > 0 : values[key] != null && String(values[key]).trim() !== '' })),
    ...checklist.filter(item => item.required).map(item => ({ ...item, key: 'evidence:' + item.key, ready: record.evidence.some(evidence => evidence.criterion === item.key) })),
  ]
  const missing = requirements.filter(item => !item.ready)
  const total = requirements.length + 1
  const completed = total - missing.length - (declaration ? 0 : 1)
  const set = (key, value) => {
    setValues(previous => ({ ...previous, [key]: value }))
    setNotice('')
    setAutoStatus({ message: 'Waiting to save…' })
  }
  const metadata = [
    record.specialty, 'Criteria ' + record.criteria_version, record.synthetic && 'Synthetic evidence only',
  ].filter(Boolean).join(' · ')

  const persist = useCallback((snapshot, nextStep) => {
    const operation = saveQueue.current.catch(() => {}).then(async () => {
      const previous = confirmed.current
      if (previous.values === snapshot && previous.step === nextStep) return previous.revision
      await api.get('csrf-cookie')
      const response = await api.patch(path, { application: snapshot, revision: previous.revision, step: nextStep })
      const saved = response.data?.data
      if (!Number.isInteger(saved?.revision)) throw new Error('FRAME could not confirm the save. Reload before retrying.')
      confirmed.current = { values: snapshot, step: nextStep, revision: saved.revision }
      return saved.revision
    })
    saveQueue.current = operation
    return operation
  }, [path])

  useEffect(() => {
    if (!editable || busy) return
    let current = true
    const timer = setTimeout(async () => {
      if (lock.current || (confirmed.current.values === values && confirmed.current.step === step)) return
      setAutoStatus({ message: 'Saving draft…' })
      try {
        await persist(values, step)
        if (current) setAutoStatus({ message: 'Draft saved to FRAME.' })
      } catch (failure) {
        if (current) setAutoStatus({
          message: failure.status === 409 ? 'Draft save failed. This application changed elsewhere. Reload to restore the latest saved draft.' :
            'Draft save failed. ' + verificationError(failure) + ' Use Save draft to retry.',
          failed: true,
        })
      }
    }, 650)
    return () => { current = false; clearTimeout(timer) }
  }, [busy, editable, persist, step, values])

  async function act(action) {
    if (lock.current) return
    lock.current = true
    setBusy(true)
    setError('')
    setAutoStatus(null)
    setNotice('Saving…')
    try {
      await api.get('csrf-cookie')
      await action()
    } catch (failure) {
      setNotice('')
      setError('Save failed. ' + verificationError(failure))
    } finally {
      lock.current = false
      setBusy(false)
      setProgress(null)
    }
  }

  function save(next, exit = false, submit = false) {
    return act(async () => {
      const revision = await persist(values, next)
      if (submit) {
        const { data: { data: submitted } } = await api.post(path + '/submit', { declaration, revision })
        setRecord(submitted)
        setNotice('Application submitted for review.')
        return
      }
      setStep(next)
      setNotice('Draft saved to FRAME.')
      if (exit) close()
      else heading.current?.focus()
    })
  }

  function upload() {
    if (!file) return
    return act(async () => {
      const form = new FormData()
      form.append('document', file)
      if (criterion) form.append('criterion', criterion)
      setProgress(0)
      const { data: { data: saved } } = await api.post(path + '/evidence', form, {
        timeout: 60000, onUploadProgress: event => setProgress(event.total ? Math.round(100 * event.loaded / event.total) : 0),
      })
      if (!saved?.id) throw new Error('FRAME could not confirm the upload. Reload the draft before retrying.')
      setRecord(saved)
      setFile(null)
      setNotice('Attachment uploaded to private storage.')
    })
  }

  function remove(id) {
    return act(async () => {
      const { data: { data: saved } } = await api.delete(path + '/evidence/' + id)
      setRecord(saved)
      setNotice('Attachment removed from this draft.')
    })
  }

  function input(key, extra = {}) {
    return <FormField label={fields[key] + (required.includes(key) ? ' (required)' : ' (optional)')} value={values[key] ?? ''} {...extra}
      onChange={event => set(key, event.target.type === 'number' ? event.target.value === '' ? null : event.target.valueAsNumber : event.target.value)} />
  }

  return <>
    <button type="button" className="workflow-link" disabled={busy}
      onClick={() => editable ? save(step, true) : close()}>← Verification center</button>
    <h1>{editable ? 'Specialty application' : 'Application status'}</h1>
    <p>{metadata}</p>
    <div><StatusBadge>{status[record.status]}</StatusBadge></div>
    {record.submitted_at && <p>Applied <DateText value={record.submitted_at} /></p>}
    {record.valid_until && <p>Valid until <DateText value={record.valid_until} /></p>}
    {requested && <aside className="account-panel"><strong>Requested corrections</strong>
      <p>{requested.reason}</p>
      <p>Sections: {requested.sections.map(section => steps[['personal', 'background', 'specialties', 'software', 'evidence'].indexOf(section)]).join(', ')}</p>
    </aside>}
    {editable ? <div className="verification-workspace">
      <nav className="verification-steps" aria-label="Application stages">
        {steps.map((name, index) => <button type="button" key={name} aria-current={index === step ? 'step' : undefined}
          disabled={busy || index === step} onClick={() => save(index)}>{index + 1}. {name}</button>)}
      </nav>
      <div className="stack">
        <div className="wizard-progress">
          <strong>Step {step + 1} of {steps.length} · {completed}/{total} requirements ready</strong>
          <progress value={completed} max={total} aria-label="Completed application requirements" />
        </div>
        <h2 ref={heading} tabIndex={-1}>{steps[step]}</h2>
        <fieldset className="wizard-fields stack" disabled={busy}>
          {step === 0 && <>{input('display_name', { maxLength: 255 })}<FormField label="Account email" type="email" value={user.email ?? ''} readOnly /><Link to="/account">Manage account contact information</Link></>}
          {step === 1 && <>
            {input('professional_title', { maxLength: 255 })}
            <label className="form-field">Biography<textarea value={values.bio ?? ''} maxLength={5000} rows={3} onChange={event => set('bio', event.target.value)} /></label>
            <label className="form-field">Experience level<select value={values.experience_level ?? ''} onChange={event => set('experience_level', event.target.value || null)}>
              <option value="">Select level</option>{['junior', 'intermediate', 'senior', 'expert'].map(level => <option key={level}>{level}</option>)}
            </select></label>
            {input('years_of_experience', { type: 'number', min: 0, max: 65535 })}
            <label className="form-field">Work history and previous projects<textarea value={values.work_history ?? ''} rows={3} maxLength={5000} onChange={event => set('work_history', event.target.value)} /></label>
          </>}
          {step === 2 && <>
            <p>Requested specialty: <strong>{record.specialty}</strong></p>
            <p>Profile specialties: {catalogs.specialties.filter(item => catalogs.profile_specialties.includes(item.id)).map(item => item.name).join(', ') || 'None selected'}</p>
            <p>Already approved: {catalogs.applications.filter(item => item.status === 'approved').map(item => item.specialty).join(', ') || 'None'}</p>
            <MultiChoices label="Skills" choices={catalogs.skills} ids={values.skills ?? []} onChange={ids => set('skills', ids)} />
          </>}
          {step === 3 && <>
            <MultiChoices label="Editing software" choices={catalogs.tools} ids={(values.tools ?? []).map(tool => tool.id)}
              onChange={ids => set('tools', ids.map(id => values.tools?.find(tool => tool.id === id) ?? { id, proficiency: null }))} />
            {(values.tools ?? []).map(tool => <label className="form-field" key={tool.id}>{catalogs.tools.find(item => item.id === tool.id)?.name ?? 'Editing software'} proficiency
              <select value={tool.proficiency ?? ''} onChange={event => set('tools', values.tools.map(item => item.id === tool.id ? { ...item, proficiency: event.target.value || null } : item))}>
                <option value="">Select proficiency</option>{['beginner', 'intermediate', 'advanced', 'expert'].map(level => <option key={level}>{level}</option>)}
              </select></label>)}
            <label><input type="checkbox" checked={Boolean(values.availability)} onChange={event => set('availability', event.target.checked)} /> Open to work</label>
            {input('preferences', { maxLength: 1000 })}
          </>}
          {step === 4 && <>
            <MultiChoices label="Portfolio samples" choices={catalogs.portfolio.map(item => ({ id: item.id, name: item.title }))}
              ids={values.portfolio_ids ?? []} onChange={ids => set('portfolio_ids', ids)} />
            {input('external_url', { type: 'url', maxLength: 512 })}
            <label className="form-field">Evidence criterion
              <select value={criterion} onChange={event => setCriterion(event.target.value)}>
                <option value="">Additional supporting material</option>
                {checklist.map(item => <option key={item.key} value={item.key}>{item.label}{item.required ? ' (required)' : ''}</option>)}
              </select>
            </label>
            <label className="form-field upload-zone" onDragOver={event => event.preventDefault()} onDrop={event => { event.preventDefault(); if (!busy) setFile(event.dataTransfer.files[0] ?? null) }}>
              Choose a file or drop it here
              <input type="file" key={record.evidence.length} accept=".pdf,.jpg,.jpeg,.png" onChange={event => setFile(event.target.files[0] ?? null)} />
              <small>PDF, JPEG or PNG · up to 5 MB per file</small>
              {file && <span>{file.name} · {Math.ceil(file.size / 1024)} KB</span>}
            </label>
            <div><Button disabled={!file} loading={busy && progress !== null} onClick={upload}>{error && file ? 'Retry upload' : 'Upload evidence'}</Button></div>
            {progress !== null && <progress max={100} value={progress} aria-label="Upload progress" />}
            <EvidenceList files={record.evidence} path={path} onRemove={remove} disabled={busy} />
          </>}
          {step === 5 && <>
            <ApplicationSummary values={values} catalogs={catalogs} />
            <h3>Criteria checklist</h3>
            {requirements.length ? <ul>{requirements.map(item => <li key={item.key}>{item.label} · {item.ready ? 'Ready' : 'Missing'}</li>)}</ul> : <p>This criteria version has no required fields or attachments.</p>}
            <p>{record.evidence.length} private attachments</p>
            <label><input type="checkbox" checked={declaration} onChange={event => setDeclaration(event.target.checked)} /> I confirm that my information is accurate and I am authorized to share this supporting material.</label>
          </>}
        </fieldset>
        {notice && <p role="status">{notice}</p>}
        {autoStatus && (autoStatus.failed ? <ErrorMessage>{autoStatus.message}</ErrorMessage> : <p role="status">{autoStatus.message}</p>)}
        {error && <ErrorMessage>{error}</ErrorMessage>}
        <div className="workflow-actions">
          {step > 0 && <button type="button" className="workflow-link" disabled={busy} onClick={() => save(step - 1)}>Back</button>}
          <Button loading={busy} disabled={step === 5 && (!declaration || missing.length > 0)} onClick={() => save(step === 5 ? step : step + 1, false, step === 5)}>
            {step === 5 ? 'Submit for review' : 'Save and continue'}
          </Button>
          <button type="button" className="workflow-link" disabled={busy} onClick={() => save(step, true)}>Save and exit</button>
          <button type="button" className="workflow-link" disabled={busy} onClick={() => save(step)}>Save draft</button>
        </div>
      </div>
    </div> : <>
      {notice && <p role="status">{notice}</p>}
      <EvidenceList files={record.evidence} path={path} />
    </>}
    <History entries={record.history} catalogs={catalogs} />
  </>
}

function LoadedApplication({ id, catalogs, close }) {
  const state = useVerificationData(endpoint + '/' + id)
  if (state.error) return <>
    <button type="button" className="workflow-link" onClick={close}>← Verification center</button>
    <ErrorMessage>{state.error}</ErrorMessage>
  </>
  if (!state.data) return <LoadingIndicator>Loading application…</LoadingIndicator>
  return <Wizard initial={state.data} catalogs={catalogs} close={close} />
}

export default function EditorVerification() {
  const [search, setSearch] = useSearchParams()
  const [revision, setRevision] = useState(0)
  const id = search.get('application')
  const state = useVerificationData('verification-center?refresh=' + revision)
  return <div className="verification-page stack">
    {!id && <Link to="/account">← Your account</Link>}
    {state.error ? <><ErrorMessage>{state.error}</ErrorMessage><Button onClick={() => setRevision(value => value + 1)}>Try again</Button></> :
      !state.data ? <LoadingIndicator>Loading verification center…</LoadingIndicator> :
      id ? <LoadedApplication key={id} id={id} catalogs={state.data} close={() => { setSearch({}); setRevision(value => value + 1) }} /> :
        <Center data={state.data} open={application => setSearch({ application })} />}
  </div>
}
