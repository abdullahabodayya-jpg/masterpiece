export function LoadingIndicator({ children = 'Checking your session…' }) {
  return <p className="loading" role="status">{children}</p>
}

export function ErrorMessage({ children }) {
  return <p className="error-message" role="alert">{children}</p>
}

export function EmptyState({ title, children }) {
  return (
    <section className="stack">
      <h1>{title}</h1>
      {children}
    </section>
  )
}

export function StatusBadge({ children }) {
  return <span className="status-badge">{children}</span>
}
