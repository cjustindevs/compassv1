<p align="center">
  <img src="public/images/compass/logo-wordmark.png" alt="COMPASS" width="280">
</p>

<p align="center">
  <strong>Competency Oversight, Monitoring, Peer Assistance, Support, and Supervision</strong><br>
  Supervised peer support for students, from the first request to professional care.
</p>

## About

COMPASS is a web platform for supervised student peer support, developed for **Project Dial-A-Friend at Divine Word College of Calapan**. It connects students who need someone to talk to with trained peer Helpers, and gives Advisers, Moderators and Psychology Professionals the tools to supervise every case.

Students use a pseudonym and choose between text chat and voice. Clinical care and emergency intervention remain the responsibility of authorized professionals and emergency services.

[How it works](#how-it-works) · [Features](#features) · [User roles](#user-roles) · [Built with](#built-with) · [Local setup](#local-setup) · [Voice calls](#voice-calls) · [Deployment](#deployment)

## How it works

```mermaid
flowchart TD
    A[Seeker gives consent<br/>and answers screening] --> B{Immediate risk?}
    B -- No --> C[Request joins<br/>the queue]
    B -- Yes --> D[Staff are alerted<br/>at once]
    D --> C
    C --> E[Matched with an<br/>eligible Helper]
    E --> F[Chat or voice<br/>session]
    F --> G[Helper documents<br/>the session]
    G --> H[Moderator or Adviser<br/>evaluates it]
    F -. needs more care .-> I[Referral to a<br/>Professional]
```

The Seeker is known only by a pseudonym. A name or contact detail is shared only through a separate, recorded step.

## Features

**Support**

- Guided consent, screening and support requests under a pseudonym
- Automatic matching by priority, readiness, duty and workload
- Live text chat and voice calls
- Self-help resources, notifications and installable pages (PWA)

**Supervision**

- Helper readiness checks, duty schedules and verified attendance
- Moderators who can guide a Helper or take over a chat
- Session notes with a log of every correction
- Competency evaluations, dashboards, reports and exports

**Safety and privacy**

- Emergency alerts from screening or a live session, with crisis resources and staff follow-up
- Professional referrals that need the Adviser's approval and the Seeker's consent
- An encrypted Identity Vault, where each authorized release is recorded
- Scheduled deletion of old records

## User roles

| Role | What they do |
| --- | --- |
| **Help Seeker** | Requests support, joins chat or voice sessions, and decides on referrals and consent. |
| **Helper** | Completes readiness checks, accepts assignments, supports the Seeker, and documents the session. |
| **Moderator** | Manages the queue, schedules and workload, guides paired Helpers, and monitors emergencies. |
| **Adviser** | Supervises Helpers, evaluates competency, and reviews screenings and referrals. |
| **Psychology Professional** | Handles assigned referrals, appointments and completion reports. |
| **System Administrator** | Manages accounts, roles, settings and audit records. |

Access depends on the role and its relationship to the case. Moderators cannot open private session transcripts.

## Built with

| Area | Technology |
| --- | --- |
| Backend | PHP 8.2+, Laravel 12, Composer |
| Interface | Blade, JavaScript, Alpine.js, Tailwind CSS, shared CSS components |
| Frontend build | Vite, Node.js, npm |
| Database | PostgreSQL; the deployed application uses Neon |
| Live updates | Laravel Reverb, Laravel Echo, authenticated polling fallbacks |
| Voice | Browser WebRTC and Metered TURN |
| Charts and documents | Chart.js and Laravel Dompdf |
| Email | Resend integration and Laravel mail configuration |
| Deployment | Docker, Nginx, PHP-FPM, Render |
| Testing | PHPUnit, Laravel feature tests, Node.js test suites |

## Local setup

### Requirements

- PHP **8.2 or newer**, with Laravel's required extensions and the PostgreSQL PDO driver. SQLite support is also needed for the automated tests.
- Composer 2.
- Node.js **22.12 or newer** and npm, matching the Vite requirements in the lockfile.
- PostgreSQL and local databases/users for the application and Identity Vault.

The commands below assume a **new local installation**. Existing installations must retain their application and vault encryption keys so previously encrypted records remain readable.

### 1. Install dependencies

```sh
git clone --branch deploy https://github.com/cjustindevs/compassv1.git
cd compassv1
composer install
npm ci
php -r "file_exists('.env') || copy('.env.example', '.env');"
```

### 2. Configure the local environment

Create the PostgreSQL databases and users, then update `.env` to match your local configuration. For example:

```dotenv
APP_NAME=COMPASS
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=compass
DB_USERNAME=compass
DB_PASSWORD=replace-with-local-password

DB_IDENTITY_CONNECTION=pgsql
DB_IDENTITY_HOST=127.0.0.1
DB_IDENTITY_PORT=5432
DB_IDENTITY_DATABASE=compass_identity_vault
DB_IDENTITY_USERNAME=compass_identity_user
DB_IDENTITY_PASSWORD=replace-with-local-vault-password

SESSION_DRIVER=database
CACHE_STORE=file
QUEUE_CONNECTION=sync
BROADCAST_CONNECTION=log
VOICE_CALLS_ENABLED=false
```

The Identity Vault has a dedicated connection and encryption key. It can use a separate PostgreSQL database, as shown above. Deployments that share a database still run the vault's separate migrations for its `idv_*` tables.

Generate the application key and a separate vault key:

```sh
php artisan key:generate
php -r "echo 'base64:'.base64_encode(random_bytes(32)), PHP_EOL;"
```

Save the second command's output as `IDENTITY_VAULT_ENCRYPTION_KEY` in `.env`. Keep environment files, private keys, and database credentials out of Git.

For email verification and staff mail, configure Resend using `RESEND_API_KEY` and an authorized `MAIL_FROM_ADDRESS`. For a local demonstration without sending verification email, `OTP_DEMO_MODE=true` is supported only in local/testing environments. See [email and OTP setup](docs/OTP_HOSTING.md).

### 3. Create the schema and build assets

```sh
php artisan migrate
php artisan migrate --database=identity_vault --path=database/migrations/identity_vault
php artisan storage:link
npm run build
```

For a **fresh local demonstration database**, sample accounts and content can be created with:

```sh
php artisan db:seed
```

The sample accounts are listed in [`DatabaseSeeder.php`](database/seeders/DatabaseSeeder.php). Do not seed an existing installation.

### 4. Run the application

Start the web server:

```sh
php artisan serve --host=127.0.0.1 --port=8000
```

In another terminal, run the scheduler:

```sh
php artisan schedule:work
```

Open **http://127.0.0.1:8000**. The scheduler handles automatic matching, expiry, reminders, and workflow maintenance. When editing frontend assets, run `npm run dev` in another terminal.

The local configuration above uses polling for updates. Follow the voice setup guide to enable Reverb and audio calls.

## Voice calls

Voice calls are off by default. They need Reverb, Metered TURN credentials and HTTPS when deployed. Follow the [voice call setup](docs/VOICE_CALL_SETUP.md), then check the server with `php artisan voice:status`.

- Calls are recorded for supervision. This needs the Seeker's recording consent and the Helper's agreement. A Seeker who declines can use text chat.
- Recordings are encrypted before storage, opened only by the supervising Adviser with a stated purpose, and deleted after the retention period. Calls are not automatically transcribed.

## Deployment

COMPASS runs on Render with Docker, from the **`deploy`** branch, with its database on Neon. The setup is in [`render.yaml`](render.yaml), the [`Dockerfile`](Dockerfile) and [`docker/start.sh`](docker/start.sh).

1. Connect the Render web service to the `deploy` branch with the Docker runtime.
2. Set the application URL, database and vault connections, encryption keys and mail settings in Render Environment.
3. Set `RUN_SCHEDULER=true`. Migrations run when the container starts.

Keep the existing data and encryption keys when updating. Never reset or reseed the online database. Review the Blueprint's demo flags and database settings before connecting an existing database.

## Tests

The tests use an in-memory SQLite database. Do not run them with online database credentials.

```sh
php artisan test --compact
node tests/js/voice-call.test.mjs
```

More JavaScript tests are in [`tests/js`](tests/js).

## Documentation

Setup guides, workflows and validation checklists are in the [documentation index](docs/INDEX.md).
