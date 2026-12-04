import { useState } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import Button from '../components/ui/Button.jsx'
import { ErrorMessage } from '../components/ui/feedback.jsx'
import { useAuth } from '../features/auth/useAuth.js'

export function SignOutButton() {
  const { endSession } = useAuth()
  const navigate = useNavigate()
  const location = useLocation()
  const [pending, setPending] = useState(false)
  const [error, setError] = useState(null)

  async function handleSignOut() {
    setPending(true)
    setError(null)
    try {
      await endSession()
      navigate(location.pathname.startsWith('/staff') ? '/staff/login' : '/signed-out', { replace: true })
    } catch (error) {
      setError(error.message)
      setPending(false)
    }
  }

  return (
    <div className="stack">
      <div><Button loading={pending} onClick={handleSignOut}>{pending ? 'Signing out…' : 'Sign out'}</Button></div>
      {error && <ErrorMessage>{error}</ErrorMessage>}
    </div>
  )
}
