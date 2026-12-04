import { Link, Outlet } from 'react-router-dom'
import { ShieldCheck } from 'lucide-react'
import { SignOutButton } from '../routes/SignOutButton.jsx'
import { useAuth } from '../features/auth/useAuth.js'
import './operations.css'

function OperationsFrame({ workspace = false }) {
  return <div className="operations">
    <a className="skip-link" href="#operations-main">Skip to content</a>
    <header><Link to="/staff"><ShieldCheck size={22} /> FRAME Operations</Link></header>
    <main className={workspace ? 'operations-workspace stack' : 'operations-auth stack'} id="operations-main" tabIndex={-1}><Outlet /></main>
  </div>
}

export function StaffAuthLayout() { return <OperationsFrame /> }
export function StaffLayout() { return <OperationsFrame workspace /> }

export function StaffWorkspace() {
  const { session: { user } } = useAuth()
  const admin = import.meta.env.DEV ? 'http://localhost:8000/admin' : '/admin'
  return <>
    <h1>Your assigned workspace</h1>
    <p>Signed in as {user.name} · Administrator</p>
    <nav aria-label="Assigned workspace" className="stack operations-nav">
      <a href={admin}>Administration overview</a>
      <a href={admin + '/users'}>User management</a>
      <Link to="/staff/verification">Editor verification</Link>
    </nav>
    <SignOutButton />
  </>
}
