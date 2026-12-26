# Phase 4 report - Examinations (ERD Part 4)

**Status: written, NOT run.** No PHP was available where this code was written, so none of it, including the tests, has been run. CI has to run it. The candidate screen (`resources/js/exam.js`) has **no automated test at all**: it needs a manual check on a real phone-width browser (or a Playwright script, which I can write next).

Phase 4 sits on top of Phase 3b (the question bank aligned with ERD Part 3). It is delivered as one piece, as you decided. School profile only.

## What was built

| Area | What it does |
|---|---|
| Setup (officer) | A four-step flow: details, questions, students, review and publish. Examinations are Draft, Published, Ended, Archived; Upcoming / Ongoing / Completed is worked out from the clock. |
| Choosing questions | **Manual** (pick approved questions, optional marks per exam), **topic quota** (a number per topic, optionally a difficulty mix) or **automatic** (a total, optionally a difficulty mix). |
| Quota planning | Topic counts and difficulty counts are limits on the same questions, so they are met together with a small max-flow planner. Publishing is blocked, with a plain-language reason, when the approved pool cannot meet the counts. |
| Publishing | Checks everything, pins each chosen question to the version approved right then (a drawn exam freezes its whole pool), creates the student assignments, and locks the definition. |
| Students | Whole class, chosen arms, or named students. Late students can be added to a running exam. |
| Taking the exam | A student sees assigned exams, reads the instructions, enters the access code if there is one and starts. The attempt gets a private snapshot of the questions (copied text, options, pictures, content hash); the answer key is stored apart and is never sent to the browser. |
| Answers | Autosave per question, safe to repeat and safe out of order (only a higher sequence number is stored). The browser keeps unsent answers on the device and retries, so a dropped connection loses nothing. Flag-for-review and a question navigator are included. |
| Time | The server clock decides. The deadline is start + duration + extra time, capped by the closing time for a hard-close exam. The browser counts down from the server's remaining time and warns at 5 and 1 minute. When time is up the attempt is handed in by the server, even if the browser is gone (a scheduled sweep every minute, plus a check on every request). |
| One window | Signing in again on another device takes over the exam; the old window gets a clear message and its saves are refused. |
| Marking | Objective answers are marked on hand-in from the snapshotted key, in the background, once and only once. A result row (version 1) is recorded; an exam with theory questions stays "awaiting theory". |
| What students see after | Chosen per exam: nothing, the score, or the score with answers and explanations. The key is read for a student only on the completion page, only after hand-in. |
| Officer controls | A live page of who has not started, is writing, or has handed in; give extra time; end one attempt; void an attempt (with a reason); end the whole exam; archive. Results page and a spreadsheet-safe download. Every control is audited. |
| Activity log | Focus lost/regained, connection lost/restored, warnings shown, session taken over, time extended, hand-in. A deterrent and audit trail, not proof. |

## Decisions I made (please check)

- **Pass mark is a percentage** (0 to 100). The ERD only says "decimal".
- **Latest answer only** per question, as you approved (no answer revision table).
- **One attempt per student** (`attempt_no` is 1). A retake would be a later decision.
- **Theory questions** can be in an exam and the candidate can type an answer; they are not marked here (Results slice). Such an attempt shows "awaiting theory".
- **Results status** is `complete` straight away for objective-only exams; I did not use a separate `objective_marked` step.
- **Eligible questions** for drawing: approved (not retired), the exam's subject, and either no level or the class's level. Rights status does not matter inside a school.
- **Students without a current enrolment** are skipped when an exam is published, and the review step shows the count.
- **No file upload answers yet:** the table exists, the screen does not.

## Not built (left for later phases, as the ERD says)

Theory marking and result sheets, re-marking versions, report cards, the sync of results to central, exam rooms and invigilator roles, rubric screens.

## How to try it by hand once it builds

1. As administrator: add examination categories (Question bank, Topics and categories), approve some questions, then Examinations, New examination.
2. Publish, then sign in as a student (use Student sign-in details to issue a login) and start the exam on a phone-width window.
3. Turn the network off in the browser tools, answer, turn it on, and check the answers arrive. Open the exam in a second browser to see the takeover message.

## Needs attention at the first test run

- The question bank migration changed in 3b under the same file name, so the staging database must be reset once before deploying (drop and recreate the schema).
- `katex` and the new `exam.js` must build (`npm run build` in CI).
