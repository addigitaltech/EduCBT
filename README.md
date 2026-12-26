# EduCBT

A multi-school CBT, examination and academic-results platform for Nigerian schools.

One shared Laravel codebase runs in two profiles:

- **Central platform** - schools, question bank, subscriptions, releases and updates (cloud or shared hosting).
- **School installation** - students, classes, examinations and results on the school's own server, working with or without internet.

Each deployment has its own environment, database and storage, and is installed as exactly one profile.

## Status

| Phase | Scope | State |
|---|---|---|
| 0 | Discovery, data design, plans | Done (see `docs/design/`) |
| 1 | Foundation: profiles, sign-in, roles and permissions, audit, settings, responsive shell, health checks | **Written, not yet tested** (see `docs/PHASE-1-REPORT.md`) |
| 2 | School foundation: setup wizard, sessions and terms, classes and arms, subjects, staff, students, guardians, enrolments, teaching assignments, CSV imports | **Written, not yet tested** (see `docs/PHASE-2-REPORT.md`) |
| 3 | Question bank (3b, aligned with ERD Part 3): versions that freeze on submit with a content hash, options with their own identity, server-only answers and explanations, objective and theory questions, examination categories and mappings, review workflow, locked central questions with fork-on-edit, CSV import and export | **CI to run** (see `docs/PHASE-3-REPORT.md`) |
| 4 | Examinations: setup (manual, topic quota, automatic), publishing, candidate assignment, the live exam (autosave, server timer, one window, auto hand-in), objective marking, officer monitoring and results | **CI to run** (see `docs/PHASE-4-REPORT.md`) |
| 5 - 9 | Theory marking and results through hardening | Planned |

Nothing in this repository is described as working, secure or tested until the CI jobs have run and passed. See `docs/PROCESS.md`.

## Getting started

```bash
bash scripts/bootstrap.sh        # creates the framework files, installs dependencies, builds assets, runs tests
php artisan migrate
php artisan app:install          # sets up this installation and creates the first administrator
php artisan serve
```

Choose the profile with `APP_PROFILE=school` or `APP_PROFILE=central` in `.env` before installing. A deployment cannot change profile afterwards.

See `docs/INSTALL.md` for production setup (cron, queue worker, HTTPS).

## Repository layout

- `app/Domain/` - business logic (Identity, Access, Audit, Settings, System). No web or profile code.
- `app/Profiles/` - code that exists in only one profile (`Central`, `School`).
- `app/Http/` - thin controllers, requests and middleware.
- `database/migrations/{shared,central,school}` - each profile loads `shared` plus its own folder.
- `docs/design/` - approved design documents; `docs/handover/` - the original handover package.
- `tests/` - Pest tests (Feature, Unit, Architecture). Run the suite once per profile with `APP_PROFILE=school` and `APP_PROFILE=central`.

## Contributing

Never commit secrets, production credentials or real student data. Work on a branch and open a pull request.
