import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import Button from '../components/ui/Button.jsx'
import FormField from '../components/ui/FormField.jsx'
import { ErrorMessage, LoadingIndicator } from '../components/ui/feedback.jsx'
import { api } from '../services/api/client.js'

async function list(path, signal) {
  const items = []
  let page = 1
  while (true) {
    const { data } = await api.get(path, { signal, params: { page, per_page: 100 } })
    items.push(...data.data)
    if (!data.meta.has_more) return items
    page += 1
  }
}

function SamplePreview({ url, kind, name }) {
  return kind === 'video' ? <video className="profile-media-preview" src={url} controls preload="metadata" aria-label={name} /> :
    <img className="profile-media-preview" src={url} alt={name} />
}

function ItemForm({ portfolio, categories, item, busy, progress, onSave, onClose }) {
  const [query, setQuery] = useState('')
  const [category, setCategory] = useState(item?.content_type_id ?? '')
  const [source, setSource] = useState(item?.media_url ? 'upload' : 'link')
  const [selection, setSelection] = useState(null)
  const [fileError, setFileError] = useState('')
  useEffect(() => () => { if (selection) URL.revokeObjectURL(selection.url) }, [selection])
  const filtered = categories.filter(choice => choice.id === category || choice.name.toLowerCase().includes(query.trim().toLowerCase()))

  function choose(file) {
    if (!file || busy) return
    if (!['image/jpeg', 'image/png', 'image/webp', 'video/mp4', 'video/webm'].includes(file.type) || file.size > 20 * 1024 * 1024) {
      setSelection(null)
      setFileError('Choose a JPEG, PNG, WebP, MP4, or WebM up to 20 MB.')
      return
    }
    setFileError('')
    setSelection({ file, url: URL.createObjectURL(file) })
  }

  return <form className="stack account-panel" onSubmit={event => onSave(event, source === 'upload' ? selection?.file : null)}>
    <h2>{item?.id ? 'Edit' : 'Add'} {portfolio ? 'work sample' : 'profile link'}</h2>
    <fieldset className="wizard-fields stack" disabled={busy}>
      <FormField label={portfolio ? 'Sample title' : 'Link title (optional)'} name="title" defaultValue={item?.title ?? ''} maxLength={portfolio ? 255 : 100} required={portfolio} />
      {portfolio ? <>
        <label className="form-field">Description (optional)
          <textarea name="description" rows={3} maxLength={5000} defaultValue={item?.description ?? ''} />
        </label>
        {categories.length > 8 && <FormField label="Search categories" type="search" value={query} onChange={event => setQuery(event.target.value)} />}
        <label className="form-field">Content category
          <select name="content_type_id" value={category} onChange={event => setCategory(event.target.value)} required>
            <option value="">Choose a category</option>
            {filtered.map(choice => <option value={choice.id} key={choice.id}>{choice.name}</option>)}
          </select>
        </label>
        {!categories.length && <p>Add a work sample when a content category is available.</p>}
        <label className="form-field">Sample source
          <select value={source} onChange={event => { setSource(event.target.value); setSelection(null); setFileError('') }}>
            <option value="link">External link</option><option value="upload">Upload image or video</option>
          </select>
        </label>
        {source === 'link' ? <FormField label="External sample URL" name="external_url" defaultValue={item?.external_url ?? ''} type="url" maxLength={512} required /> : <>
          {(selection?.url || item?.media_url) && <SamplePreview url={selection?.url || item.media_url}
            kind={selection ? (selection.file.type.startsWith('video/') ? 'video' : 'image') : item.media_kind}
            name={selection?.file.name || item.file_name || 'Sample preview'} />}
          <label className="form-field upload-zone" onDragOver={event => event.preventDefault()} onDrop={event => { event.preventDefault(); choose(event.dataTransfer.files[0]) }}>
            {item?.media_url ? 'Choose a replacement file' : 'Choose a file or drop it here'}
            <input type="file" accept="image/jpeg,image/png,image/webp,video/mp4,video/webm" onChange={event => choose(event.target.files[0])} />
            <small>JPEG, PNG, WebP, MP4 or WebM · 20 MB maximum</small>
          </label>
        </>}
        <label><input type="checkbox" name="is_public" defaultChecked={Boolean(item?.is_public)} /> Show publicly on my portfolio</label>
        <small>Share only work you have permission to publish.</small>
      </> : <>
        <FormField label="Platform name (optional)" name="platform_name" defaultValue={item?.platform_name ?? ''} maxLength={100} />
        <FormField label="Handle (optional)" name="handle" defaultValue={item?.handle ?? ''} maxLength={100} />
        <label><input type="checkbox" name="is_primary" defaultChecked={Boolean(item?.is_primary)} /> Use as my primary link</label>
        <FormField label="Link URL" name="url" defaultValue={item?.url} type="url" maxLength={512} required />
      </>}
    </fieldset>
    {progress !== null && <progress max={100} value={progress} aria-label="Portfolio upload progress" />}
    {fileError && <ErrorMessage>{fileError}</ErrorMessage>}
    <div className="workflow-actions">
      <Button loading={busy} disabled={portfolio && (!categories.length || (source === 'upload' && !selection && !item?.media_url))} type="submit">{busy ? 'Saving…' : 'Save ' + (portfolio ? 'sample' : 'link')}</Button>
      <button type="button" className="workflow-link" onClick={onClose} disabled={busy}>Cancel</button>
    </div>
  </form>
}

export default function ProfileSamples({ portfolio = false }) {
  const path = portfolio ? 'me/portfolio-items' : 'me/profile/links'
  const title = portfolio ? 'Portfolio and work samples' : 'Profile links'
  const lock = useRef(false)
  const [data, setData] = useState(null)
  const [editing, setEditing] = useState(null)
  const [removing, setRemoving] = useState(null)
  const [error, setError] = useState('')
  const [feedback, setFeedback] = useState('')
  const [saving, setSaving] = useState(false)
  const [progress, setProgress] = useState(null)
  const [attempt, setAttempt] = useState(0)
  useEffect(() => {
    const controller = new AbortController()
    Promise.all([
      list(path, controller.signal),
      portfolio ? list('content-types', controller.signal) : [],
    ]).then(([items, categories]) => {
      if (!controller.signal.aborted) setData({ items, categories })
    }).catch(failure => { if (!controller.signal.aborted) setError(failure.message) })
    return () => controller.abort()
  }, [portfolio, path, attempt])

  async function persist(method, endpoint, fields, upload = false) {
    if (lock.current) return
    lock.current = true
    setSaving(true)
    setError('')
    setFeedback('')
    try {
      await api.get('csrf-cookie')
      const response = await api.request({ method, url: endpoint, data: fields, ...(upload ? {
        timeout: 90000,
        onUploadProgress: event => setProgress(event.total ? Math.round(event.loaded / event.total * 100) : 0),
      } : {}) })
      const saved = response.data?.data
      if (method !== 'delete' && !saved?.id) throw new Error('FRAME could not confirm the save. Reload before retrying.')
      setData(previous => {
        if (method === 'delete') return { ...previous, items: previous.items.filter(item => item.id !== removing) }
        const items = previous.items.map(item => item.id === saved.id ? saved :
          saved.is_primary ? { ...item, is_primary: false } : item)
        return { ...previous, items: method === 'post' && !editing?.id ? [saved, ...items] : items }
      })
      setEditing(null)
      setRemoving(null)
      setFeedback(method === 'delete' ? 'Item removed.' : portfolio ? 'Work sample saved.' : 'Profile link saved.')
    } catch (failure) {
      setError(Object.values(failure.fields ?? {}).flat().join(' ') || failure.message)
    } finally {
      lock.current = false
      setSaving(false)
      setProgress(null)
    }
  }

  function save(event, file) {
    event.preventDefault()
    const fields = Object.fromEntries(new FormData(event.currentTarget))
    if (portfolio) fields.is_public = fields.is_public === 'on'
    else fields.is_primary = fields.is_primary === 'on'
    const id = editing.id
    const url = id ? path + '/' + id : path
    if (file) {
      const body = new FormData()
      Object.entries(fields).forEach(([key, value]) => body.set(key, typeof value === 'boolean' ? Number(value) : value))
      body.set('file', file)
      void persist('post', url, body, true)
    } else {
      void persist(id ? 'patch' : 'post', url, fields)
    }
  }

  return <>
    <Link to="/account">← Your account</Link>
    <h1>{title}</h1>
    <p>{portfolio ? 'Add a link or upload a work sample, then choose who can see it.' : 'Add links to your content or professional profiles and choose a primary link.'}</p>
    {data ? <>
      {data.items.map(item => (
        <article className="account-panel stack" key={item.id}>
          <div><h2>{item.title || item.platform_name || item.url || 'Work sample'}</h2>
            {!portfolio && <p>{[item.platform_name, item.handle, item.is_primary ? 'Primary link' : null].filter(Boolean).join(' · ')}</p>}
            {portfolio && <p>{[data.categories.find(category => category.id === item.content_type_id)?.name, item.external_url ? 'External link' : 'Media sample', item.is_public ? 'Public' : 'Private'].filter(Boolean).join(' · ')}</p>}
            {item.description && <p>{item.description}</p>}
            {(item.external_url || item.url) && <small className="item-url">{item.external_url || item.url}</small>}
          </div>
          {item.media_url && <SamplePreview url={item.media_url} kind={item.media_kind} name={item.file_name || 'Work sample'} />}
          {removing === item.id ? <div className="workflow-actions">
            <span>Remove this item from your profile?</span>
            <Button loading={saving} onClick={() => persist('delete', path + '/' + item.id)}>Remove item</Button>
            <button className="workflow-link" type="button" disabled={saving} onClick={() => setRemoving(null)}>Cancel</button>
          </div> : <div className="workflow-actions">
            {(!portfolio || item.external_url || item.media_url) && <button className="workflow-link" type="button" disabled={saving} onClick={() => { setEditing(item); setRemoving(null); setError('') }}>Edit</button>}
            <button className="workflow-link" type="button" disabled={saving} onClick={() => { setRemoving(item.id); setEditing(null); setError('') }}>Remove</button>
          </div>}
        </article>
      ))}
      {!data.items.length && <p>No items added yet.</p>}
      {editing ? <ItemForm key={editing.id ?? 'new'} portfolio={portfolio} categories={data.categories} item={editing} busy={saving} progress={progress} onSave={save} onClose={() => { setEditing(null); setError('') }} /> :
        <div><Button disabled={saving} onClick={() => { setEditing({}); setRemoving(null); setError('') }}>Add {portfolio ? 'work sample' : 'profile link'}</Button></div>}
    </> : error ? <Button onClick={() => { setError(''); setAttempt(value => value + 1) }}>Try again</Button> : <LoadingIndicator>Loading…</LoadingIndicator>}
    {feedback && <p role="status">{feedback}</p>}
    {error && <ErrorMessage>{error}</ErrorMessage>}
  </>
}
