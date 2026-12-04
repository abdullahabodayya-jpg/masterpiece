import { Link, Navigate, Outlet, useLocation } from 'react-router-dom'
import { useAuth } from '../features/auth/useAuth.js'
import Button from '../components/ui/Button.jsx'
import { EmptyState, ErrorMessage, LoadingIndicator, StatusBadge } from '../components/ui/feedback.jsx'
import { SignOutButton } from './SignOutButton.jsx'

const homeByRole = {
  creator: '/creator/dashboard',
  editor: '/editor/dashboard',
  admin: '/staff',
}

function AccessDenied() {
  return (
    <EmptyState title="Access unavailable">
      <p>Your account cannot open this area.</p>
      <SignOutButton />
    </EmptyState>
  )
}

export function SessionRoute({ role, staff = false, setup = false, marketplace = false }) {
  const { session, refreshSession } = useAuth()
  const location = useLocation()
  if (session.status === 'initializing') return <LoadingIndicator />
  if (session.status === 'error') {
    return (
      <EmptyState title="Session unavailable">
        <ErrorMessage>{session.error.message}</ErrorMessage>
        <div><Button onClick={refreshSession}>Try again</Button></div>
      </EmptyState>
    )
  }
  if (session.status === 'forbidden') return <AccessDenied />

  if (role || setup || marketplace) {
    if (session.status === 'guest') return <Navigate to={staff ? '/staff/login' : '/login'} replace state={{ returnTo: location.pathname + location.hash }} />
    if (role && session.user.role !== role) return <AccessDenied />
    const publicAccount = ['creator', 'editor'].includes(session.user.role)
    if ((setup || marketplace) && !publicAccount) return <AccessDenied />
    if (session.user.status === 'active' || (setup && session.user.status === 'pending_verification')) return <Outlet key={session.user.id} />
    if (!staff && session.user.status === 'pending_verification') {
      return (
        <EmptyState title="Workspace access pending">
          <div><StatusBadge>Pending verification</StatusBadge></div>
          <p>Your account must be active to open this workspace.</p>
          <Link to="/account">Open your account</Link>
          <SignOutButton />
        </EmptyState>
      )
    }
    return <AccessDenied />
  }

  if (session.status === 'guest') return <>
    {location.state?.returnTo && <p role="status">Sign in to continue to the requested page.</p>}
    <Outlet />
  </>
  const { user } = session
  if (!staff && ['creator', 'editor'].includes(user.role)) {
    const returnTo = location.state?.returnTo
    if (typeof returnTo === 'string' && /^\/(account|onboarding|profile\/links|editor\/verification|editor\/portfolio|confirm-email)(?:#.*)?$/.test(returnTo)) {
      return <Navigate to={returnTo} replace />
    }
    if (user.status === 'pending_verification') return <Navigate to="/account" replace />
  }
  const destination = staff
    ? (session.user.role === 'admin' ? '/staff' : undefined)
    : Object.hasOwn(homeByRole, session.user.role) ? homeByRole[session.user.role] : undefined
  return destination ? <Navigate to={destination} replace /> : <AccessDenied />
}
