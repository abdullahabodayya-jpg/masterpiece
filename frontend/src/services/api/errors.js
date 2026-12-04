const statusErrors = {
  401: ['unauthenticated', 'Sign in to continue.'],
  403: ['forbidden', 'You cannot access this area.'],
  404: ['not_found', 'The requested resource is unavailable.'],
  409: ['conflict', 'The request conflicts with the current state.'],
  419: ['csrf_failed', 'Your session could not be confirmed. Refresh and try again.'],
  422: ['validation_failed', 'Check the highlighted fields.'],
  429: ['rate_limited', 'Too many requests. Try again shortly.'],
}

export function normalizeApiError(error) {
  const { status = null, data, headers } = error.response ?? {}
  const [kind, fallback] = statusErrors[status] ?? (status === null
    ? ['network', 'Could not reach FRAME. Check your connection and try again.']
    : ['server', 'FRAME could not complete the request. Try again shortly.'])
  const details = data?.error
  return Object.assign(new Error(status === 422 ? details?.message ?? data?.message ?? fallback : fallback), {
    name: 'ApiError',
    kind,
    status,
    fields: details?.fields ?? data?.errors ?? {},
    requestId: details?.request_id ?? headers?.['x-request-id'] ?? null,
    retryAfter: headers?.['retry-after'] ?? null,
  })
}
