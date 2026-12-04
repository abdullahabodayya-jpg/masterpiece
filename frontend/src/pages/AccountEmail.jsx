import { useState } from 'react'
import { Link, useLocation } from 'react-router-dom'
import Button from '../components/ui/Button.jsx'
import FormField from '../components/ui/FormField.jsx'
import { ErrorMessage } from '../components/ui/feedback.jsx'
import { api } from '../services/api/client.js'
import { useAuth } from '../features/auth/useAuth.js'

export function AccountEmail({ mode }) {
  const location = useLocation()
  return <AccountEmailForm key={mode + location.hash} mode={mode} location={location} />
}

function AccountEmailForm({ mode, location }) {
  const { session, refreshSession } = useAuth()
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)
  const [done, setDone] = useState(false)
  const [rejectedProof, setRejectedProof] = useState(false)
  const reset = mode === 'reset'
  const confirm = mode === 'confirm'
  const fragment = location.hash.slice(1)
  const params = new URLSearchParams(fragment)
  const signedPath = fragment.match(/^\/api\/v1\/(email\/confirm\/[0-9a-f-]{36}\/[a-f0-9]{40}\?[^#]+)$/i)?.[1]

  async function submit(event) {
    event.preventDefault()
    if (busy) return
    const fields = Object.fromEntries(new FormData(event.currentTarget))
    setBusy(true)
    setError(null)
    setRejectedProof(false)
    try {
      await api.get('csrf-cookie')
      if (confirm) await api.post(signedPath)
      else if (reset) await api.post('account-recovery/confirm', { ...fields, token: params.get('token') })
      else await api.post('account-recovery', fields)
      setDone(true)
      if (confirm) refreshSession()
    } catch (failure) {
      setRejectedProof(confirm && failure.status === 403)
      setError(!reset && failure.status === 503 ? 'Account email delivery is unavailable. Try again later.' :
        confirm && failure.status === 403 ? 'This confirmation link has expired, is invalid, or belongs to another account.' :
        Object.values(failure.fields ?? {}).flat().join(' ') || failure.message)
    } finally {
      setBusy(false)
    }
  }

  if (done) return <>
    <h1>{confirm ? 'Email confirmed' : reset ? 'Password updated' : 'Check for reset instructions'}</h1>
    <p>{confirm ? 'Your email is confirmed and your marketplace account is active.' : reset ? 'Sign in with your new password.' : 'If your email belongs to a FRAME marketplace account, look for a reset link in your inbox.'}</p>
    {confirm && <Link className="cta" to="/onboarding">Continue to profile setup</Link>}
    <Link to={confirm ? '/account' : '/login'}>{confirm ? 'Back to your account' : 'Go to sign in'}</Link>
  </>

  if (confirm && session.status !== 'authenticated') return <>
    <h1>Confirm your email</h1>
    <p>Sign in to the account this link was sent to.</p>
    <Link to="/login" state={{ returnTo: location.pathname + location.hash }}>Sign in to continue</Link>
  </>

  const valid = confirm ? signedPath : !reset || (params.has('token') && params.has('email'))
  return <>
    <Link to={confirm ? '/account' : '/login'}>← Back</Link>
    <h1>{confirm ? 'Confirm your email' : reset ? 'Choose a new password' : 'Forgot your password?'}</h1>
    {valid && !rejectedProof ? <form className="stack" onSubmit={submit}>
      {!confirm && <FormField label="Email" name="email" type="email" autoComplete="email" defaultValue={params.get('email') ?? ''} readOnly={reset} required />}
      {reset && <>
        <FormField label="New password" name="password" type="password" autoComplete="new-password" minLength={8} required />
        <FormField label="Confirm password" name="password_confirmation" type="password" autoComplete="new-password" minLength={8} required />
      </>}
      {error && <ErrorMessage>{error}</ErrorMessage>}
      <Button loading={busy} type="submit">{confirm ? 'Confirm email' : reset ? 'Update password' : 'Request reset link'}</Button>
    </form> : <>
      <ErrorMessage>{error || 'This link is invalid.'}</ErrorMessage>
      {confirm && <Link to="/account#email-confirmation">Request a new confirmation link</Link>}
    </>}
    {reset && <Link to="/forgot-password">Request a new link</Link>}
  </>
}
