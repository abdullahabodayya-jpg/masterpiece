import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { Menu, Sun, Moon } from 'lucide-react'

export default function HeaderControls({ accountLinks }) {
  const [open, setOpen] = useState(false)
  const [theme, setTheme] = useState(() => {
    try { return localStorage.getItem('frame-theme') } catch { return null }
  })
  const [systemDark, setSystemDark] = useState(() => matchMedia('(prefers-color-scheme: dark)').matches)
  const dark = theme ? theme === 'dark' : systemDark
  useEffect(() => {
    const media = matchMedia('(prefers-color-scheme: dark)')
    const change = () => setSystemDark(media.matches)
    media.addEventListener('change', change)
    return () => media.removeEventListener('change', change)
  }, [])
  useEffect(() => { document.documentElement.dataset.theme = dark ? 'dark' : 'light' }, [dark])
  function toggle() {
    const next = dark ? 'light' : 'dark'
    setTheme(next)
    try { localStorage.setItem('frame-theme', next) } catch { /* In-memory preference still applies. */ }
  }
  return <div className="header-tools">
    <button className="icon-control" type="button" aria-label={'Switch to ' + (dark ? 'light' : 'dark') + ' theme'} onClick={toggle}>{dark ? <Sun/> : <Moon/>}</button>
    {accountLinks && <>
      <button className="icon-control menu-toggle" aria-label="Account navigation" aria-expanded={open} aria-controls="account-nav" onClick={() => setOpen(!open)}><Menu/></button>
      <nav id="account-nav" className={open ? 'open' : ''} aria-label="Account"><Link className="landing-secondary" to="/login">Log in</Link><Link className="cta" to="/register">Get Started</Link></nav>
    </>}
  </div>
}
