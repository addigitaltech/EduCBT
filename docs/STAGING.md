# Staging on Render and Neon (central platform only)

> Staging only. Production stays on MariaDB/MySQL (cPanel first, as approved). The school profile runs on a local school server and is not deployed to Render. This setup has not been run yet: treat the first deploy as a test of the files themselves.

## What you get

- One Render web service (Docker) running the **central** profile.
- One Neon PostgreSQL database.
- The database queue and scheduler run inside the same container (`QUEUE_VIA_SCHEDULER=true`).

## Known limits of staging

- Render free web services sleep after idle time, so the first request can take about a minute.
- The container's disk is not kept between deploys. **Question pictures uploaded on staging are lost on the next deploy** (database content is kept). Fine for testing; production uses a proper disk.
- Neon free databases pause when idle; the first query after a pause is slower.
- Postgres is only a staging convenience. Keep checking the MariaDB/MySQL CI jobs, they are the ones that matter for production.

## 1. Create the Neon database

1. In Neon create a project (suggested region: AWS Europe, Frankfurt, close to Render's Frankfurt region).
2. Create a database, for example `educbt_central`.
3. Copy the **direct** connection string (the host without `-pooler`), which looks like:
   `postgresql://USER:PASSWORD@ep-xxxx.eu-central-1.aws.neon.tech/educbt_central?sslmode=require`
   Use the direct one for migrations. Do not paste it anywhere except the Render dashboard.

## 2. Create the Render service

1. In Render choose **New, Blueprint**, pick the repository `addigitaltech/EduCBT` and branch `main`. Render reads `render.yaml`.
2. When asked for the values that are not stored in the repository, enter:

| Name | Value |
|---|---|
| `APP_KEY` | Run `echo "base64:$(openssl rand -base64 32)"` on your computer and paste the result |
| `APP_URL` | The service address, for example `https://educbt-central-staging.onrender.com` (add it after the first deploy if you do not know it yet, then redeploy) |
| `DB_URL` | The Neon direct connection string from step 1 |
| `STAGING_ADMIN_LOGIN` | The first administrator's sign-in ID (at least 3 characters, letters, digits and . _ @ / - only) |
| `STAGING_ADMIN_PASSWORD` | At least 10 characters |

3. Deploy. The first build takes several minutes. On start the container runs the migrations and creates the first administrator (once; a restart does nothing the second time).

## 3. Check it

- `https://YOUR-SERVICE.onrender.com/up` shows a green page (the platform's own check).
- Open the site, sign in with the administrator you chose, change the password, open **System health**.
- Create a subject under **Subjects and levels**, write a question, send it for review.

## 4. If something fails

- **Build fails:** open the Render build log and send me the last 60 lines.
- **Container exits at start:** the log names the reason. `APP_KEY is not set` means step 2 was skipped. A database error usually means a wrong `DB_URL`.
- **Redirects to `http://` or sign-in loops:** check `APP_URL` starts with `https://` and `TRUSTED_PROXIES` is `*`.
- **Database connection refused or SSL error:** the Neon string must include `sslmode=require`; use the direct host, not `-pooler`.
- Never paste passwords or the full `DB_URL` into chat or the repository.

## Files

`Dockerfile`, `docker/entrypoint.sh`, `docker/apache-laravel.conf`, `.dockerignore`, `render.yaml`, and the `postgres` and `docker` jobs in `.github/workflows/ci.yml` (both marked not blocking).
