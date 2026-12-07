# Deployment plan

**Last updated:** 2026-09-27

## In a nutshell

```bash
# 1. push on main branch then CI builds and publish new image (30-60 s)
git push

# 2. wait for build, otherwise deploy.sh repull previous image : must show a '✓' status
gh run list --workflow=build-image.yml --limit 1

# 3. deploy - always use deploy@
ssh deploy@volunteers.ucesco.org 'cd /opt/volunteers && ./scripts/deploy.sh'

# 4. Upsert an admin user
ssh deploy@volunteers.ucesco.org 'cd /opt/volunteers && docker compose --env-file deploy.env -f compose.yaml -f compose.prod.yaml exec php bin/console app:user:create  --email=me@domain.org --full-name="My Full Name" --admin --password=XXXYYYZZZ'

```

The runbook for getting UCESCO Volunteers onto a server and keeping it there. A
living document, edited in place. What the server itself must provide —
sizing, ports, where in the world it should sit — is in
[`hosting-plan.md`](hosting-plan.md). The decision behind this shape is
[ADR 0010](../adr/0010-build-in-ci-and-deploy-by-image-pull.md).

## 1. The model

CI builds the production image and pushes it to GitHub Container
Registry. The server holds a checkout of this repository **only for the
compose files**, and runs `pull` + `up -d`. No build, no Composer, no
PHP, no Node on the host — just Docker.

```
git push → GitHub Actions → ghcr.io/ronanguilloux/app-php-prod:<sha>
                                        ↓
                          server: docker compose pull && up -d
                                        ↓
                    entrypoint runs migrations, FrankenPHP serves
```

## 2. The one command that must never be wrong

```bash
docker compose -f compose.yaml -f compose.prod.yaml <anything>
```

A bare `docker compose up -d` **silently loads
[`compose.override.yaml`](../../compose.override.yaml)** — Docker Compose
picks it up automatically — and would run the production server in
`APP_ENV=dev`, with Xdebug enabled, worker file-watching on, and a bind
mount over `/app`. It would appear to work.

Guard against typing it wrong by putting this in the deploy user's
`~/.bashrc` on the server:

```bash
alias volunteers='docker compose --env-file /opt/volunteers/deploy.env -f compose.yaml -f compose.prod.yaml'
```

Every command below is written out in full; `volunteers …` is the short form.

The `export COMPOSE="docker compose …"` / `$COMPOSE …` shorthand used
from §5 onward is a **bash** idiom — it depends on word splitting of an
unquoted expansion. The deploy user's shell on the server is bash, so it
is fine there, but it silently fails under zsh (`command not found:
docker compose -p …`), which is what §10's local dry run runs in on
macOS. Use a shell function if in doubt; it behaves the same in both.

## 3. Server bootstrap (once)

Run as root on a fresh VPS meeting the requirements in
[`hosting-plan.md`](hosting-plan.md).

**On a cloud image you do not log in as root.** Gandi's Debian 13 image
(verified on `srv-mikono`, 2026-09-04) admits you as **`debian`** with
passwordless sudo; Ubuntu images use `ubuntu`. Root's own
`authorized_keys` holds your key wrapped in a forced command that prints
*"Please login as the user debian"* and exits. So:

```bash
ssh debian@<server-ip>
sudo -i                            # now root, for everything below
```

**This matters beyond the first login, and it is a trap:** copying
*root's* `authorized_keys` to the `deploy` user — which is what an
earlier version of step 1 below did — copies that forced command with
it, and `deploy` is then locked out with the same message. Take the key
from the admin user's file, which is clean.

```bash
# 1. A non-root user that owns the deployment
adduser --disabled-password --gecos '' deploy
usermod -aG docker deploy          # after Docker is installed, below

# Copy the key from the cloud image's admin user (debian/ubuntu), NOT
# from /root/.ssh — see the trap above.
install -d -m 700 -o deploy -g deploy /home/deploy/.ssh
cp /home/"${SUDO_USER:-debian}"/.ssh/authorized_keys /home/deploy/.ssh/
chown deploy:deploy /home/deploy/.ssh/authorized_keys
chmod 600 /home/deploy/.ssh/authorized_keys

# Verify: this must print your key with NO command="..." prefix.
cat /home/deploy/.ssh/authorized_keys

# 2. SSH: keys only.
#    Do NOT sed /etc/ssh/sshd_config on a modern Debian/Ubuntu image: it
#    begins with `Include /etc/ssh/sshd_config.d/*.conf`, and OpenSSH
#    keeps the FIRST value it obtains for a keyword. A cloud image's
#    50-cloud-init.conf is therefore read before the main file and wins,
#    so the sed appears to work and changes nothing. Use a drop-in that
#    sorts ahead of it, then assert the effective config rather than
#    trusting the edit.
cat > /etc/ssh/sshd_config.d/01-volunteers.conf <<'SSHD'
PasswordAuthentication no
PermitRootLogin prohibit-password
SSHD
sshd -t && systemctl reload ssh
sshd -T | grep -E '^(passwordauthentication|permitrootlogin) '   # must read: no / prohibit-password

# Keep this root session open until a NEW terminal can log in as deploy.
# Everything below assumes you have not locked yourself out.

# 3. Firewall — 443/udp is HTTP/3, 80/tcp is required for ACME.
#    Note what this does NOT do: Docker publishes a container port by
#    writing its own iptables chain, which is consulted before UFW's
#    INPUT rules, so a published port is reachable whether or not UFW
#    allows it. Harmless here — the only published ports are 80 and 443,
#    which are meant to be open — but do not read these rules as if they
#    were gating the container. Anything that must actually be blocked
#    belongs in the provider's own firewall, or must not be published in
#    compose.prod.yaml in the first place.
apt-get install -y ufw            # not present on a minimal Debian image
ufw allow 22/tcp && ufw allow 80/tcp && ufw allow 443/tcp && ufw allow 443/udp
ufw --force enable

# 4. Unattended security updates. dpkg-reconfigure asks a debconf
#    question, which is awkward in a pasted block; this is the same
#    thing written directly.
apt-get install -y unattended-upgrades
cat > /etc/apt/apt.conf.d/20auto-upgrades <<'APT'
APT::Periodic::Update-Package-Lists "1";
APT::Periodic::Unattended-Upgrade "1";
APT

# 5. Docker Engine + Compose plugin, from Docker's own apt repository
#    (the distribution's docker.io package is too old for the Compose v2
#    2.30+ that compose.yaml's long-form `ports:` syntax needs).
apt-get update && apt-get install -y ca-certificates curl
install -m 0755 -d /etc/apt/keyrings
curl -fsSL https://download.docker.com/linux/debian/gpg -o /etc/apt/keyrings/docker.asc
chmod a+r /etc/apt/keyrings/docker.asc
echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] \
https://download.docker.com/linux/debian $(. /etc/os-release && echo "$VERSION_CODENAME") stable" \
  > /etc/apt/sources.list.d/docker.list
apt-get update
apt-get install -y docker-ce docker-ce-cli containerd.io \
                   docker-buildx-plugin docker-compose-plugin
docker compose version             # must be 2.30 or newer

# NOTE ON ORDER: `usermod -aG docker deploy` in step 1 needs the docker
# group, which only exists once this step has run. On a fresh paste,
# run this step before step 1 — or simply re-run the usermod after.

# 6. Docker log rotation — the default json-file driver grows without
#    bound, and this app logs to stderr in production
cat > /etc/docker/daemon.json <<'JSON'
{
  "log-driver": "json-file",
  "log-opts": { "max-size": "10m", "max-file": "5" }
}
JSON
systemctl restart docker

# 7. Swap — required on a 1 GB plan, harmless on a larger one.
#    srv-mikono ships 951 MB usable and no swap at all. FrankenPHP in
#    worker mode with opcache.memory_consumption=256 sits at 300-600 MB
#    (hosting-plan.md §2), which leaves nothing for an image pull or a
#    console command. Without swap those do not run slowly, they get
#    OOM-killed.
fallocate -l 2G /swapfile && chmod 600 /swapfile
mkswap /swapfile && swapon /swapfile
echo '/swapfile none swap sw 0 0' >> /etc/fstab
free -m                            # confirm Swap is no longer 0

# 8. The deployment directory
mkdir -p /opt/volunteers && chown deploy:deploy /opt/volunteers
```

Before moving on, confirm the two things this bootstrap assumes and
[§9](#9-pre-flight-checklist) requires: `uname -m` reports `x86_64`, and
`ss -tulpn` shows nothing but sshd on port 22 — anything already bound to
80 or 443 fights Caddy for them ([`hosting-plan.md`](hosting-plan.md) §1).

Then, as `deploy`:

```bash
git clone https://github.com/ronanguilloux/volunteers.ucesco.org.git /opt/volunteers
cd /opt/volunteers
```

## 4. Configuration and secrets

Create `/opt/volunteers/deploy.env`, readable only by the deploy user. This
is what `--env-file` feeds to Compose for variable substitution; it is
**not** the application's `.env`.

```bash
umask 077
cat > /opt/volunteers/deploy.env <<ENV
SERVER_NAME=vm.example.org
APP_SECRET=$(openssl rand -hex 16)
PASSPORT_ENCRYPTION_KEY=$(openssl rand -base64 32)
DEFAULT_URI=https://vm.example.org
IMAGES_PREFIX=ghcr.io/ronanguilloux/
IMAGE_TAG=latest
ADMIN_EMAIL=you@example.org
ADMIN_FULL_NAME=Your Name
ENV
chmod 600 /opt/volunteers/deploy.env
```

The `ADMIN_*` pair is read by
[`scripts/deploy.sh`](../../scripts/deploy.sh), which creates that
account **only when the database holds no users at all** — a new
machine, a wiped volume, a restore predating the account. It is what
guarantees a fresh deployment is never unreachable. Omit `ADMIN_EMAIL`
and the whole step is skipped.

The password is generated and printed once unless you also set
`ADMIN_PASSWORD`. **Prefer the generated one.** A stored
`ADMIN_PASSWORD` is a plaintext admin password living permanently
beside the app, and it would be re-applied on any future rebuild — so a
password you later changed from inside the app would silently revert.
These values belong here and not in the repository: this one is public,
and a different deployment wants a different administrator.

Two rules that matter:

- **`APP_SECRET` is a runtime variable and must never become a build
  argument.** The image is published publicly on GHCR, and
  `composer dump-env prod` bakes build-time environment into
  `.env.local.php` inside the image. A build-time secret would be world
  readable. Passing it at runtime, as
  [`compose.prod.yaml`](../../compose.prod.yaml) does, keeps it on the
  server; real environment variables take precedence over the dumped
  values.
- **`SERVER_NAME` must be the real domain**, or Caddy never issues a
  certificate (see [`hosting-plan.md`](hosting-plan.md) §3).

Never commit `deploy.env`; it lives only on the server. Keep a copy of
`APP_SECRET` in whatever password manager the project uses — losing it
invalidates every existing session and any signed URL. Keep
`PASSPORT_ENCRYPTION_KEY` there too, and never beside a database copy:
losing it loses every stored passport number, and a backup that carries it
protects nothing
([ADR 0033](../adr/0033-encrypt-passport-numbers-at-rest-with-a-runtime-sodium-key.md)). It is a runtime variable for the same reason as
`APP_SECRET`.

**Compose refuses to start without either one.**
[`compose.prod.yaml`](../../compose.prod.yaml) reads both as
`${VAR:?…}`, so a `deploy.env` missing `APP_SECRET` or
`PASSPORT_ENCRYPTION_KEY` fails at `pull`/`up` with *"required variable …
is missing a value"*. That check exists because a blank key once deployed
"healthy" and returned a 500 on every volunteer screen (`done.md`,
2026-09-27). A `deploy.env` written before ADR 0033 lacks the key. Add it
once, as `deploy`, then deploy as usual:

```bash
cd /opt/volunteers && umask 077
grep -q '^PASSPORT_ENCRYPTION_KEY=.' deploy.env \
  || echo "PASSPORT_ENCRYPTION_KEY=$(openssl rand -base64 32)" >> deploy.env
```

Generate a new key only when no passport number has ever been stored
under an old one. Replacing a key that has been used makes every stored
number unreadable.

**The API's OAuth keys** are required the same way
([ADR 0050](../adr/0050-expose-a-read-only-api-and-mcp-server-to-claude-behind-oauth.md)):
`deploy.env` needs `OAUTH_PRIVATE_KEY`, `OAUTH_PUBLIC_KEY` and
`OAUTH_ENCRYPTION_KEY` **before the first deploy that includes the API**,
or `pull`/`up` stops on the missing variable. Add them once, as `deploy`:

```bash
cd /opt/volunteers && umask 077
grep -q '^OAUTH_PRIVATE_KEY=.' deploy.env || {
  openssl genrsa -out oauth.pem 2048
  echo "OAUTH_PRIVATE_KEY=$(base64 -w0 oauth.pem)" >> deploy.env
  echo "OAUTH_PUBLIC_KEY=$(openssl rsa -in oauth.pem -pubout 2>/dev/null | base64 -w0)" >> deploy.env
  echo "OAUTH_ENCRYPTION_KEY=$(openssl rand -base64 32)" >> deploy.env
  rm oauth.pem
}
```

Unlike the passport key, these can be replaced: every Claude connection
signs in again, and nothing is lost. `DEFAULT_URI` must be the public
address, because discovery builds the MCP URL from it, and a mismatch with
the URL entered in Claude stops sign-in.

**Connecting Claude** takes nothing on the server. A migration seeds the one
OAuth client, a public one with no secret, so any admin connects alone from
**Admin → Connect an AI Agent**, which holds the steps. The server must be reachable
over public HTTPS from Anthropic's `160.79.104.0/21`.

To cut a connection off, the admin clicks **Disconnect** on that page.
Deactivating the account or removing `ROLE_ADMIN` works too, and takes effect
on the next call. `/usage` shows what each account read.

**Expired OAuth rows** keep a staff email until something removes them, and
ADR 0034 rule 6 requires a time limit, so `deploy`'s crontab runs
`app:oauth:prune`. **Never schedule the bundle's
`league:oauth2-server:clear-expired-tokens`:** it cuts the link from a refresh
token to its user, after which Disconnect can't reach that token
([ADR 0050](../adr/0050-expose-a-read-only-api-and-mcp-server-to-claude-behind-oauth.md)).
Install it the same idempotent way as the backup entry in §7:

```bash
crontab -l 2>/dev/null | grep -v -e clear-expired-tokens -e app:oauth:prune -e 'deleting expired OAuth tokens' > /tmp/volunteers.cron
cat >> /tmp/volunteers.cron <<'CRON'
# Daily at 03:15 Africa/Nairobi, deleting expired OAuth tokens (ADR 0034 rule 6)
15 3 * * * cd /opt/volunteers && docker compose --env-file deploy.env -f compose.yaml -f compose.prod.yaml exec -T php bin/console app:oauth:prune
CRON
crontab /tmp/volunteers.cron && rm /tmp/volunteers.cron && crontab -l
```

## 5. First deployment

Do §10 first. The dry run rehearses everything below that does not need a
real server, on the dev machine, for nothing — including the restore
drill in §7, whose volume-name and ownership steps have never been
observed to be correct.

```bash
cd /opt/volunteers
export COMPOSE="docker compose --env-file deploy.env -f compose.yaml -f compose.prod.yaml"

$COMPOSE pull
$COMPOSE up -d --wait          # blocks until the healthcheck passes
$COMPOSE ps                    # STATUS must read "healthy"
$COMPOSE logs php | head -40   # confirm migrations ran, no stack traces
```

The entrypoint applies migrations `--all-or-nothing` on start, so the
database is created and up to date by the time the healthcheck passes.

`scripts/deploy.sh` refuses to run when the `volunteers_db_data` volume
doesn't exist, so a renamed compose project can never start on an empty
database. On a new server, run its first deploy as
`FIRST_DEPLOY=yes ./scripts/deploy.sh`.

Create the Volunteer Manager's account — there is no self-registration
and no password-reset email:

```bash
$COMPOSE exec php bin/console app:user:create \
    --email=vm@example.org --full-name="…" --admin
```

Omit `--password` so the command prompts, rather than leaving the
password in shell history.

Then verify by hand:

- `https://vm.example.org` serves a valid certificate (not self-signed).
- The login page is **styled** — unstyled CSS means the Tailwind build
  step did not run (see §8).
- Log in, create an activity, check it appears in the list and in
  `/reports/volunteers`.
- `curl -sI --http3 https://vm.example.org` returns a response (HTTP/3
  reachable, i.e. 443/udp is genuinely open).

## 6. Routine deployment

Three steps from a code change to it being live, two of them automatic.

**1. Push to `main`.** CI builds and publishes the image
([`build-image.yml`](../../.github/workflows/build-image.yml)) — recent
builds take 30 to 60 seconds. Two tags come out of each push: `latest`,
and `sha-<short commit>` (e.g. `sha-527b12c`). The `sha-` tags are what
you pin or roll back to.

**2. Wait for that build to finish.** This is the one trap in the whole
loop: `deploy.sh` pulls whatever `latest` points at *at that moment*, so
deploying thirty seconds early redeploys the **previous** image, reports
success, and leaves you looking for a change that was never shipped.

```bash
gh run list --workflow=build-image.yml --limit 1
```

**3. Deploy** — one command from the workstation, no session needed:

```bash
ssh deploy@<server> 'cd /opt/volunteers && ./scripts/deploy.sh'
```

Migrations run themselves at container start, and Tailwind is already
built into the image by CI. Nothing else to do.

**`deploy@`, not `debian@`.** `debian` is the Gandi image's login from §3
and it is *only* for host-level administration — `apt`, `cron`, the
timezone, `sudo`. It owns nothing in `/opt/volunteers` and is not in the
`docker` group, so a deploy run as `debian` fails twice over and says so
badly: `git pull` refuses with *"dubious ownership"*, and `docker
compose` is unreachable in a way the `PREVIOUS` lookup swallows, so the
script announces *"Nothing running yet; skipping the pre-deploy
backup"* — a deploy that would skip its own backup. Neither is worth
diagnosing twice, so `deploy.sh` now refuses up front unless the user
running it owns the checkout. Worth a `Host` entry on the workstation
too, so the name alone is enough:

```text
Host volunteers.ucesco.org
    User deploy
```

**One more thing to know while doing it.**

- **If `git pull` fails**, it is `--ff-only`, so something was committed
  on the server. That should never happen — the checkout exists only for
  the compose files and scripts.

That is [`scripts/deploy.sh`](../../scripts/deploy.sh), and it is the
same three commands with two things a human gets wrong:

```bash
git pull                       # compose files only
$COMPOSE pull
$COMPOSE up -d --wait
```

It always passes both compose files and `--env-file` (§2), and it
**takes a backup before pulling** — this section says to back up before
any deploy carrying a migration, and nobody reliably remembers which
deploys those are. It skips the backup only when nothing is running yet.

It does **not** roll back on failure, deliberately: a migration is not
reverted by rolling the image back, so an automatic rollback would
sometimes leave a new schema under old code. On failure it prints the
previous image id, the log command, and the restore-first warning.

**Deliberately not automated further.** Deploying from CI over SSH would
need a GitHub secret that is root-equivalent on the server, and would
make any commit to `main` reach production unattended — on the machine
holding the only copy of the volunteer database. Watchtower-style
auto-pull is the same trade with less visibility. At one maintainer and
one user, a deploy is a decision, not a trigger.

**Base-image security fixes.** CI rebuilds the image every Monday at
03:00 UTC on the newest `dunglas/frankenphp:1-php8.5` and `debian:13-slim`,
even with no commit. That rebuild reaches the server only on the next
deploy, so run `make deploy` after it (`gh run list --workflow
build-image.yml`) when nothing else has shipped that week.

Pin a specific build by setting `IMAGE_TAG` to the commit's short SHA in
`deploy.env` instead of `latest` — worth doing in general, so a deploy is
an explicit act rather than whatever `latest` points at.

**Rollback:** set `IMAGE_TAG` to the previous SHA and repeat. This is
safe for application code, but **a migration is not reverted by rolling
the image back**. If the bad deploy changed the schema, restore the
database from the backup taken before it (§7) and then roll the image
back. Take a backup immediately before any deploy carrying a migration.

## 7. Backups

Run [`scripts/backup-db.sh`](../../scripts/backup-db.sh) from the
deployment directory. By default it passes `--env-file deploy.env` and
both production compose files. The env file is needed even for `exec`,
because Compose checks the required variables (§4) on every command. It snapshots the live database with `VACUUM INTO`
(no downtime), verifies it with `PRAGMA integrity_check`, copies it to
the host, and prunes old local copies.

**Three prerequisites the minimal cloud image does not give you** (all
three found on `srv-mikono`, 2026-09-05). As `debian`:

```bash
# cron is NOT installed on a minimal Debian cloud image.
sudo apt-get install -y cron && sudo systemctl enable --now cron

# The clock is Etc/UTC out of the box, so "02:15" in a crontab is 02:15
# UTC — 05:15 in Kenya. Align the host with the timezone every user and
# the app itself already use (date.timezone is Africa/Nairobi in
# frankenphp/conf.d/10-app.ini), rather than doing the arithmetic in the
# crontab where it will be misread later.
sudo timedatectl set-timezone Africa/Nairobi
```

Then as `deploy`:

```bash
# The backups directory must exist BEFORE the first run: cron opens the
# `>> …/backup.log` redirect itself, and it does so before the script
# that would have created the directory ever starts.
mkdir -p /opt/volunteers/backups
```

Install the entry without opening an editor — `crontab -e` starts `$EDITOR`
and the lines go *inside it*, which is easy to get wrong when pasting.
This form is idempotent, so it is safe to re-run:

```bash
crontab -l 2>/dev/null | grep -v backup-db.sh > /tmp/volunteers.cron
cat >> /tmp/volunteers.cron <<'CRON'
# Daily at 02:15 Africa/Nairobi, keeping the newest 5 locally
15 2 * * * cd /opt/volunteers && COMPOSE_FILES="--env-file deploy.env -f compose.yaml -f compose.prod.yaml" scripts/backup-db.sh /opt/volunteers/backups >> /opt/volunteers/backups/backup.log 2>&1
CRON
crontab /tmp/volunteers.cron && rm /tmp/volunteers.cron && crontab -l
```

`crontab -e -u deploy` is not the command to use here: `-u` is for
choosing *another* user's crontab and needs root. As `deploy`, editing
your own crontab takes no flag.

**Then prove it runs**, rather than waiting until 02:15 to find out — run
the crontab line by hand once and check `backups/` holds a `.db` file
and the log holds no error.

**A local backup is not a backup.** Copy the directory off the machine —
`rclone`/`rsync` to object storage or another host, on the same schedule.
The destination is chosen in
[`backlog/off-site-encrypted-backups.md`](backlog/off-site-encrypted-backups.md):
production goes to a Kenyan provider (ADR 0035), so prefer a
destination in Kenya too. One abroad is a cross-border transfer in its
own right (ADR 0034 rule 3). Use an `rclone` **crypt**
remote with the key held off the server — the destination then holds
ciphertext it cannot read, which is both the right posture for a file
containing every volunteer record and what keeps the destination cheaply
changeable later.

### Restore drill

Run this once before the app carries real data, and again after any
change to the storage setup. It is the only way to know the backups work.

```bash
# 1. Take a backup and note the file
scripts/backup-db.sh ./backups

# 2. Create a marker the backup CANNOT contain — see the note below on
#    why a drill without one proves nothing.
$COMPOSE exec -T php bin/console app:user:create \
    --email=drill@example.invalid --full-name="Drill Marker" \
    --password=drill-throwaway </dev/null

# 3. Stop the app so nothing writes during the swap
$COMPOSE down

# 4. Replace the file, clear the sidecars and fix ownership, in one
#    container. Use the APP's OWN IMAGE: it is already on the machine, so
#    the restore has no network dependency. A restore is exactly when you
#    cannot assume a registry is reachable. `--entrypoint sh` is required
#    — the image entrypoint runs `dbal:run-sql` and fails outside compose.
IMG=$(docker compose --env-file deploy.env -f compose.yaml -f compose.prod.yaml \
        images -q php | head -1)
docker run --rm -v volunteers_db_data:/data -v "$PWD/backups:/backups" \
    --entrypoint sh "$IMG" -c '
        cp /backups/<chosen-backup>.db /data/data_prod.db
        # A clean `down` leaves no sidecars, but a crashed container can
        # leave a journal (or -wal/-shm if WAL is ever enabled), and
        # SQLite would replay it onto the file you just restored.
        rm -f /data/data_prod.db-journal /data/data_prod.db-wal /data/data_prod.db-shm
        # Sessions live on this volume too (ADR 0020). A restored database
        # is a different world from the one those sessions were issued in;
        # drop them and let everyone log in again.
        rm -rf /data/sessions
        chown 33:0 /data/data_prod.db      # 33 = www-data
        ls -l /data/data_prod.db'

# 5. Start
$COMPOSE up -d --wait

# 6. Confirm the marker is GONE, and that migrations were not replayed
$COMPOSE exec -T php php -r '
    $p = new PDO("sqlite:/app/var/data/data_prod.db");
    foreach ($p->query("SELECT email FROM \"user\"") as $r) { echo $r["email"], "\n"; }
' </dev/null
$COMPOSE logs php | grep -i "latest version"
```

**`</dev/null` on every `compose exec -T` is not decoration.** `-T`
attaches stdin, so if you drive these steps from a script piped into
`ssh bash -s`, the console command silently eats the *rest of the
script* as its input and everything after it is skipped — with no error.
That is how the first attempt at this drill failed. Run drills from a
file on the server, or redirect stdin as above.

Check the volume's real name first with `docker volume ls` — Compose
prefixes it with the project directory name.

**A drill only proves anything if something is lost.** Take the backup,
then make a change the backup cannot contain — a second
`app:user:create` is the cheapest — then restore and confirm that change
is *gone*. A restore that leaves the database looking identical has
demonstrated nothing. Confirm too that the entrypoint logs
*"Already at the latest version"* on the restart rather than trying to
replay migrations; the alternative is the `table "user" already exists`
failure recorded in [`done.md`](done.md) for 2026-09-01.

These steps were executed for the first time on 2026-09-03 against the
dry-run stack in §10 and worked as written, apart from the journal step
above, which was missing.

**Re-run on the real server (`srv-mikono`) on 2026-09-05, and it
passed.** One account before, a `drill@example.invalid` marker created
after the backup, `down`, restore, `up -d --wait` healthy — and the
marker **gone**, leaving only the original account. The entrypoint logged
`[OK] Already at the latest version` rather than replaying migrations,
which is the failure recorded in [`done.md`](done.md) for 2026-09-01.
Restored file owned `www-data:root`, 94 208 bytes.

That run is also why step 4 above no longer uses `debian:13-slim`: it was
not on the machine and had to be pulled mid-restore. It worked, but it
put a registry round-trip in the middle of the one procedure that must
work when things are already going badly.

### Seeding a server from a local dataset

Foundry is `require-dev` and absent from the production image
([`hosting-plan.md`](hosting-plan.md) §2), deliberately — the roster
archive cannot reach a public server by accident. So
`foundry:load-fixtures` is not available there, and the way to put a
dataset on a server is to build it locally and ship the file through the
restore path above:

```bash
# On the dev machine
docker compose exec php bin/console foundry:load-fixtures --no-interaction
docker compose exec php bin/console doctrine:migrations:sync-metadata-storage --no-interaction
docker compose exec php bin/console doctrine:migrations:version --add --all --no-interaction   # ← see below
COMPOSE_FILES="-f compose.yaml -f compose.override.yaml" APP_ENV_NAME=dev \
    scripts/backup-db.sh ./seed

# Then scp the file to the server and follow the restore steps above.
```

**The two `doctrine:migrations:*` lines are the whole trick, and without
them the server will not start.** `foundry:load-fixtures` rebuilds the
schema with the schema tool, which drops `doctrine_migration_versions`
entirely. The resulting file has every table but looks completely
un-migrated, so the production entrypoint's
`doctrine:migrations:migrate` tries to replay from the first migration
and dies on `table "user" already exists` — the exact failure recorded
in [`done.md`](done.md) for 2026-09-01, and again on 2026-09-05 when a
dev snapshot was first shipped to `srv-mikono`. Marking every migration
as applied before snapshotting fixes it at source.

**Reset every password afterwards.** The accounts arrive with whatever
passwords the dev database had, and dev passwords are not secrets —
`CLAUDE.md` says so explicitly. Re-run `app:user:create` for each
account, omitting `--password` so it prompts, before the URL goes to
anyone.

## 8. Monitoring and logs

- **Health:** the image ships a `HEALTHCHECK` polling Caddy's metrics
  endpoint; `$COMPOSE ps` shows its state, and `restart: unless-stopped`
  brings the container back after a crash or reboot.
- **External uptime check** against `https://vm.example.org/login` from a
  third-party monitor. The healthcheck only knows the container is alive;
  it cannot tell you the certificate expired or DNS broke.
- **Logs, in two places since
  [ADR 0021](../adr/0021-read-usage-from-an-in-app-usage-screen-over-the-caddy-access-log.md):**
  the *application* logs to `stderr` in production
  (`config/packages/monolog.yaml`, JSON formatted), so
  `$COMPOSE logs -f php` carries its errors, rotated by the Docker daemon
  as configured in §3. The *Caddy access log* no longer goes to stderr —
  `CADDY_SERVER_LOG_OPTIONS` in `compose.yaml` sends it to
  `/app/var/log/access.log` on the `log_data` volume, rolled by Caddy
  itself at 10 MiB × 3. So `$COMPOSE logs -f php` shows no request lines;
  read them at `/usage` in the app, or with
  `$COMPOSE exec php cat /app/var/log/access.log | jq …`.

## 9. Pre-flight checklist

- [ ] **`uname -m` on the fresh server reports `x86_64`.** First command
      after the first SSH, before anything else is installed: the
      published image is amd64-only
      ([`hosting-plan.md`](hosting-plan.md) §2), so an arm64 box cannot
      start the container at all. Cheap to check, expensive to discover
      at `docker compose up`. Gandi in particular does not document its
      architecture anywhere (§5), so the flavour must be confirmed rather
      than assumed.
- [ ] Domain resolves to the server (A, and AAAA if IPv6).
- [ ] 80/tcp, 443/tcp, 443/udp open; nothing else bound to 80/443.
- [ ] Docker Engine and Compose v2 ≥ 2.30 installed; daemon log rotation set.
- [ ] SSH keys only, non-root deploy user, unattended-upgrades on.
- [ ] `deploy.env` present, `chmod 600`, with a real `SERVER_NAME`, a
      freshly generated `APP_SECRET` and a `PASSPORT_ENCRYPTION_KEY`
      saved in the password manager.
- [ ] Deploy commands always pass **both** compose files.
- [ ] `$COMPOSE ps` reports healthy; migrations applied.
- [ ] The VM's account exists and can log in.
- [ ] Login page renders **styled**.
- [ ] Backup cron installed, off-site copy configured, **restore drill
      performed at least once**.
- [ ] External uptime monitor configured.
- [ ] UCESCO's data-protection contact is known, for the §11 breach
      clocks.
- [ ] The §10 local dry run was run first, and this file was corrected
      wherever it turned out to be wrong.

## 10. Rehearsal: a local dry run of the production stack

Everything above had never been executed anywhere when it was written.
This section is how most of it gets exercised before a server is
involved, at no cost — the substitution that replaced the disposable
test box originally planned for the production hostname work.

**It exercises:** the GHCR pull, the entrypoint's migrations against an
empty `db_data` volume, whether a built Tailwind bundle is actually in
the published image, `app:user:create`, and the whole restore drill in
§7 including the two things nobody has verified — the Compose volume
name and the `chown 33:0` step.

**It cannot exercise:** ACME certificate issuance, port 80 reachability
from outside, HTTP/3 on 443/udp, DNS, or the Docker/UFW iptables
interaction. Those need a real server, which is why the first days on
the production box are still run on a throwaway hostname.

**Use a separate Compose project name.** The volumes in
[`compose.yaml`](../../compose.yaml) are declared unqualified, so Compose
prefixes them with the project name, which `compose.yaml` pins to
`volunteers`. Run this without `-p` and the production container attaches to
the **dev** `volunteers_db_data` volume, and the restore drill in §7 then
overwrites the development database. Stop the dev stack first, too, or
ports 80/443 collide.

**Use a function, not `export COMPOSE=`.** §2's and §5's
`export COMPOSE="docker compose …"` then `$COMPOSE pull` is a *bash*
idiom: it relies on word splitting of an unquoted expansion, which **zsh
does not do**, and zsh is the default shell on macOS where this dry run
is run. There it fails with `command not found: docker compose -p …`.
A function behaves the same in both shells:

```bash
docker compose down                     # free 80/443 and avoid confusion

umask 077
cat > deploy.env.dryrun <<ENV
SERVER_NAME=localhost
APP_SECRET=$(openssl rand -hex 16)
PASSPORT_ENCRYPTION_KEY=$(openssl rand -base64 32)
DEFAULT_URI=https://localhost
IMAGES_PREFIX=ghcr.io/ronanguilloux/
IMAGE_TAG=latest
ENV

dryrun() {
    docker compose -p volunteers-dryrun --env-file deploy.env.dryrun \
        -f compose.yaml -f compose.prod.yaml "$@"
}

# On an arm64 host (any Apple-silicon Mac), the published image is
# amd64-only — hosting-plan.md §2 — so ask for it explicitly and let
# Docker Desktop emulate. It runs correctly; it is only slower, and
# nothing this dry run checks is timing-sensitive.
export DOCKER_DEFAULT_PLATFORM=linux/amd64

dryrun pull                    # proves the GHCR package is public
dryrun up -d --wait
dryrun ps                      # STATUS must read "healthy"
dryrun logs php | head -40     # migrations ran, no stack traces
dryrun exec php bin/console app:user:create \
    --email=dryrun@example.org --full-name="Dry Run" --admin
```

Then, at `https://localhost` (Caddy serves its own internal certificate
here — the browser warning is expected, and is *not* the §5 check for a
real one):

- The login page renders **styled**. Unstyled means the image was built
  without `tailwind:build`. Check the stylesheet actually *resolves*,
  not merely that the `<link>` is in the HTML — a missing bundle still
  emits the tag:
  `curl -sk https://localhost/login | grep -o '/assets/styles/[^"]*'`,
  then fetch that path and expect a couple of dozen KB, not a 404.
- Log in, create an activity, see it in the list and in `/reports/volunteers`.

**Logging in cannot be scripted with `curl`.** This app uses stateless
CSRF ([`config/packages/csrf.yaml`](../../config/packages/csrf.yaml):
`stateless_token_ids` for `submit`, `authenticate`, `logout`), so the
login form ships the literal placeholder `value="csrf-token"` and a
Stimulus controller replaces it in the browser. Posting the form without
a browser gives 400, and each attempt spends one of the five that
`login_throttling` allows per 15 minutes. The production image has no
Panther or Chromium either — both are `require-dev`. What does work is
driving the dry-run stack from the *dev* image as a sibling container on
its network, reaching it by service name over plain HTTP (`compose.yaml`
gives Caddy a `php:80` site for exactly this):

```bash
docker run --rm --network volunteers-dryrun_default \
    -v "$PWD":/app -w /app --entrypoint php app-php-dev \
    scripts/panther-screenshot.php --base-url=http://php \
    --login --email=dryrun@example.org --password=<the-one-you-set> \
    --path=/reports/volunteers --wait-selector='header' --out=dryrun-reports.png
```

The bind mount puts the screenshot straight on the host under
`var/screenshots/`, no `docker compose cp` needed.

Now run the §7 restore drill against this stack, substituting
`volunteers-dryrun_db_data` for the volume name. That is the point of the
exercise. A restore is only proved if something is *lost*: back up, then
make a change (a second `app:user:create` is enough), then restore and
confirm the change is gone. Then tear it down completely:

```bash
dryrun down -v                 # -v: drop the dry-run volumes
rm deploy.env.dryrun
```

**Correct this file wherever the drill proved it wrong.** That is the
only output of the exercise worth keeping.

### Result of the first run, 2026-09-03

Run on an arm64 macOS host against `ghcr.io/ronanguilloux/app-php-prod:latest`
(CI build of 2026-09-02). **The runbook was substantially correct.**
Confirmed working, none of it previously observed: the GHCR pull is
anonymous, so the package is genuinely public; seven migrations applied
to an empty `db_data` volume and the container reported healthy on first
boot; the image really does contain a built Tailwind bundle (~27 KB of
CSS, served 200); `app:user:create` works in the production image; the
`-p` guard kept the dev `volunteers_db_data` volume untouched; and the whole
§7 restore drill — volume name, `chown 33:0`, restart — worked exactly as
written, with the post-backup user correctly absent afterwards and the
entrypoint reporting *"Already at the latest version"* rather than
replaying migration 1 onto live tables. Four things it corrected are
written into §7 and this section above: the zsh word-splitting failure,
the arm64 platform flag, the impossibility of a `curl` login and the
sibling-container workaround, and the stale-journal step in §7.

## 11. Personal-data breach

What to do when volunteer data may have reached someone it shouldn't.
The rules are
[ADR 0034](../adr/0034-comply-with-kenyas-data-protection-act-2019.md)
rule 9; this section is the procedure. Not legal advice.

**Every clock starts when someone becomes aware of the breach**, not when
it is confirmed or understood. Write that date and time down first.

### What counts

A breach under s.43(1) is personal data accessed or acquired by an
unauthorised person, with a real risk of harm. For UCESCO Volunteers, that means:

- a lost or stolen laptop or phone holding a CSV/`.xlsx` export
  (ADR 0029), or a copy of the database;
- a leaked backup: a `backups/*.db` file from the server, or the
  off-site copy together with its `rclone` crypt key (§7);
- unexpected sign-ins on `/usage` → Sign-ins (ADR 0028): an admin
  account used from an unknown IP, at an odd hour, or after a run of
  failures;
- a compromised server, or a leaked `deploy` SSH key.

If you're unsure, treat it as a breach: the notices can be phased
(s.43(7)), and a late notice needs a stated reason (s.43(2)).

### Contain

As `deploy`, in `/opt/volunteers`, with `$COMPOSE` set as in §5:

1. **Rotate `APP_SECRET`.** Put a fresh `openssl rand -hex 16` into
   `deploy.env`, then save it in the password manager.
2. **Sign everyone out.** Sessions are files on the database volume
   (ADR 0020), so they survive a new secret. Delete them:

   ```bash
   $COMPOSE exec php sh -c 'rm -f /app/var/data/sessions/sess_*'
   ./scripts/deploy.sh    # restarts the container with the new APP_SECRET
   ```

3. **Reset passwords** of every account, admins first, with
   `app:user:create` (it upserts; see "In a nutshell").
4. **Read `login_attempt`** to see who got in, and from where. `/usage` →
   Sign-ins shows 90 days. For raw rows:

   ```bash
   $COMPOSE exec php bin/console dbal:run-sql \
     "SELECT occurred_at, identifier, succeeded, ip FROM login_attempt ORDER BY occurred_at DESC LIMIT 200"
   ```

5. **`PASSPORT_ENCRYPTION_KEY`: don't just replace it.** No rotation
   command exists (ADR 0033), and a new key makes every stored passport
   number unreadable (§4).
   - The database leaked but the key didn't: the numbers are ciphertext.
     Keep the key.
   - The key leaked: write the command that decrypts under `v1:` and
     re-encrypts under `v2:`. That is an incident task. Until it has run,
     treat passport numbers as exposed.
6. **Compromised server:** snapshot the disk for later analysis before
   touching anything else. Then rebuild from §3 onto a fresh VM, with new
   SSH keys and new secrets, and restore the last backup taken before the
   intrusion (§7 restore drill).
7. **Lost device or leaked file:** revoke what it could open (passwords,
   SSH keys, the off-site storage credentials), and note exactly which
   export or backup it held and from what date. That tells you whose data
   is affected.

### Notify

UCESCO is the data controller and gives the legal notices. The
maintainer (and the Kenyan hosting provider) are processors and tell UCESCO.

| Who | Tells | By | Section |
| --- | --- | --- | --- |
| Maintainer, or the hosting provider | UCESCO's data-protection contact | Without delay; **48 h** after becoming aware, where practicable | s.43(3) |
| UCESCO | The Data Commissioner (ODPC, odpc.go.ke) | Without delay; **72 h** after becoming aware. Later means giving the reasons for the delay | s.43(1)(a), s.43(2) |
| UCESCO | Each affected volunteer, **in writing** | Within a reasonably practicable period | s.43(1)(b) |

- **Volunteers may not need the notice** if the affected data was
  protected by safeguards such as encryption (s.43(6)). The off-site
  backup copy is encrypted (§7), and so are passport numbers (ADR 0033),
  as long as their keys did not leak too. Everything else in the database
  is plaintext.
- **Notices may be phased** (s.43(7)): send what you know inside the
  clock, and send the rest as it becomes known.
- **The contact point** is UCESCO's data-protection contact, named in
  [`backlog/dpa-governance-for-ucesco.md`](backlog/dpa-governance-for-ucesco.md)
  once UCESCO appoints one. Their details stay out of this public repo.

**Notification template.** It covers s.43(5)(a)–(e). Use the same text
for the Commissioner and, reworded plainly, for volunteers.

```text
Subject: Personal data breach notification - UCESCO (UCESCO Volunteers volunteer records)

Date/time UCESCO became aware: <YYYY-MM-DD HH:MM EAT>
Date/time of the breach, if known: <…>
[If sent after 72 hours: reason for the delay (s.43(2)): <…>]

(a) Nature of the breach: <what happened, e.g. a laptop holding a
    volunteers export was stolen>. Categories of data: <names, contact
    details, dates of birth, passport numbers (encrypted), emergency
    contacts, …>. Approximate number of people affected: <n>.
(b) Measures taken or intended: <containment steps and dates, e.g.
    passwords reset, secrets rotated, server rebuilt>.
(c) What you can do to limit possible harm: <e.g. be wary of messages
    claiming to come from UCESCO; report suspicious contact to …>.
(d) Identity of the unauthorised person, where known: <name or "unknown">.
(e) Contact for more information: <UCESCO data-protection contact,
    email, phone>.

This notification may be updated as more information becomes available
(s.43(7)).
```

### Record

UCESCO keeps a record of every breach, notified or not: the facts, the
effects and the remedial action taken (s.43(8)). It lives in **UCESCO's
own private storage**. It never goes in this public repo, and never in a
`*.local.md` file, which exists only on the maintainer's laptop.

One entry per breach:

- when it happened, when someone became aware, and who found it;
- what data, whose, and how many people;
- how it happened and what the unauthorised person could do with it;
- each containment step, with its date;
- each notice sent (to whom, when, and a copy), and the reason for any
  lateness, or for skipping the volunteer notice under s.43(6);
- what changed afterwards to stop it recurring.
