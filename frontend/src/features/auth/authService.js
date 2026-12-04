import { api } from '../../services/api/client.js'

export async function getCurrentUser(signal) {
  const { data } = await api.get('me', { signal })
  const user = data?.data
  if (typeof user?.id !== 'string' || typeof user.role !== 'string' || typeof user.status !== 'string') {
    throw new Error('FRAME returned an invalid session response.')
  }
  return user
}

export async function signIn({ email, password, remember = false }) {
  await api.get('csrf-cookie')
  await api.post('sessions', { email, password, remember })
}

export async function signOut() {
  await api.get('csrf-cookie')
  await api.delete('sessions/current')
}

export async function register(payload) {
  await api.get('csrf-cookie')
  await api.post('registrations', payload)
}
