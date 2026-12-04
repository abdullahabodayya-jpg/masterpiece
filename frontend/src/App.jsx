import { BrowserRouter, Link, Route, Routes } from 'react-router-dom'
import AuthProvider from './features/auth/AuthProvider.jsx'
import { AuthLayout, PublicLayout, WorkspaceLayout } from './layouts/Layouts.jsx'
import { EmptyState } from './components/ui/feedback.jsx'
import { SessionRoute } from './routes/SessionRoutes.jsx'
import { SignOutButton } from './routes/SignOutButton.jsx'

import Landing from './pages/Landing'
import './pages/public.css'
import { AccountForm, RoleSelection } from './pages/Account'
import { AccountEmail } from './pages/AccountEmail.jsx'
import AccountOverview from './pages/AccountOverview.jsx'
import Onboarding from './pages/Onboarding.jsx'
import EditorVerification from './pages/EditorVerification.jsx'
import StaffVerification from './pages/StaffVerification.jsx'
import ProfileSamples from './pages/ProfileSamples.jsx'
import { StaffAuthLayout, StaffLayout, StaffWorkspace } from './layouts/Operations.jsx'
import './pages/onboarding.css'

function PreviewPage({ title, children }) {
  return (
    <EmptyState title={title}>
      <p>This preview is part of the frontend foundation.</p>
      {children}
    </EmptyState>
  )
}

function WorkspacePreview({ title }) {
  return <PreviewPage title={title}><Link to="/account">Account and profile</Link><SignOutButton /></PreviewPage>
}

function App() {
  return (
    <BrowserRouter>
      <AuthProvider>
        <Routes>
          <Route element={<PublicLayout />}>
            <Route index element={<Landing />} />
            <Route path="*" element={<EmptyState title="Page not found"><Link to="/">Back to FRAME</Link></EmptyState>} />
          </Route>
          <Route element={<AuthLayout />}>
            <Route element={<SessionRoute />}>
              <Route path="login" element={<AccountForm key="login" />} />
              <Route path="register" element={<RoleSelection />} />
              <Route path="register/creator" element={<AccountForm key="creator" role="creator" />} />
              <Route path="register/editor" element={<AccountForm key="editor" role="editor" />} />
              <Route path="forgot-password" element={<AccountEmail key="forgot" mode="forgot" />} />
              <Route path="reset-password" element={<AccountEmail key="reset" mode="reset" />} />
            </Route>
            <Route path="confirm-email" element={<AccountEmail key="confirm" mode="confirm" />} />
            <Route path="signed-out" element={<EmptyState title="You’re signed out"><Link to="/login">Sign in again</Link><Link to="/">Back to FRAME</Link></EmptyState>} />
            <Route element={<SessionRoute setup />}>
              <Route path="account" element={<AccountOverview />} />
              <Route path="onboarding" element={<Onboarding />} />
            </Route>
            <Route element={<SessionRoute role="editor" setup />}>
              <Route path="editor/verification" element={<EditorVerification />} />
            </Route>
            <Route element={<SessionRoute marketplace />}>
              <Route path="profile/links" element={<ProfileSamples key="links" />} />
            </Route>
            <Route element={<SessionRoute role="editor" />}>
              <Route path="editor/portfolio" element={<ProfileSamples key="portfolio" portfolio />} />
            </Route>
          </Route>
          <Route element={<StaffAuthLayout />}>
            <Route element={<SessionRoute staff />}>
              <Route path="staff/login" element={<AccountForm key="staff" staff />} />
            </Route>
          </Route>
          <Route element={<StaffLayout />}>
            <Route element={<SessionRoute role="admin" staff />}>
              <Route path="staff" element={<StaffWorkspace />} />
              <Route path="staff/verification" element={<StaffVerification />} />
            </Route>
          </Route>
          <Route element={<WorkspaceLayout />}>
            <Route element={<SessionRoute role="creator" />}>
              <Route path="creator/dashboard" element={<WorkspacePreview title="Creator workspace" />} />
            </Route>
            <Route element={<SessionRoute role="editor" />}>
              <Route path="editor/dashboard" element={<WorkspacePreview title="Editor workspace" />} />
            </Route>
          </Route>
        </Routes>
      </AuthProvider>
    </BrowserRouter>
  )
}

export default App
