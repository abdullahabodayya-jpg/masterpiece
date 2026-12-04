import { useEffect, useRef, useState } from 'react'
import Button from '../components/ui/Button.jsx'
import { ErrorMessage } from '../components/ui/feedback.jsx'
import { api } from '../services/api/client.js'

function ProfileImage({ kind, initial }) {
  const [saved, setSaved] = useState(initial)
  const [selection, setSelection] = useState(null)
  const [progress, setProgress] = useState(null)
  const [busy, setBusy] = useState(false)
  const [status, setStatus] = useState('')
  const [error, setError] = useState('')
  const lock = useRef(false)
  const input = useRef(null)
  const label = kind === 'profile' ? 'Profile picture' : 'Cover picture'
  useEffect(() => () => {
    if (selection) URL.revokeObjectURL(selection.preview)
  }, [selection])

  function pick(file) {
    if (!file || busy) return
    setStatus('')
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 5 * 1024 * 1024) {
      setSelection(null)
      setError('Choose a JPEG, PNG, or WebP image up to 5 MB.')
      return
    }
    setError('')
    setSelection({ file, preview: URL.createObjectURL(file) })
  }

  async function change(remove) {
    if (lock.current || (!remove && !selection)) return
    lock.current = true
    setBusy(true)
    setError('')
    setStatus('')
    try {
      const url = 'me/profile/images/' + kind
      await api.get('csrf-cookie')
      let response
      if (remove) {
        response = await api.delete(url)
      } else {
        const data = new FormData()
        data.set('image', selection.file)
        setProgress(0)
        response = await api.post(url, data, {
          timeout: 60000,
          onUploadProgress: event => setProgress(event.total ? Math.round(event.loaded / event.total * 100) : 0),
        })
      }
      const profile = response.data?.data
      if (!profile?.id) throw new Error('FRAME could not confirm the change. Reload your profile before retrying.')
      setSaved(profile[kind + '_image_url'])
      setSelection(null)
      setStatus(remove ? label + ' removed.' : label + ' saved.')
      if (input.current) input.current.value = ''
    } catch (failure) {
      setError(Object.values(failure.fields ?? {}).flat().join(' ') || failure.message)
    } finally {
      lock.current = false
      setBusy(false)
      setProgress(null)
    }
  }

  return <section className="account-panel stack">
    <h3>{label}</h3>
    {(selection?.preview || saved) && <img className={'profile-media-preview ' + kind} src={selection?.preview || saved} alt={label + (selection ? ' preview' : '')} />}
    <label className="form-field upload-zone" onDragOver={event => event.preventDefault()} onDrop={event => { event.preventDefault(); pick(event.dataTransfer.files[0]) }}>
      Choose an image or drop it here
      <input ref={input} type="file" accept="image/jpeg,image/png,image/webp" disabled={busy} onChange={event => pick(event.target.files[0])} />
      <small>JPEG, PNG or WebP · 5 MB maximum</small>
    </label>
    {progress !== null && <progress aria-label={label + ' upload progress'} value={progress} max={100} />}
    {status && <p role="status">{status}</p>}
    {error && <ErrorMessage>{error}</ErrorMessage>}
    <div className="workflow-actions">
      <Button disabled={!selection} loading={busy} onClick={() => change(false)}>{saved ? 'Replace picture' : 'Upload picture'}</Button>
      {selection && <button className="workflow-link" type="button" disabled={busy} onClick={() => { setSelection(null); if (input.current) input.current.value = '' }}>Discard preview</button>}
      {saved && <button className="workflow-link" type="button" disabled={busy} onClick={() => change(true)}>Remove picture</button>}
    </div>
  </section>
}

export default function ProfileImages({ profile }) {
  return <div className="stack">
    <h2>Profile images <small>(optional)</small></h2>
    <p>These images appear on your public profile when your account is active.</p>
    <ProfileImage kind="profile" initial={profile.profile_image_url} />
    <ProfileImage kind="cover" initial={profile.cover_image_url} />
  </div>
}
