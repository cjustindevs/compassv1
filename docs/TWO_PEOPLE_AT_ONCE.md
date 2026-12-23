# What happens when two people act at once

Panel question (Dec 23 final defense): *what if two people send the same request at the same time?*

**Rule in COMPASS.** The first action stands. The second person gets a plain message saying what already happened, never an error page. Nothing is saved twice.

**How.** Three protections are used, often together:
- the record is locked while it is changed, so the second action waits and then sees the first one;
- the database refuses a second copy of something that must be unique;
- a change is written only if the record is still in the state the person saw.

Any form that still loses a race goes back to its page with a message.

**Proof.** Each row is covered by an automated test. Rows marked **★** were also run as two separate programs pressing the same button at the same instant on PostgreSQL (`tests/Race/two-at-once.php`). All 9 passed, three runs in a row.

| # | Two people at once | What stands | What the second person sees | Proven by |
|---|---|---|---|---|
| 1 ★ | Two Seekers ask for the same Professional time | The first request | "That time is no longer open. Choose another time." or "Someone just asked for that time. Choose another time." | AfterReferralTest, two-at-once |
| 2 | A Seeker asks for two times (two tabs) | One waiting request per referral | "You already asked for Thu, Dec 24, 9:00 AM PHT. Wait for the Professional's answer, or cancel that request first." | AfterReferralTest |
| 3 ★ | The Professional approves a time while the Seeker cancels it | Whichever came first; an approved time has exactly one appointment | "This request was already answered. Refresh the page." / "This request was already cancelled." | RaceConditionTest, two-at-once |
| 4 ★ | A Professional accepts the same referral twice | One acceptance, one first appointment | "You already accepted this referral. Its case is open." | RaceConditionTest, two-at-once |
| 5 | Two appointments for one Professional at the same time | The first appointment | "This time overlaps another of your appointments. Choose a different time." | ReferralAppointmentTest |
| 6 | The Professional schedules after the Seeker withdrew consent | Nothing is scheduled | "This referral can no longer be scheduled. Refresh the page to see its current status." | RaceConditionTest |
| 7 ★ | Two Moderators answer the same Ask Moderator for help | The first Moderator | "Nina Mod already answered this request." | ModeratorRoleTest, two-at-once |
| 8 ★ | Two Moderators take over the same chat | One Moderator continues the chat | "Nina Mod is already continuing this chat." | ModeratorRoleTest, two-at-once |
| 9 | The Helper types while a Moderator has taken over | The Moderator's message | "Nina Mod is continuing this chat. You can read along; they will hand it back to you." | ModeratorRoleTest |
| 10 ★ | Two Moderators pair the same Helper | One pairing | "Paolo Helper is already paired with Nina Mod. End that pairing first." or "…was just paired by someone else. Refresh the page." | ModeratorRoleTest, two-at-once |
| 11 | Two pairings take a Moderator's 10th place | Only 10 Helpers per Moderator | "Nina Mod already has 10 Helpers, the most a Moderator can have." | ModeratorRoleTest |
| 12 ★ | A Helper presses Time in on two devices | One time-in | "You already timed in at 7:10 PM PHT." | HelperAttendanceTest, two-at-once |
| 13 ★ | Two Moderators verify the same duty | The first verification | "Omar Mod already verified this duty." | HelperAttendanceTest, two-at-once |
| 14 | The Moderator and the Adviser evaluate the same session | One evaluation | "This session was already evaluated, so no changes were saved." | ModeratorRoleTest, AdviserEvaluationQueueTest |
| 15 ★ | The Adviser closes the same review from two tabs | The first final remark | "Lea Cruz already closed this review." | DocumentationEvaluationTest, two-at-once |
| 16 | The Helper corrects documentation after the review was closed | The closed review | "This review is closed, so it can no longer be changed." | DocumentationEvaluationTest |
| 17 | Two Advisers review the same referral | The first review | "This referral has already been reviewed." | ConsentReferralEmergencyTest |
| 18 | Two staff resolve the same emergency | The first outcome | "This emergency was already resolved or closed. Refresh the page to see its outcome." | SystemCorrectionsTest |
| 19 | A transfer is answered twice | The first answer | "This transfer was already answered or the referral changed. Refresh the referral to see who is responsible now." | EscalationOperationsTest |
| 20 | Two staff record the safety review of a withdrawal | The first review | "This safety review was already recorded on Dec 23, 2026 4:10 PM." | ReferralWithdrawalTest |
| 21 | Two staff assign a Helper to the same waiting Seeker | One assignment | The second assignment is refused with a message | EscalationOperationsTest, ModeratorAdviserModuleTest |
| 22 | Two staff edit the same duty from an old form | The newer change | "This duty was changed by another staff member. Refresh it before editing." | ModeratorAdviserModuleTest |
| 23 | Background jobs run twice (reminders, no-answer, attendance) | Each item handled once | Not applicable: no one is notified twice | AfterReferralTest, HelperAttendanceTest |
| 24 | Any other form whose record changed after the page opened | The first change | The page reloads with the reason, or "Someone else changed this a moment ago. Refresh the page to see the latest, then try again if it is still needed." | RaceConditionTest |

Names and times in the messages come from the test data.

**Run the two-process check.** Point it at an empty PostgreSQL test database named `pgtest`; it rebuilds that database and refuses any other.

```bash
DB_CONNECTION=pgsql DB_DATABASE=pgtest DB_PORT=55432 php tests/Race/two-at-once.php
```
