import { useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { Camera, Scissors } from 'lucide-react'
import Button from '../components/ui/Button'
import FormField from '../components/ui/FormField'
import { ErrorMessage } from '../components/ui/feedback'
import { register, signIn } from '../features/auth/authService'
import { useAuth } from '../features/auth/useAuth'

function PasswordField(props) {
  const [visible, setVisible] = useState(false)
  return <div className="password-field">
    <FormField {...props} type={visible ? 'text' : 'password'} required />
    <button type="button" aria-label={(visible ? 'Hide ' : 'Show ') + props.label.toLowerCase()} aria-pressed={visible} onClick={() => setVisible(!visible)}>{visible ? 'Hide' : 'Show'}</button>
  </div>
}

export function AccountForm({ role, staff = false }) {
  const { refreshSession } = useAuth()
  const [busy, setBusy] = useState(false)
  const lock = useRef(false)
  const [fields, setFields] = useState({})
  const [error, setError] = useState('')
  async function submit(event) {
    event.preventDefault()
    if (lock.current) return
    const form = event.currentTarget
    const values = Object.fromEntries(new FormData(form))
    if (role && values.password !== values.password_confirmation) {
      setFields({ password_confirmation: 'Enter the same password in both fields.' })
      form.elements.password_confirmation.focus()
      return
    }
    lock.current = true
    setBusy(true)
    setError('')
    setFields({})
    try {
      const email = values.email.trim().toLowerCase()
      if (role) await register({ name: values.name.trim(), email, password: values.password, password_confirmation: values.password_confirmation, role })
      else await signIn({ email, password: values.password, remember: values.remember === 'on' })
      refreshSession()
    } catch (failure) {
      const messages = Object.fromEntries(Object.entries(failure.fields ?? {}).map(([key, value]) => [key, Array.isArray(value) ? value.join(' ') : value]))
      setFields(messages)
      setError(failure.message)
      form.elements.namedItem(Object.keys(messages)[0])?.focus()
    } finally {
      lock.current = false
      setBusy(false)
    }
  }
  const passwordMode = role ? 'new-password' : 'current-password'
  return <>
    <Link to={role ? '/register' : '/'}>← {role ? 'Change account role' : 'Back to FRAME'}</Link>
    <h1>{role ? 'Create your ' + role + ' account' : staff ? 'Staff sign in' : 'Welcome back'}</h1>
    <p>{role === 'editor' ? 'Build your editing profile. Professional verification is a separate step.' : role === 'creator' ? 'Find editors and manage your content projects.' : staff ? 'Sign in with your authorized staff account.' : 'Sign in to continue your creator or editor workspace.'}</p>
    <form className="stack" onSubmit={submit}>
      {role && <FormField label="Full name" name="name" autoComplete="name" required maxLength={255} error={fields.name} />}
      <FormField label={staff ? 'Work email' : 'Email'} name="email" type="email" autoComplete="email" required maxLength={255} error={fields.email} />
      <PasswordField label="Password" name="password" autoComplete={passwordMode} minLength={role ? 8 : undefined} hint={role ? 'Use at least 8 characters.' : undefined} error={fields.password} />
      {role ? <PasswordField label="Confirm password" name="password_confirmation" autoComplete="new-password" error={fields.password_confirmation} /> :
        <label><input type="checkbox" name="remember" /> Remember me on this device</label>}
      {error && <ErrorMessage>{error}</ErrorMessage>}
      <Button type="submit" loading={busy}>{busy ? 'Please wait…' : role ? 'Create account' : 'Sign in'}</Button>
    </form>
    {role ? <Link to="/login">Already have an account? Sign in</Link> : !staff && <>
      <Link to="/register">New here? Create an account →</Link>
      <Link to="/forgot-password">Forgot your password?</Link>
      <Link to="/staff/login">Staff sign in</Link>
    </>}
  </>
}

export function RoleSelection() {
  const [role, setRole] = useState('creator')
  return <>
    <Link to="/">← Back to FRAME</Link>
    <h1>What brings you here?</h1><p>Choose how you want to work. Your account starts with one workspace.</p>
    <fieldset className="choices"><legend>Account type</legend>
      {['creator', 'editor'].map(value => <label key={value}>
        <input type="radio" name="role" checked={role === value} onChange={() => setRole(value)} />
        {value === 'creator' ? <Camera /> : <Scissors />}
        <strong>{value === 'creator' ? 'Content Creator' : 'Video Editor'}</strong>
        <span>{value === 'creator' ? 'Post briefs, find editors and manage projects.' : 'Show your portfolio and find editing work.'}</span>
      </label>)}
    </fieldset>
    <Link className="cta" to={'/register/' + role}>Continue →</Link>
    <Link to="/login">Already have an account? Sign in</Link>
  </>
}
