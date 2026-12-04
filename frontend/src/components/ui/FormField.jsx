import { useId } from 'react'

export default function FormField({ label, hint, error, id, 'aria-describedby': describedBy, ...input }) {
  const generatedId = useId()
  const fieldId = id ?? generatedId
  const hintId = hint ? fieldId + '-hint' : undefined
  const errorId = error ? fieldId + '-error' : undefined

  return (
    <div className="form-field">
      <label htmlFor={fieldId}>{label}</label>
      <input
        {...input}
        id={fieldId}
        aria-invalid={error ? true : undefined}
        aria-describedby={[describedBy, hintId, errorId].filter(Boolean).join(' ') || undefined}
      />
      {hint && <small id={hintId}>{hint}</small>}
      {error && <small className="error-message" id={errorId}>{error}</small>}
    </div>
  )
}
