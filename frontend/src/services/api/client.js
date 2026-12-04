import axios from 'axios'
import { normalizeApiError } from './errors.js'

export const api = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || '/api/v1',
  allowAbsoluteUrls: false,
  withCredentials: true,
  xsrfCookieName: 'XSRF-TOKEN',
  xsrfHeaderName: 'X-XSRF-TOKEN',
  headers: { Accept: 'application/json' },
  timeout: 15000,
})

api.interceptors.response.use(
  response => response,
  error => Promise.reject(axios.isCancel(error) ? error : normalizeApiError(error)),
)
