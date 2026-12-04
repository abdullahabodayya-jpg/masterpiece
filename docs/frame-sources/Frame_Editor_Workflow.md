# Frame: Editor Workflow

| Field | Detail |
| --- | --- |
| Version and date | 0.3.0 · 24 November 2026 |
| Status | [PROPOSED] Phase 02 review draft |
| Purpose | Editor marketplace journey |
| Scope | Both public MVP intake paths and the shared transaction. Pilot inclusion is D-017 |
| Sources | Phase 01 pack v0.2.0 (Frame_PRD.md, Frame_Business_Rules.md, Frame_MVP_Scope.md, Frame_User_Stories.md and Frame_Decision_Log.md, v0.2.0). Frame_Business_Documentation.docx v1.0. Technical brief §§7/12. Owner instruction to proceed |
| Dependencies | [Use Cases](Frame_Use_Cases.md), [State Machines](Frame_State_Machines.md), [RBAC Matrix](Frame_RBAC_Matrix.xlsx), [Decision Log](Frame_Decision_Log.md) |
| Approved decisions | D-001 covers Jobs + Services in the public MVP. D-016 requires electronic payment and professional Editor verification. D-018 authorizes Phase 02 |
| Open decisions | D-003–008, D-010–013, D-017 |
| Requirement references | FR-001–011, FR-014–023, FR-025–034, FR-038, FR-043, FR-SVC-001/002 |

## Journey

| Step | Primary flow | Conditions, alternatives and exceptions | Use cases |
| --- | --- | --- | --- |
| 1. Onboard | Register as an Editor, complete account activation, configure profile, specialties, relevant tools, availability and portfolio permissions. | Account activation and professional eligibility are separate states. A private sample requires permitted reuse. | UC-01, UC-02 |
| 2. Apply for verification | Select a specialty, see the criteria version, attach allowed evidence and submit after inspection. Track the decision and next action. | Reviewer may request evidence, approve or reject. Appeal, expiry and revocation follow D-003. Verification evidence stays restricted. | UC-03 |
| 3A. Find and apply to Jobs | Browse eligible briefs, confirm specialty and deadlines and submit price, delivery and scope. Edit or withdraw only where allowed. | Unverified, suspended or expired eligibility can block protected activity. Duplicate active proposals and proposals on closed Jobs are rejected. | UC-04 |
| 3B. Publish and respond to Services | Define specialty, scope, price basis, turnaround, revisions and rights. Publish an eligible version, review the Creator’s request and clarify terms. | Pending requests retain their referenced version. Archival and verification loss trigger the agreed visibility and request policy. | UC-05 |
| 4. Confirm the engagement | Review the selected offer or clarified request, including applicable deductions and Editor net. Accept the same agreement version as the Creator. | Acceptance of a superseded version is rejected. Replayed commitment processing returns the original project identity. | UC-06, UC-07 |
| 5. Start work after activation | Monitor funding and work authorization. Download only allowed materials, coordinate by project messages and report scope changes. | Restrict access while work is awaiting required conditions. Revocation or suspension during an active engagement follows D-003 and case policy. | UC-07, UC-08, UC-10 |
| 6. Submit and revise | Upload allowed media, await inspection and submit a version. Respond to a version-specific revision and submit its resulting new version. | Existing versions and decisions stay attributable. Out-of-scope work requires recorded changes or escalation. D-007 governs any milestone dependency. | UC-10, UC-11 |
| 7. Track earnings and payout | See the agreed fees, eligible earnings and provider status. Keep accepted work, confirmation, settlement and payout separately visible. | Failed payout or a reversal enters reconciliation. Retrying a payout requires trusted status and authorized action. | UC-09, UC-13, UC-14 |
| 8. Review and seek help | Submit an eligible review, open support for payment or delivery, or raise an eligible dispute with scoped evidence. | Case review and refund execution have separate permissions. Approved IP and confidentiality terms govern later portfolio use. | UC-12–16 |

## Shared transaction checkpoints

Both paths produce one accepted commercial commitment linked to its origin. The proposed project record begins inactive. Both parties accept the exact effective agreement version. The current funding condition requires authoritative confirmation for that same obligation, amount and currency. Work access, delivery acceptance, project completion, settlement, payout and review eligibility each have their own guard. D-005, D-006 and D-007 establish provider semantics, deadlines and milestone policy.

Private access depends on current role, assignment or participation and retention policy. If a user cannot progress, expose a permitted reason and the next eligible action. A case or support referral has an owner and retains the activity timeline.

## Change history

| Version | Date | Change |
| --- | --- | --- |
| 0.3.0 | 2026-11-24 | Defined the Editor journey from onboarding through support and financial outcomes |
