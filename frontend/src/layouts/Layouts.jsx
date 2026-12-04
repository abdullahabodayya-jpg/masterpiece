import HeaderControls from './HeaderControls'
import { Link, Outlet } from 'react-router-dom'

function Header({ accountLinks = false }) {
  return (
    <header className="site-header">
      <div className="container header-content">
        <Link className="brand" to="/">{accountLinks ? <>FRA<span>ME</span></> : 'FRAME'}</Link>
        <HeaderControls accountLinks={accountLinks} />
      </div>
    </header>
  )
}

function PageLayout({ accountLinks, contentClass }) {
  return (
    <>
      <a className="skip-link" href="#main-content">Skip to content</a>
      <Header accountLinks={accountLinks} />
      <main id="main-content" tabIndex={-1} className={contentClass}>
        <Outlet />
      </main>
    </>
  )
}

export function PublicLayout() {
  return <PageLayout accountLinks contentClass="container page-content" />
}

export function AuthLayout() {
  return <PageLayout contentClass="auth-card stack" />
}

export function WorkspaceLayout() {
  return <PageLayout contentClass="container page-content" />
}
