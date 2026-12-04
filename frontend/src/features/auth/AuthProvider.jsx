import { useEffect, useState } from 'react'
import { getCurrentUser, signOut } from './authService.js'
import { AuthContext } from './useAuth.js'
import { clearDrafts } from './onboardingDraft.js'

const initializing = { status: 'initializing' }

export default function AuthProvider({ children }) {
  const [session, setSession] = useState(initializing)
  const [revision, setRevision] = useState(0)

  function refreshSession() {
    setSession(initializing)
    setRevision(value => value + 1)
  }

  useEffect(() => {
    let request

    async function restore() {
      request?.abort()
      const controller = new AbortController()
      request = controller

      try {
        const user = await getCurrentUser(controller.signal)
        if (!controller.signal.aborted) {
          clearDrafts(user.id)
          setSession({ status: 'authenticated', user })
        }
      } catch (error) {
        if (controller.signal.aborted) return
        const status = error.status === 401 ? 'guest' : error.status === 403 ? 'forbidden' : 'error'
        setSession({ status, error })
      }
    }

    restore()
    window.addEventListener('focus', restore)
    return () => {
      window.removeEventListener('focus', restore)
      request?.abort()
    }
  }, [revision])

  async function endSession() {
    try {
      await signOut()
    } catch (error) {
      if (error.status !== 401) throw error
    }
    clearDrafts()
    refreshSession()
  }

  return (
    <AuthContext.Provider value={{ session, refreshSession, endSession }}>
      {children}
    </AuthContext.Provider>
  )
}
