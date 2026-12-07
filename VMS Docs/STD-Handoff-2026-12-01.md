# State Transition Diagram (STD) handoff: complete, confirmed, in build order

Date: 2026-12-01. For the team members drawing the diagrams. Requested by the panel.

All open questions from the earlier draft were checked against the code (section 6). Nothing is left to confirm. Everything below is confirmed unless it says otherwise.

## Panel rule: symbols
Use only these three symbols. **Do not use composite states.**
1. Initial state (filled dot).
2. Final state (bullseye).
3. Simple state (rounded box).

Arrows are labeled `trigger [who]`. "(initial)" means draw the filled dot, "(final)" means draw the bullseye.

---

## 1. Build order (do these in this order)

**Phase 0: agree before anyone draws (30 minutes, one person)**
- One template: the 3 symbols, same colors, same arrow label style `trigger [who]`.
- One naming rule: state names exactly as written here (they match the system's own labels).
- One file naming rule: `STD-D01-Ticket`, `STD-D02-WorkItem`, and so on.

**Phase 1: core maintenance workflow (draw first, everything else depends on it)**
| Order | ID | Diagram | States | Size | Why first |
|---|---|---|---|---|---|
| 1 | D01 | Maintenance Ticket | 6 | L | The hub. Every other diagram points back to it. |
| 2 | D02 | Ticket Work Item | 4 | M | The ticket's progress depends on its items. Draw right after, or at the same time as D01 by a second person. |
| 3 | D03 | Outside shop repair | 5 | M | A sub-cycle inside a work item. Needs D02. |
| 4 | D04 | Issue Report | 5 | M | Where tickets come from; linked to D01. |
| 5 | D05 | Maintenance Schedule | 5 | L | Creates tickets (D01). Needs D01 first. |

**Phase 2: what the repair work does to the vehicle**
| Order | ID | Diagram | States | Size | Depends on |
|---|---|---|---|---|---|
| 6 | D06 | Vehicle Status | 4 | M | D01 (tickets change status) |
| 7 | D07 | Decommission Proposal | 4 | S | D06 |
| 8 | D08 | Vehicle Condition and Condition Check | 2 | S | D04, D01 |
| 9 | D09 | Vehicle Readiness | 6 | M | D06, D08 |
| 10 | D10 | Maintenance Record | 4 | M | D02, D01 |

**Phase 3: people and platform**
| Order | ID | Diagram | States | Size | Depends on |
|---|---|---|---|---|---|
| 11 | D11 | User Account | 4 | M | none |
| 12 | D12 | Barangay Administrator Assignment (Super Admin) | 4 | M | D11 |
| 13 | D13 | Concern Report (Support Center) | 3 | S | none |
| 14 | D14 | Login Session and Impersonation | 4 | M | D11 |

**Phase 4: supporting, draw last (small, mostly independent)**
| Order | ID | Diagram | States | Size | Depends on |
|---|---|---|---|---|---|
| 15 | D15 | Salvage List | 2 | S | D07 |
| 16 | D16 | Ticket Archive | 3 | S | D01 |
| 17 | D17 | Vehicle Archive | 2 | S | D06 |
| 18 | D18 | Vehicle Import | 2 | S | none |
| 19 | D19 | Barangay Boundary Review | 3 | S | D12 |
| 20 | D20 | Notification | 2 | S | none |

Size: S = 2 to 3 states, 15 minutes. M = 4 to 6 states, 30 minutes. L = many transitions and loops, about an hour.

**Suggested split for three people**
- Person A: Phase 1 (D01 to D05). This is the critical path; start it first.
- Person B: Phase 2 (D06 to D10), starting once D01 is drawn.
- Person C: Phase 3 and Phase 4 (D11 to D20). These can start right away.

Everything on the critical path is Phase 1. If time is short, finish Phases 1 to 3 (D01 to D14) and treat Phase 4 as optional.

---

## 2. Coverage check: every page by role (nothing left behind)

| Role | Page | State-changing things on it | Diagram |
|---|---|---|---|
| **Admin** | Dashboard | reads only | none |
| | View Vehicles, Ready, Not Ready | status, condition, readiness, archive, decommission | D06, D07, D08, D09, D17 |
| | Maintenance, Repair Tickets | ticket, work item, outside shop | D01, D02, D03 |
| | Scheduled Services | schedule approval and lifecycle | D05 |
| | Records | maintenance record | D10 |
| | Users | user account | D11 |
| | Reports | reads only | none |
| | Vehicle Types | plain create, edit, delete | none |
| | Salvage Inventory | salvage list and parts | D15 |
| | Activity Log | reads only | none |
| | Ticket Archives | archive, restore, delete | D16 |
| | Issue Reports | issue report | D04 |
| | Vehicle Import | import | D18 |
| **Custodian** | Dashboard | reads only | none |
| | Condition Monitoring | condition check, condition | D08 |
| | Scheduled Services | propose and manage schedules | D05 |
| | View Vehicles, Readiness Check, Ready / Not Ready | readiness, vehicle status | D09, D06 |
| | Vehicle Location | plain records | none |
| | My Tasks (verifications) | ticket verification | D01, D10 |
| | Vehicle History | reads only | none |
| | Report or propose issue | issue report, ticket proposal | D04, D01 |
| **Mechanic** | Dashboard | reads only | none |
| | My Tasks | work item, repair log, return to Admin, no repair needed | D02, D03 |
| | Scheduled Services | start a schedule early | D05 |
| | Salvage Inventory, Decommission proposal | propose or withdraw decommissioning, salvage list and parts | D07, D15 |
| **Super Admin** | Dashboard | reads only | none |
| | Barangay Management | Administrator assignment, boundary review | D12, D19 |
| | Users | user account, role change | D11 |
| | Support Center | concern reports | D13 |
| | Activity Log | reads only | none |
| **Account Switcher** | Impersonation hub | session and impersonation | D14 |
| **Public** | Login, change password, concern form | session, user account, concern report | D14, D11, D13 |
| **All roles** | Notification bell | unread, read | D20 |

Not stateful, so no diagram: Dashboard, Reports, Activity Log, Vehicle History, Vehicle Location, Vehicle Types, profile edits, file uploads.

---

## 3. Diagram details

### D01. Maintenance Ticket
States: Pending Approval, Active, For Verification, Closed, Declined, Cancelled.
- (initial) -> Pending Approval : propose ticket [Custodian]
- (initial) -> Active : a due schedule creates an approved job [system, or Mechanic starts early]
- Pending Approval -> Active : approve and assign mechanic [Admin]
- Pending Approval -> Declined : decline with reason [Admin]
- Declined -> Pending Approval : resubmit [Custodian] or un-decline [Admin]
- Active -> For Verification : every work item has been submitted [system, after the mechanic's last submit]
- For Verification -> Closed : verification approved [independent Custodian]
- For Verification -> Active : verification rejected, returned for rework [Custodian]
- Active -> Cancelled, For Verification -> Cancelled : cancel with a reason [Admin]
- Cancelled -> Active, Cancelled -> For Verification : restore [Admin]. It goes back to For Verification if every item was already submitted, otherwise Active.
- Closed -> (final). A closed ticket is locked and can never be reopened.
Rules: the verifier cannot be the person who repaired it. Approval is not verification. A ticket with a shop visit in progress cannot be cancelled.
Note: a restored ticket that was never inspected shows an old "Open" status. It is reachable only that way. Draw it as Active.
Also: deleting a ticket sends it to the archive (D16).

### D02. Ticket Work Item
States: Open, Under Repair, For Inspection, Done.
- (initial) -> Open : item added to a ticket [Custodian / Admin]
- Open -> Under Repair : mechanic assigned [Admin]
- Under Repair -> For Inspection : repair log submitted [Mechanic]
- Under Repair -> For Inspection : "No repair needed", with notes [Mechanic]
- For Inspection -> Under Repair : ticket verification rejected, rework [Custodian]
- Under Repair -> Under Repair : returned to the Admin, unassigned, then reassigned [Mechanic, Admin]
- For Inspection -> Done : ticket verification approved and the ticket closes [system]
- Done -> (final)
Not drawn: the system's list also contains Pending Approval, For Confirmation and Deferred. No code sets any of them (their routes were removed), so they are not real states. "Put on hold" and "Resume" remain only in the backend and were removed from the screens by decision, so do not draw them.

### D03. Outside shop (external) repair
States: Not sent, Sent to shop, Returned, Tested.
- Not sent -> Sent to shop : record hand-over [Custodian]
- Sent to shop -> Returned : receive back with notes, cost, warranty [shop tester, a Mechanic]
- Returned -> Tested : tester confirms the test and submits the log [Mechanic]
- Tested -> (goes into ticket verification, D01)
- Tested -> Not sent : verification rejected, a new shop visit is recorded [Custodian]
Rule: the ticket cannot be cancelled while the vehicle is at the shop and not yet returned.

### D04. Issue Report
States: Pending, Under Review, In Maintenance, Resolved, Dismissed.
- (initial) -> Pending : file report [Custodian]
- Pending -> Under Review : a ticket is proposed
- Under Review -> In Maintenance : ticket approved [Admin]
- In Maintenance -> Resolved : repair verified and the report closed [Custodian]
- Pending / Under Review -> Dismissed : dismiss with a reason, only before a ticket exists [Admin]
- In Maintenance -> Pending : the ticket is cancelled, the report returns to Pending
- Pending -> (edited or deleted) : only by the Custodian who filed it
- Resolved, Dismissed -> (final)

### D05. Maintenance Schedule
States: Pending Approval, Scheduled, Declined, Completed, Cancelled. "Job created" is a marker on Scheduled, not a status.
- (initial) -> Pending Approval : propose [Custodian]
- Pending Approval -> Scheduled : approve [Admin]
- Pending Approval -> Declined : decline [Admin]
- Declined -> Pending Approval : un-decline [Admin]
- Scheduled -> Scheduled (job created) : due date reached [system], or early start [assigned Mechanic]
- Scheduled (job created) -> Completed : the linked ticket closes; the next repeat is planned if recurring [system]
- Scheduled -> Cancelled : cancel [Admin / Custodian], or the vehicle is decommissioned [system], or the linked ticket is cancelled [system]
- Cancelled -> Pending Approval : restore [Custodian]
- Cancelled -> Scheduled : the linked ticket is restored [system]
- Scheduled -> Scheduled (held) : held with a reason, for example a duplicate open ticket [system]
- Completed -> (final)
Repeat: a loop from Completed back to a new Scheduled. "Stop repeating" ends it.

### D06. Vehicle Status
States: Available, Under Maintenance, Inactive, Decommissioned.
- (initial) -> Available : vehicle registered
- Available -> Under Maintenance : a ticket becomes active [system]
- Under Maintenance -> Available : the ticket closes or is cancelled [system]
- Available, Under Maintenance -> Inactive : set inactive [Admin]
- Inactive -> Available : reactivate [Admin]
- Available, Under Maintenance, Inactive -> Decommissioned : see D07
- Decommissioned -> (final)
Note: "In Use" was removed from the system.

### D07. Decommission Proposal
States: None, Proposed, Declined, Decommissioned.
- None -> Proposed : propose [Maintenance Personnel]
- Proposed -> None : withdraw [Maintenance Personnel]
- Proposed -> Declined : decline [Admin]
- Declined -> Proposed : propose again [Maintenance Personnel]
- Proposed -> Decommissioned : approve [Admin]. The Admin can also decommission directly (None -> Decommissioned).
- Decommissioned -> (final)
Effects: schedules of that vehicle are cancelled, and its salvage list opens (D15).

### D08. Vehicle Condition and Condition Check
States: Good, Needs Repair. (Needs Inspection and Damaged exist only in old records.)
- Good -> Needs Repair : issue reported, or a condition check fails [Custodian]
- Needs Repair -> Good : repair verified, or a check passes [Custodian]
A failed check can raise a ticket proposal (D01).

### D09. Vehicle Readiness (derived from checks and status, not typed in)
States: Never checked, Ready, Stale, Not ready, In maintenance, Out of fleet.
- (initial) -> Never checked
- Never checked, Stale, Not ready -> Ready : readiness check passes [Custodian]
- Never checked, Stale, Ready -> Not ready : check fails
- Ready -> Stale : the check ages out [time]
- (any) -> In maintenance : an active ticket exists
- In maintenance -> (previous readiness) : ticket closes
- (any) -> Out of fleet : inactive or decommissioned

### D10. Maintenance Record
States: Assigned, Under Repair, For Verification, Completed. There are two review steps.
- (initial) -> Assigned : record created for a repair
- Assigned -> Under Repair : work starts
- Under Repair -> For Verification : mechanic submits [Mechanic]
- For Verification -> Under Repair : Custodian verification marked Failed, with notes [Custodian]
- For Verification -> For Verification : Custodian verification marked Passed (still awaiting confirmation) [Custodian]
- For Verification -> Completed : Admin confirms a Passed record [Admin]
- Completed -> (final)
Rules: the verifier cannot be the person who did the repair. A record is also created automatically when a work item closes.

### D11. User Account
States: Invited, Active, Expired invite, Inactive.
- (initial) -> Invited : account created, temporary password emailed [Admin / Super Admin]
- Invited -> Active : the user signs in and changes the temporary password
- Invited -> Expired invite : temporary password expires [system]
- Expired invite -> Invited : resend credentials or change email [Admin / Super Admin]
- Active -> Inactive : deactivate [Admin / Super Admin]
- Inactive -> Active : activate [Admin]
Also: role change [Super Admin]. Rule: only one Admin per barangay.
Not drawn: there is no public self-registration, and accounts are always created active-approved. The "pending account" check in the code can never be reached.

### D12. Barangay Administrator Assignment (Super Admin)
States: No Administrator, Invited, Signed in, Expired.
- (initial) -> No Administrator : barangay created
- No Administrator -> Invited : create Admin [Super Admin]
- Invited -> Signed in : the Admin changes the temporary password
- Invited -> Expired : temporary password expires [system]
- Expired -> Invited : resend or change email [Super Admin]
- Signed in -> Invited : Replace Admin: the new Admin is invited and the old one is deactivated [Super Admin]

### D13. Concern Report (Support Center)
States: Open, Resolved, Deleted.
- (initial) -> Open : anyone submits the public form (no account needed)
- Open -> Resolved : resolve [Super Admin]
- Resolved -> Open : reopen [Super Admin]
- Open, Resolved -> Deleted : delete [Super Admin]
- Deleted -> Open : restore [Super Admin]

### D14. Login Session and Impersonation
States: Logged out, Authenticated, Impersonating, Expired.
- Logged out -> Authenticated : sign in
- Authenticated -> Authenticated : forced password change on first sign in
- Authenticated -> Impersonating : "Impersonate" from the account switcher [Account Switcher]
- Impersonating -> Authenticated : end impersonation
- Authenticated, Impersonating -> Expired : token expires [time]
- Expired -> Logged out
- Authenticated -> Logged out : sign out
Rule: impersonation is read-only. Writes are blocked.

### D15. Salvage List (decommissioned vehicle)
States: List open, List finished. Each part's "quantity available" goes down as repairs use it.
- (initial) -> List open : the vehicle is decommissioned (D07)
- List open -> List open : part logged, or part used in a repair [Maintenance Personnel]
- List open -> List finished : mark finished [Maintenance Personnel]
- List finished -> List open : reopen [Maintenance Personnel]

### D16. Ticket Archive
States: Archived, Visible again, Deleted.
- Closed ticket -> Archived : archive
- Archived -> Visible again : unarchive. Only a Closed ticket can be unarchived.
- Archived -> Deleted : delete the archive entry
- Deleted -> Archived : restore
- Deleted -> (new ticket) : reopen. Only an entry that was Deleted before finishing can be reopened. It recreates the ticket in the state it had when deleted. A Closed ticket can never be reopened.
- A deleted ticket enters here with final status Deleted.

### D17. Vehicle Archive
States: In list, Archived.
- In list -> Archived : archive [Admin]
- Archived -> In list : restore [Admin]

### D18. Vehicle Import
States: Previewed, Completed. There is no cancelled or failed state.
- (initial) -> Previewed : file uploaded and checked
- Previewed -> Completed : import confirmed [Admin]
- Completed -> (final). A processed import cannot be run again.

### D19. Barangay Boundary Review (Super Admin)
States: Not found, Needs review, Verified.
- (initial) -> Not found : no boundary data for the barangay
- (initial) -> Needs review : boundary imported from the reference data
- Not found -> Needs review : a boundary is uploaded as pending [Super Admin]
- Needs review -> Verified : confirm [Super Admin]
- Needs review -> Needs review : pending boundary discarded
- Verified -> Needs review : the reference data changes (the review is cleared)

### D20. Notification
States: Unread, Read. (initial) -> Unread -> Read when opened [recipient].

---

## 4. Order summary
D01 Ticket, D02 Work Item, D03 Outside shop, D04 Issue Report, D05 Schedule (the critical path), then D06 to D10 (fleet effects), D11 to D14 (people and platform), D15 to D20 (supporting).

## 5. Removed from the earlier draft
- Donor-parts repair: no approval status is ever set. Donor parts are only recorded, so there is nothing to diagram.
- Self-registration: no such feature.
- Work item states Pending Approval, For Confirmation, Deferred, and ticket status Open: not reachable (see D01 and D02).
- "Put on hold": removed by decision.

## 6. How the open items were resolved (evidence)
1. Ticket "Open": only produced when a never-inspected cancelled ticket is restored.
2. Work item For Confirmation, Deferred, Pending Approval: no code assigns them. The confirm, defer and close routes only exist as comments.
3. Donor-parts approval: the status column is never written.
4. Maintenance record: Failed returns it to Under Repair; Passed leaves it For Verification until the Admin confirms it, then Completed.
5. Boundary: the only stored values are needs_review, verified and not_found. "Confirm" is the action that sets verified.
6. Archive reopen: only for entries deleted before finishing; it restores the ticket at its saved state.
7. Import: only previewed and completed exist.
8. User "pending" state: not reachable, because every account creation path sets it approved.
