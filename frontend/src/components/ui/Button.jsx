export default function Button({ children, loading = false, disabled, type = 'button', ...props }) {
  return (
    <button {...props} className="button" type={type} disabled={disabled || loading} aria-busy={loading || undefined}>
      {children}
    </button>
  )
}
