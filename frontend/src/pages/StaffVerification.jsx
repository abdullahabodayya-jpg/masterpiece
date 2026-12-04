import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import Button from '../components/ui/Button.jsx'
import { ErrorMessage, LoadingIndicator } from '../components/ui/feedback.jsx'
import { api } from '../services/api/client.js'
import { ApplicationSummary, EvidenceList } from './EditorVerification.jsx'

const base = 'staff/verification-center'
const choices = ['personal', 'background', 'specialties', 'software', 'evidence']
const labels = { claim: 'Claim for review', approve: 'Approve', reject: 'Reject', request_evidence: 'Request evidence', revoke: 'Revoke approval' }

export default function StaffVerification() {
  const [queue, setQueue] = useState(null)
  const [record, setRecord] = useState(null)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [page, setPage] = useState(1)
  const [reload, setReload] = useState(0)
  const [action, setAction] = useState('approve')
  const lock = useRef(false)
  useEffect(() => {
    const request = new AbortController()
    api.get(base, { signal: request.signal, params: { page } }).then(({ data }) => {
      if (!request.signal.aborted) setQueue(data)
    }).catch(failure => { if (!request.signal.aborted) setError(failure.message) })
    return () => request.abort()
  }, [page, reload])

  async function run(work) {
    if (lock.current) return
    lock.current = true
    setBusy(true)
    setError('')
    try {
      const { data: { data } } = await work()
      setRecord(data)
    } catch (failure) {
      setError(Object.values(failure.fields ?? {}).flat().join(' ') || failure.message)
    } finally {
      lock.current = false
      setBusy(false)
    }
  }

  function decide(item, decision, extra = {}) {
    return run(async () => {
      await api.get('csrf-cookie')
      return api.post(base + '/' + item.id + '/decisions', { action: decision, revision: item.revision, ...extra })
    })
  }

  const latest = record?.history.slice().reverse().find(item => item.action === 'submitted')
  return <>
    <Link to="/staff">← Assigned workspace</Link>
    <h1>Specialty verification reviews</h1>
    {error && <ErrorMessage>{error}</ErrorMessage>}
    {record ? <>
      <div className="workflow-actions"><button type="button" className="workflow-link" disabled={busy} onClick={() => { setRecord(null); setAction('approve'); setReload(value => value + 1) }}>Back to queue</button></div>
      <h2>{record.specialty}</h2><p>{record.status.replaceAll('_', ' ')} · Criteria {record.criteria_version}</p>
      {latest && <section className="account-panel stack"><h2>Submitted snapshot</h2>
        <ApplicationSummary values={latest.snapshot.application} catalogs={latest.snapshot.catalogs} />
        <p>{latest.snapshot.declaration}</p>
        <EvidenceList files={record.evidence.filter(file => latest.snapshot.evidence.some(item => item.id === file.id))} path={base + '/' + record.id} />
      </section>}
      {['under_review', 'approved', 'expired'].includes(record.status) && <form className="stack" onSubmit={event => {
        event.preventDefault()
        const values = new FormData(event.currentTarget)
        const selected = record.status === 'under_review' ? action : 'revoke'
        void decide(record, selected, { reason: values.get('reason'), ...(selected === 'request_evidence' ? { sections: values.getAll('sections') } : {}) })
      }}>
        <fieldset className="wizard-fields stack" disabled={busy}>
          {record.status === 'under_review' && <label className="form-field">Decision
            <select value={action} onChange={event => setAction(event.target.value)}>
              {['approve', 'reject', 'request_evidence'].map(value => <option value={value} key={value}>{labels[value]}</option>)}
            </select>
          </label>}
          <label className="form-field">Reason<textarea name="reason" required maxLength={5000} rows={4} /></label>
          {record.status === 'under_review' && action === 'request_evidence' && <fieldset className="wizard-fields">
            <legend>Sections to correct</legend><div className="chips">{choices.map(value => <label key={value}><input type="checkbox" name="sections" value={value} />{value}</label>)}</div>
          </fieldset>}
        </fieldset>
        <Button type="submit" loading={busy}>{record.status === 'under_review' ? labels[action] : labels.revoke}</Button>
      </form>}
      <section className="stack"><h2>Review history</h2>
        {record.history.map(item => <div key={item.revision + ':' + item.action} className="account-panel">
          <strong>{labels[item.action] ?? item.action} · Revision {item.revision}</strong>
          <p>{item.at} · {item.actor_id}</p>{item.reason && <p>{item.reason}</p>}
          {item.snapshot && item !== latest && <details><summary>Earlier submitted snapshot</summary>
            <ApplicationSummary values={item.snapshot.application} catalogs={item.snapshot.catalogs} />
            <EvidenceList files={record.evidence.filter(file => item.snapshot.evidence.some(evidence => evidence.id === file.id))} path={base + '/' + record.id} />
          </details>}
        </div>)}
      </section>
    </> : !queue ? error ? <Button onClick={() => { setError(''); setReload(value => value + 1) }}>Retry queue</Button> : <LoadingIndicator>Loading queue…</LoadingIndicator> : <>
      {!queue.data.length && <p>No specialty requests in your queue.</p>}
      {queue.data.map(item => <article className="account-panel stack" key={item.id}>
        <h2>{item.specialty}</h2><p>{item.status.replaceAll('_', ' ')} · Criteria {item.criteria_version}</p>
        <div><Button disabled={busy} onClick={() => item.status === 'pending' ? decide(item, 'claim') : run(() => api.get(base + '/' + item.id))}>
          {item.status === 'pending' ? 'Claim for review' : 'Open review'}
        </Button></div>
      </article>)}
      <div className="workflow-actions">
        {queue.prev_page_url && <Button onClick={() => setPage(value => value - 1)}>Previous</Button>}
        {queue.next_page_url && <Button onClick={() => setPage(value => value + 1)}>Next</Button>}
      </div>
    </>}
  </>
}
