# FRAME development instructions

## Workspace and source of truth

- Use [docs/frame-sources/](docs/frame-sources/) as the authoritative directory for engineering and business references. Apply approved decisions from the decision log. Check routes, requests, resources, migrations, and tests for current behavior. Treat proposed designs and unresolved decisions as planning references.
- FRAME is a creator-editor marketplace. Jobs and services share agreements, trusted payments, projects, deliveries, revisions, and reviews. Laravel enforces permissions and workflow transitions.
- Build React in `frontend/` with JavaScript, JSX, Vite, ESLint, plain CSS, Axios, React Router, and Lucide React. Reuse the existing app and lockfile. Add dependencies only as needed.
- `frame-backend/` runs Laravel 12 and Sanctum 4 and serves the existing Blade administration UI under `/admin`. `frame/` is the historical standalone prototype. Verify mock behavior against the actual API and current design before reuse.
- Check the Git status before editing and preserve existing work. Commit or push only with developer approval. Keep runtime files, private evidence, uploads, database dumps, and credentials out of Git.

## Local development

- Use `http://localhost:5173` for Vite and `http://localhost:8000` for Laravel. The Vite proxy forwards `/api/v1`, including the CSRF endpoint, on the browser's origin. Check Sanctum's stateful domains and session cookie settings when changing origins. Production hosting must forward the same-origin API path to Laravel and fall back to the SPA for frontend routes.
- From `frontend/`, use `npm.cmd run dev`, `npm.cmd run lint`, and `npm.cmd run build`. From `frame-backend/`, use `php artisan serve` and `php artisan route:list --path=api/v1`. Use `C:\xampp\php\php.exe` if PHP is unavailable on PATH.
- The verified development stack is Node 24.21.0, npm 11.19.0, Vite 8.4.1, PHP 8.2.12, Laravel 12.74.0, Sanctum 4.5.0, and local MariaDB 10.4.32. Verify effective configuration when troubleshooting. Keep secrets in backend configuration and out of Vite variables.
- The additive specialty migration `2026_12_04_000001` ran on local `frame_admin_demo` after a backup. Confirm the actual database and backup before applying migrations elsewhere. Use `php artisan verification:publish-criteria --local-demo` for repeatable synthetic criteria on an eligible local database. Keep PHP upload staging writable and request size limits compatible with application limits.

## Completed through FE-003-R4

- The accepted landing page uses the original hero artwork, a dark-mode mask, and clearly labeled prototype content. Preserve it unless the task explicitly calls for changes.
- Creator and editor registration, login, current-session logout, recovery, and signed email confirmation are wired to Laravel. Valid confirmation atomically verifies and activates a pending public account. Professional editor verification and staff permissions remain separate from activation.
- Role-based onboarding supports profile fields, saved catalog values, profile and cover images, profile links, and external or uploaded editor portfolio samples with visibility controls. Pending public accounts can edit their permitted profile fields. Links and portfolios follow active-account authorization. Profile setup drafts are tab-scoped; explicit saves persist fields to Laravel.
- `/editor/verification` provides a specialty status center and six-stage application wizard with private evidence, server-side draft autosave, revision checks, and submitted snapshots. `/staff/verification` supports active administrators claiming and reviewing applications, requesting corrections, approving, rejecting, and revoking. Eligibility for protected new marketplace actions requires a current approval for the exact specialty. Legacy general decisions remain historical.
- Creator and editor workspace routes still use authenticated placeholders. FRAME Operations has a separate staff shell and assigned review screen, plus links to the existing Blade admin tools.

## API and security

- Confirm contracts in `frame-backend/routes/api.php`, `routes/api/*.php`, and their implementation. Fetch `GET /api/v1/csrf-cookie` before session writes. Use Sanctum credentials, the XSRF header, and `Accept: application/json`. Laravel also exposes `GET /sanctum/csrf-cookie`.
- `POST /api/v1/sessions` accepts email, password, and optional boolean remember and returns 204. `DELETE /api/v1/sessions/current` returns 204. `GET /api/v1/me` returns user data with ID, name, email, role, status, and `email_verified`.
- `POST /api/v1/registrations` accepts name, lowercase email, password, password confirmation, and public role `creator` or `editor`. It starts a session and returns 201 with account data. Email resend, confirmation, and password recovery use their registered routes.
- Handle empty 204 responses, resource `data` envelopes, endpoint-specific list metadata, Laravel `message` and `errors`, and module `error` responses with optional `fields` and `request_id`. Distinguish unauthenticated, forbidden, CSRF, and validation errors.
- Keep evidence private and separate from profile and portfolio media. Enforce ownership, application assignment, visibility, and account restrictions on the server. Never put passwords, session tokens, recovery credentials, or private evidence in browser storage.

## Production limits and decisions

- Live mail delivery needs configured infrastructure and production verification. Local SMTP tests covered activation. Google OAuth, all-device logout, staff MFA, scoped employee permissions, and the static support workflows remain unavailable.
- D-003 decisions still include reviewer delegation and assignment policy, renewals, appeals, accepted evidence, and operational notifications. Published criteria govern the current specialty workflow. Use synthetic criteria and files for demonstrations.
- D-011 approval is required before collecting real sensitive evidence. Data handling, retention, legal hold, and incident response still require approval. Real evidence collection defaults to disabled.
- D-016 requires professional editor verification and electronic payments for the public MVP. Follow the decision log on unresolved live payment, settlement, compliance, and fee policy. Use fake providers or approved sandbox capabilities for tests.

## Design and verification

- Inspect the applicable desktop, mobile, light, and dark references before implementing a screen. Record the selected Figma node IDs when labels repeat. Store approved implementation assets locally because MCP asset URLs expire. The `93:*` auth group was the working reference. Confirm the selected revision for new work. [FRAME Figma file](https://www.figma.com/design/cZ7BWGhsl4nUpRqUr6EwfY/master-piece-ux?node-id=0-1)
- Verify responsive layouts, keyboard interaction, focus and validation, guarded routes, and the Laravel browser session flow. Run frontend lint and build for frontend changes, and document skips or blockers.
- Verify effective backend test configuration and provider fakes before running tests. SQLite can safely run focused tests that support it. Run MariaDB-specific tests only on their dedicated isolated schemas with the appropriate provider fakes.
