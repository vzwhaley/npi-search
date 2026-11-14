# NPI Registry Search

A public provider directory built with Laravel and Livewire. Search the CMS NPPES NPI registry, browse up to 1,200 matches, and view provider details without losing your search. All registry API requests originate from the Laravel backend.

## Features

- Search by first name, last name, NPI number, taxonomy description/specialty, city, state, and ZIP code.
- Display up to 50 results per page with Previous and Next controls.
- Browse up to 24 pages (1,200 records) per search.
- Open provider details showing NPI, provider type, status, specialty, addresses, contact information, taxonomies, licenses, and registry dates.
- Return to the same results page and restore keyboard focus to the selected provider.
- Open the full official CMS record in a separate tab.
- Responsive layouts, labeled inputs, keyboard-accessible controls, validation, loading indicators, empty states, and retryable error messages.
- No accounts, saved searches, or authentication flows.

## Technologies

Versions verified on November 12, 2026:

| Technology | Version / purpose |
| --- | --- |
| PHP | 8.3+; Docker uses the PHP 8.3 CLI image |
| Laravel | 13.42.0, locked in `composer.lock`; routing, HTTP client, validation, caching, sessions, migrations |
| Livewire | 4.4.8, locked in `composer.lock`; server-rendered interactive frontend |
| MySQL Community | 26.10.0 Innovation release, pinned in `compose.yaml`; sessions, response caching, rate limits |
| Blade | Laravel's HTML templating engine; escapes provider data by default |
| Alpine.js | Bundled with Livewire; used only for keyboard-focus restoration |
| CSS | Local responsive stylesheet; no external font or CSS CDN |
| Composer | PHP dependency management and reproducible installation |
| Docker Compose | Isolated application and database services with persistent named volumes |
| PHPUnit | 12.5.43; service and Livewire feature tests with synthetic CMS responses |

`composer.json` declares allowed version ranges, while `composer.lock` records the exact versions installed by `composer install`. For example, Laravel's `^13.17` constraint allows versions from 13.17.0 up to, but excluding, 14.0.0; this project's lock file selects **13.42.0**, which is also the verified installed version. Running `composer update` can change the locked versions within those ranges.

MySQL now uses calendar version numbers; 26.10.0 is newer than the 9.x releases. See the [MySQL release notes](https://dev.mysql.com/doc/relnotes/mysql/26.10/en/), [Laravel release documentation](https://laravel.com/framework/docs/13.x/releases), and [Livewire documentation](https://livewire.laravel.com/docs/4.x/installation).

The Laravel scaffold's Vite/Tailwind files are retained but are not used by this application. **Node.js, npm, a Vite server, and an asset build are not required.** The active stylesheet is `public/css/app.css`, and Livewire serves its own JavaScript. Likewise, retained `User` and factory files do not enable account functionality.

## Local setup with Docker (recommended)

Choose the instructions for **Windows**, **macOS**, or **Ubuntu Linux** below. Each installs Docker and starts the same application stack. You only need Git, Docker with the Compose plugin, and a browser on your computer. PHP, Composer, MySQL, and the required PHP extensions are installed inside the image; no Node.js installation or database dump is needed. The registry API requires no account or API key.

Replace `YOUR_GITHUB_REPOSITORY_URL` with this repository's HTTPS or SSH clone URL from GitHub's **Code** menu. Access to a private repository must be granted by its owner. Run commands one at a time and resolve any failure before continuing. The initial build downloads dependencies and can take several minutes.

### Windows — Docker Desktop and PowerShell

1. Install [Git for Windows](https://git-scm.com/install/windows). Alternatively, run `winget install --id Git.Git -e --source winget` in PowerShell.
2. Install or update WSL 2. Open PowerShell **as Administrator**, run the commands below, and restart Windows if prompted. Skip `wsl --install` if WSL is already installed.

   ```powershell
   wsl --install
   wsl --update
   wsl --version
   ```

3. Download Docker Desktop from the [official Windows installation page](https://docs.docker.com/desktop/setup/install/windows-install/), choosing the installer for your processor. Run the installer, enable its WSL 2 backend, and finish any requested restart. Open **Docker Desktop** from Start and wait until the engine is running. Use **Linux containers** for this application.
4. Open a new, ordinary **PowerShell** window so Git and Docker are on `PATH`. Confirm both the Docker client and server respond:

   ```powershell
   git --version
   docker version
   docker compose version
   docker run hello-world
   ```

5. Clone and start the application in that same PowerShell window:

   ```powershell
   git clone YOUR_GITHUB_REPOSITORY_URL npi
   Set-Location npi
   if (-not (Test-Path .env)) { Copy-Item .env.example .env }
   docker compose build

   # Generate a key in Docker, then save it using your own Windows user permissions.
   $NpiAppKey = (docker compose run --no-deps -T app php artisan key:generate --show --no-ansi | Out-String).Trim()
   if ($LASTEXITCODE -ne 0 -or $NpiAppKey -notmatch '^base64:[A-Za-z0-9+/]{43}=$') { throw "Key generation failed; do not continue." }
   $NpiEnvText = (Get-Content -Raw .env) -replace '(?m)^APP_KEY=.*$', "APP_KEY=$NpiAppKey"
   [System.IO.File]::WriteAllText((Join-Path (Get-Location).Path '.env'), $NpiEnvText, [System.Text.UTF8Encoding]::new($false))

   docker compose up -d
   docker compose ps
   docker compose exec app php artisan test
   ```

Open **[http://localhost:8088](http://localhost:8088)**. These are PowerShell commands, not Command Prompt commands. If you choose to work entirely inside a WSL Ubuntu terminal instead, enable that distribution under Docker Desktop's **Settings → Resources → WSL Integration** and use the Ubuntu application-clone commands below; do not install a second Docker Engine inside that distribution when using Docker Desktop integration.

### macOS — Docker Desktop and Terminal

1. Install Git if it is not already available. In **Terminal**, run `xcode-select --install`, complete Apple's Command Line Tools installer, then verify `git --version`. Other options are listed in the [Git macOS installation guide](https://git-scm.com/install/mac).
2. Download Docker Desktop from the [official macOS installation page](https://docs.docker.com/desktop/setup/install/mac-install/). Select **Apple silicon** for an M-series Mac or **Intel** for an Intel Mac. Open the downloaded `.dmg`, drag Docker to Applications, launch Docker, and finish its first-run setup. Wait for the engine to start. The Compose plugin is included.
3. In Terminal (zsh or bash), verify Docker:

   ```bash
   docker version
   docker compose version
   docker run hello-world
   ```

4. Clone and start the application:

   ```bash
   git clone YOUR_GITHUB_REPOSITORY_URL npi
   cd npi
   if [ ! -f .env ]; then cp .env.example .env; fi
   docker compose build

   # Generate the key once and save it with your host user's file permissions.
   NPI_APP_KEY="$(docker compose run --no-deps -T app php artisan key:generate --show --no-ansi)" &&
     sed -i.bak "s|^APP_KEY=.*|APP_KEY=$NPI_APP_KEY|" .env
   unset NPI_APP_KEY

   docker compose up -d
   docker compose ps
   docker compose exec app php artisan test
   ```

Open **[http://localhost:8088](http://localhost:8088)**. Docker selects the image architecture for your Mac; no `platform: linux/amd64` override is required. If Docker reports a denied file mount, allow access to the checkout's directory in Docker Desktop's file-sharing settings.

### Ubuntu Linux — Docker Engine and Terminal

The following installs Docker Engine, Buildx, Compose, and Git using Docker's official apt repository. Use a supported 64-bit Ubuntu release and an x86-64 or ARM64 machine for this application. If Docker already works, skip installation and proceed to verification. If you have another Docker/containerd installation, review the [official Ubuntu installation prerequisites](https://docs.docker.com/engine/install/ubuntu/) before changing packages; do not blindly remove an existing development stack.

In Terminal, on a machine without Docker already configured:

```bash
sudo apt update
sudo apt install -y ca-certificates curl git
sudo install -m 0755 -d /etc/apt/keyrings
sudo curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
sudo chmod a+r /etc/apt/keyrings/docker.asc

# Register Docker's signed apt repository for this Ubuntu release and architecture.
sudo tee /etc/apt/sources.list.d/docker.sources > /dev/null <<EOF
Types: deb
URIs: https://download.docker.com/linux/ubuntu
Suites: $(. /etc/os-release && echo "${UBUNTU_CODENAME:-$VERSION_CODENAME}")
Components: stable
Architectures: $(dpkg --print-architecture)
Signed-By: /etc/apt/keyrings/docker.asc
EOF

sudo apt update
sudo apt install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
sudo systemctl enable --now docker
sudo docker version
sudo docker compose version
sudo docker run hello-world
```

To run Docker without `sudo`, optionally add your user to the Docker group, then **log out completely and log back in**. This group grants root-equivalent Docker access; see [Docker's Linux post-installation guidance](https://docs.docker.com/engine/install/linux-postinstall/).

```bash
sudo groupadd --force docker
sudo usermod -aG docker "$USER"
```

After logging back in, `docker version` must show both client and server. If you do not enable group access, prefix each `docker` command below and elsewhere in this README with `sudo`; keep `git`, `cd`, and `cp` as your regular user.

Clone and start the application:

```bash
git clone YOUR_GITHUB_REPOSITORY_URL npi
cd npi
if [ ! -f .env ]; then cp .env.example .env; fi
docker compose build

# Generate the key once and save it with your host user's file permissions.
NPI_APP_KEY="$(docker compose run --no-deps -T app php artisan key:generate --show --no-ansi)" &&
  sed -i.bak "s|^APP_KEY=.*|APP_KEY=$NPI_APP_KEY|" .env
unset NPI_APP_KEY

docker compose up -d
docker compose ps
docker compose exec app php artisan test
```

Open **[http://localhost:8088](http://localhost:8088)**.

### First-run checks and configuration (all platforms)

- `docker compose ps` should show `mysql` as **healthy** and `app` as **Up**. The app runs migrations automatically after MySQL is ready.
- `docker compose exec app php artisan test` should report **66 passed**. No database seed or account setup is required.
- Visit `http://localhost:8088`, enter a last name such as Jones, and submit Search. Live results require outbound HTTPS access to `npiregistry.cms.hhs.gov`; automated tests do not.
- The key-generation commands write `.env` using your host account, avoiding container bind-mount permissions. On macOS/Ubuntu, `sed` preserves the previous file as `.env.bak`, which is ignored by Git.
- Every developer generates their **own** `APP_KEY` in their local `.env`. Never copy someone else's `.env` or regenerate an existing installation's key as a routine restart step.
- Review `.env` **before first startup** if you need different ports or database credentials. Defaults are a local development configuration, not production credentials.
- Ports **8088** (app) and **3307** (MySQL) must be available. To change them, edit `APP_PORT`/`APP_URL` and `MYSQL_PORT`/`DB_PORT` together. Containers always connect to MySQL internally at `mysql:3306`.
- MySQL and Laravel runtime files persist in the `mysql_data` and `app_storage` named volumes. Database initialization credentials only apply to a new volume; editing `.env` does not change an existing MySQL user's password.
- Run commands from the checkout directory containing `compose.yaml`. No hosts-file entry or local domain setup is required.

### Daily development and restarts (all platforms)

The following Docker commands work in PowerShell, macOS Terminal, and Ubuntu Terminal (use `sudo` on Ubuntu if required):

```text
# Inspect services and startup failures.
docker compose ps
docker compose logs --tail=100 app mysql

# Run tests.
docker compose exec app php artisan test

# Rebuild after source changes; source is copied into the image, not bind-mounted.
docker compose up -d --build app

# Stop without removing containers, files, or volumes.
docker compose stop

# Start existing containers after a stop or computer restart.
docker compose start

# Apply changed .env / Compose settings or create services for the first time.
docker compose up -d
```

On Windows/macOS, start Docker Desktop before starting the app. On Ubuntu, check `sudo systemctl status docker` if the engine is unavailable. The application containers do not currently start automatically after a computer reboot. `docker compose start` uses the existing configuration; use `docker compose up -d` after editing `.env` so changed environment values are applied.

This Compose project is named `npi-registry`. For multiple copies on **one machine**, select different host ports and a different Compose project name, for example `docker compose -p npi-second ...`, on **every** command for the second checkout. Developers on separate machines can use the defaults.

If Linux reports a permission error for Docker's buildx cache, use a writable cache location without changing the global Docker configuration:

```bash
BUILDX_CONFIG=/tmp/npi-buildx docker compose build
```

### What to include when sharing the repository

Include application source, `composer.json`, **`composer.lock`**, `.env.example`, `.gitignore`, `.gitattributes`, `.dockerignore`, `Dockerfile`, `compose.yaml`, `docker/start.sh`, migrations, tests, and this README. Preserve the `.gitignore` placeholder files inside `storage/` and `bootstrap/cache/`. `.gitattributes` ensures Linux-compatible line endings when cloned on Windows.

Do not commit `.env`, private credentials, `vendor/`, `node_modules/`, runtime logs, generated cache files, or database volumes. The repository should contain no dependency on the original developer's machine paths. Share the GitHub clone URL and grant repository access; no separate database export or application credentials are needed.

## Optional setup with host PHP (Docker alternative)

The OS-specific Docker instructions above are the complete recommended path for all three platforms. If you already maintain PHP and Composer locally, the following alternative uses those installations; the shell example is for bash/zsh. In Windows PowerShell, replace `cp -n .env.example .env` with `if (-not (Test-Path .env)) { Copy-Item .env.example .env }`.

Requirements: PHP 8.3 or later, Composer 2, MySQL 26.10.0, and PHP extensions required by Laravel, including PDO MySQL, cURL, mbstring, DOM/XML, fileinfo, OpenSSL, and tokenizer. PDO SQLite is needed for the isolated test database configuration. Docker supplies all necessary extensions for the recommended setup.

```bash
cp -n .env.example .env
composer install
php artisan key:generate

# Optionally use only the project's Docker database.
docker compose up -d mysql

php artisan migrate
php artisan serve --host=127.0.0.1 --port=8088
```

For a separately managed MySQL server, create an empty database and an application user, then set `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` accordingly before migrating. Do not point migrations at an unrelated application's database. When using the bundled database from host PHP, `.env.example` already specifies `127.0.0.1:3307`.

## Configuration

| Variable | Default | Meaning |
| --- | --- | --- |
| `APP_NAME` | `NPI Registry` | Laravel application name |
| `APP_URL` | `http://localhost:8088` | Application base URL |
| `APP_KEY` | Generated locally | Session encryption/signing key; keep private |
| `APP_PORT` | `8088` | Host port used by Docker for Laravel |
| `MYSQL_PORT` | `3307` | Host port used by Docker for MySQL |
| `DB_CONNECTION` | `mysql` | Application database driver |
| `DB_HOST` / `DB_PORT` | `127.0.0.1` / `3307` | Host PHP connection; Compose overrides these to `mysql:3306` |
| `DB_DATABASE` / `DB_USERNAME` | `npi` / `npi` | Isolated application database and user |
| `DB_PASSWORD` | Local example password | Change for any nonlocal environment |
| `MYSQL_ROOT_PASSWORD` | Local example password | Initializes the new Docker database only |
| `SESSION_DRIVER` | `database` | Store anonymous sessions in MySQL |
| `CACHE_STORE` | `database` | Store successful CMS responses and rate-limit counters in MySQL |
| `NPI_CACHE_SECONDS` | `300` | Successful response lifetime; set `0` to bypass persistent caching |
| `QUEUE_CONNECTION` | `sync` | No queue worker is required |

`.env` is ignored by Git and excluded from the Docker build context. The API base URL, version, timeout, and state options are defined in `config/npi.php`. CMS does not require an API key for this public endpoint.

## How requests flow through the application

1. `GET /` resolves to the full-page `App\Livewire\ProviderSearch` component in `routes/web.php`. Laravel's web middleware supplies sessions and CSRF protection. The initial page makes no CMS request.
2. Submitting the form sends a Livewire request to Laravel. The component trims and validates the input. It rejects empty searches, state-only searches, invalid NPIs/ZIPs, and incorrectly placed wildcards.
3. `App\Services\NpiRegistry` allowlists the seven supported filters, sets API version 2.1 and pagination parameters, and makes a backend HTTPS request to CMS. The browser never calls the registry API.
4. Successful responses are cached in MySQL for five minutes by a hash of their normalized parameters. Nested provider fields are type-checked before caching, including fields shown only in details. Missing or null optional fields still use display fallbacks. A versioned cache key bypasses entries created before this validation was added. Failures are not cached. HTTP failures, connection timeouts, malformed responses, and CMS's HTTP-200 `Errors` responses produce a friendly retry message.
5. `App\Data\Provider` maps the API's nested individual/organization records to a stable read model. It chooses the primary taxonomy and practice address, and supplies fallbacks for missing fields. It is deliberately not an Eloquent model: CMS owns provider records, and the app does not maintain a second provider database.
6. The Livewire component renders the resulting Blade view. Only the 50 displayed rows are exposed as current results. Active criteria, records, page number, and selected provider are locked server-owned properties.
7. Selecting a provider fetches its details by NPI on the backend. The detail view replaces the results region while preserving all current search state. Back restores the table and focus without another search.

A full-page Livewire component performs the controller role here. The retained base `app/Http/Controllers/Controller.php` is documented but has no extra endpoints. Laravel automatically resolves the concrete registry service; no manual service-container binding is necessary.

### Pagination and the 1,200-record boundary

CMS allows `limit` up to **200** and `skip` up to **1,000**. Simply requesting `skip=1050` or `1150` would fail, so pagination uses two strategies:

| UI pages | CMS request | Display behavior |
| --- | --- | --- |
| 1–20 | `skip = (page - 1) × 50`, `limit = 51` | Display 50 rows; the extra row determines whether Next is available |
| 21–24 | `skip = 1000`, `limit = 200` | Reuse the same cached response, slicing rows 0–49, 50–99, 100–149, and 150–199 |

Page 24 always disables Next. A full final window displays a notice asking the user to narrow the search. A shorter window ends pagination at the actual last returned record. Invalid page numbers are rejected in the service as well as guarded in the UI. This strategy uses up to 21 uncached API requests to traverse all 24 UI pages, trading a smaller initial response for more requests than six 200-row batches.

CMS returns the count for each response, **not a global total**, so the screen shows the current row range rather than inventing a total match count. Records may change at CMS between requests; this application does not promise snapshot-consistent ordering across a long browsing session.

### Search semantics and errors

- Supplied filters are sent together using CMS's own matching rules.
- First name, last name, city, and taxonomy support a trailing wildcard after at least two characters, such as `Jo*` or `Cardio*`.
- ZIP accepts five digits, nine digits, or ZIP+4 with a hyphen; the backend removes the hyphen.
- NPI must contain exactly ten digits. Assignment validity is determined by the registry, not a locally invented checksum policy.
- State must be combined with another criterion because the registry does not support state-only queries.
- Editing a field does not change existing results until Search is submitted. Result chips show the criteria actually used; paging keeps using those submitted criteria.
- On a failed search or page request, the previous successful results remain available. Retry by submitting Search, clicking Next, or selecting the provider again as appropriate.
- Backend requests have a five-second connection timeout and fifteen-second total timeout. UI actions are limited to 60 per minute per IP, including cached requests.

## Main files

```text
app/
  Data/Provider.php                 Normalizes individual and organization API records
  Exceptions/RegistryException.php Safe upstream failure messages
  Livewire/ProviderSearch.php       Validation, search state, pagination, detail actions
  Services/NpiRegistry.php          Backend HTTP requests, caching, pagination contract
bootstrap/app.php                  Laravel routing and middleware bootstrap
config/npi.php                     CMS endpoint, timeout, cache duration, state choices
config/database.php                MySQL connection settings
routes/web.php                     Public search route
resources/views/layouts/app.blade.php      Shared page shell and Livewire assets
resources/views/livewire/provider-search.blade.php  Search/results/detail UI
public/css/app.css                 Responsive styles and visual states
database/migrations/              Standard sessions/cache/schema migrations
tests/Feature/                    Service and Livewire behavior tests
tests/Fixtures/RegistryRecords.php Synthetic public-provider test records
Dockerfile                         PHP extensions and Composer dependency installation
compose.yaml                       Local application + MySQL 26.10 services
docker/start.sh                   Startup migrations and local web server
```

The standard Laravel users/password-reset and jobs tables remain scaffold infrastructure. No login, registration, password reset, background queue, or sample-data feature is enabled. No seeding is needed to search real providers.

## Tests and verification

```bash
# With host dependencies installed:
php artisan test

# In the running Docker application:
docker compose exec app php artisan test

# Inspect registered routes and compile Blade templates:
php artisan route:list
php artisan view:cache
```

Tests replace CMS with deterministic synthetic responses and prevent unexpected outbound HTTP traffic. Test configuration uses array-backed cache/sessions and an in-memory SQLite connection, never the real MySQL application database. The suite covers input validation, all seven filter mappings, result limits, all 24 pages without overlaps or gaps, cache reuse, partial final pages, API errors, timeouts, organization records, missing fields, detail navigation, retained search criteria, and escaped provider markup.

The fresh-install workflow was verified on Linux Docker Engine using a separate source copy with no installed dependencies or local configuration, a newly generated key, and empty MySQL volumes: migrations completed, the application returned HTTP 200, and all 17 tests passed. Windows PowerShell and macOS instructions have been reviewed, but have not been executed on those operating systems.

The expanded requirements acceptance suite now contains **66 passing tests** (514 assertions), including each requested search field, the 51st result, preservation of page two after viewing details, the UI cap at 1,200 records even when more matches exist, and malformed provider fields with successful retries and preserved results. Live browser checks also verified all seven filters (state combined with another criterion), paging, and return navigation.

Manual acceptance checks:

1. Search for a common last name such as Smith; verify that the first page displays at most 50 records.
2. Use Next and Previous, then edit a filter without submitting; paging should still reflect the submitted criteria shown above the results.
3. Open a provider, review its details, and use Back; the original page and filters should remain.
4. Try a nonexistent NPI or a very narrow search and confirm the empty state.
5. Submit an empty search, state only, or an invalid ZIP and confirm visible validation.
6. Repeat at a narrow browser width and with keyboard navigation.

## Troubleshooting and deployment notes

- **Missing application key:** generate one using the setup command, then run `docker compose up -d` so Compose applies the new environment.
- **Database connection failure:** check `docker compose ps` and MySQL logs. Host PHP connects to port 3307; the app container connects to `mysql:3306`.
- **Port already used:** change `APP_PORT` / `MYSQL_PORT`; update `APP_URL` and host `DB_PORT` consistently, then run `docker compose up -d`.
- **Old code in Docker:** run `docker compose up -d --build app`; the image contains a copy of source rather than a source bind mount.
- **Registry unavailable:** check outbound HTTPS/DNS and retry. The app deliberately does not substitute demonstration records for real search results.
- **MySQL cache or session table missing:** run `php artisan migrate` in the chosen application environment.
- **Changed configuration:** run `docker compose up -d` after changing `.env`; `docker compose restart` and `docker compose start` do not reload container environment variables. If you manually cached Laravel configuration, refresh it with `php artisan config:cache`.

The bundled PHP development server and local example passwords are intended for local development. Production hosting should use a supported PHP application server/reverse proxy with document root `public/`, HTTPS, `APP_DEBUG=false`, private database access, securely managed secrets, and persistent writable `storage` / `bootstrap/cache`. Configure trusted proxies if the application is placed behind a load balancer so IP-based rate limiting identifies clients correctly. No deployment, commits, or pushes are performed by this setup.

Official API references: [NPI Registry API documentation](https://npiregistry.cms.hhs.gov/api-page) and [NPI Registry](https://npiregistry.cms.hhs.gov/).


## Screenshots

![Initial provider search screen](docs/screenshots/npi_01.png)

![Provider search results](docs/screenshots/npi_02.png)

![Search results pagination](docs/screenshots/npi_03.png)

![Provider details and contact information](docs/screenshots/npi_04.png)

![Provider addresses, taxonomies, and licenses](docs/screenshots/npi_05.png)
