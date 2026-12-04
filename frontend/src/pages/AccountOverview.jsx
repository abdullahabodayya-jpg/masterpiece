import { useState } from 'react'
import { Link, useLocation } from 'react-router-dom'
import Button from '../components/ui/Button.jsx'
import { useAuth } from '../features/auth/useAuth.js'
import { SignOutButton } from '../routes/SignOutButton.jsx'
import { api } from '../services/api/client.js'

export default function AccountOverview() {
  const { session: { user } } = useAuth()
  const location = useLocation()
  const [email, setEmail] = useState('idle')
  const needsConfirmation = !user.email_verified || user.status === 'pending_verification'
  async function send() {
    setEmail('sending')
    try {
      await api.get('csrf-cookie')
      await api.post('email/verification-notification')
      setEmail('sent')
    } catch (error) {
      setEmail(error.status === 429 ? 'limited' : 'failed')
    }
  }
  return <>
    <h1>Your account, at a glance</h1>
    <p>Welcome, {user.name}.</p>
    {location.state?.profileSaved && <p role="status">Your profile was saved to FRAME.</p>}
    <section className="stack account-panel">
      <h2>Account access</h2>
      <p>{user.status === 'active' ? 'Your account is active.' : 'Confirm your email to activate your account. You can set up your profile while you wait.'}</p>
      {user.status === 'active' && <Link to={'/' + user.role + '/dashboard'}>Open your workspace</Link>}
    </section>
    <section className="stack account-panel" id="email-confirmation">
      <h2>Email confirmation</h2>
      <p>{needsConfirmation ? 'Request a confirmation link for ' + user.email + '.' : 'Your email is confirmed.'}</p>
      {needsConfirmation && <div><Button onClick={send} loading={email === 'sending'}>{email === 'sent' ? 'Resend confirmation link' : 'Send confirmation link'}</Button></div>}
      {email === 'sent' && <p role="status">Check your inbox for the confirmation link.</p>}
      {email === 'limited' && <p role="alert">Too many requests. Wait a moment and try again.</p>}
      {email === 'failed' && <p role="alert">The link could not be sent. Email delivery may be unavailable.</p>}
    </section>
    <Link className="cta" to="/onboarding">Set up your profile</Link>
    {user.status === 'active' && <Link to="/profile/links">Manage profile links</Link>}
    {user.role === 'editor' && user.status === 'active' && <Link to="/editor/portfolio">Add portfolio samples</Link>}
    {user.status !== 'active' && <small>Profile links{user.role === 'editor' ? ' and portfolio samples' : ''} become available when your account is active.</small>}
    {user.role === 'editor' && <Link to="/editor/verification">Professional verification</Link>}
    <SignOutButton />
  </>
}
