# 17. Host production on a GandiCloud VPS in France until it moves to Kenya

Date: 2026-12-07

## Status

Accepted

## Context

UCESCO needs the app in daily use now, with its real volunteer data. The
target is a server in Kenya, from a provider that commits in writing to
the Data Protection Act 2019, under an account UCESCO holds
([ADR 0035](0035-host-production-on-a-compute-engine-e2-small-in-johannesburg.md)).
That server does not exist yet: the provider is not chosen and UCESCO has
not opened the account.

`srv-mikono` (GandiCloud VPS, Paris) is already proven with the production
image. Let's Encrypt issuance works, so port 80 is reachable. HTTP/3
negotiates, so UDP 443 is not filtered. The image runs as `linux/amd64`.
The box has 1 vCPU and 2 GB. It sits in the maintainer's personal Gandi
account.

UCESCO controls DNS for `ucesco.org`, so the app can be served on
UCESCO's own subdomain, `volunteers.ucesco.org`, whichever box answers.

The box is in France, so any personal data on it has left Kenya
([ADR 0034](0034-comply-with-kenyas-data-protection-act-2019.md) rule 3).
The real volunteer data is on it, the legacy import UCESCO's top
management directed on 2026-10-17 included, and that data contains
sensitive personal data: emergency contacts naming family, and gender.

## Decision

**Production runs on `srv-mikono`, a GandiCloud VPS in France, at
`volunteers.ucesco.org`, until production runs in Kenya under ADR 0035.
Then the box and every copy of its data are destroyed.**

- It runs the production image with the
  [ADR 0010](0010-build-in-ci-and-deploy-by-image-pull.md) deploy path.
  `SERVER_NAME` and `DEFAULT_URI` in the server's `deploy.env` name
  `volunteers.ucesco.org`, which UCESCO's A and AAAA records point at the
  box. Caddy holds a Let's Encrypt certificate for it.
- **It holds the real volunteer data, so it is a transfer out of Kenya
  for as long as it runs** (ADR 0034 rule 3). That makes the move to Kenya
  a compliance step, not a convenience: every day production stays here,
  the s.48 and s.49(1) duties below apply.
- **There is no separate UAT or acceptance environment.** A change is
  checked locally and on CI, then deployed to production. Do not stand up
  a second box beside this one: it would be a second copy of the data
  abroad.
- **Moving production to Kenya ends this box.** Once production runs
  there, these are destroyed:
  - the VPS itself;
  - its Docker volumes;
  - its local backups;
  - any off-site copy of them;
  - the DNS records pointing at it: `volunteers.ucesco.org` is repointed
    to the Kenyan server, and any other name for the box is deleted.

  The work is tracked in [`decommission-uat-on-gandi.md`](../project/backlog/decommission-uat-on-gandi.md).
- The admin login is `debian`, as
  [`deployment-plan.md`](../project/deployment-plan.md) §3 describes. A
  deploy runs as `deploy`.

## Consequences

- **Positive:**
  - UCESCO uses the app with its real data now, instead of waiting for a
    Kenyan provider and an account only UCESCO can open.
  - The domain is UCESCO's. The move to Kenya changes two DNS records
    UCESCO already controls, and volunteers keep the same address.
  - The box was already proven with the production image, and the move
    reuses the same image and deploy path.
- **Negative / trade-offs:**
  - **The production server is a transfer out of Kenya while it runs
    here.** UCESCO must be able to prove appropriate safeguards to the
    Data Commissioner (s.48), and hold each volunteer's consent before
    their sensitive personal data, emergency contacts and gender among
    it, is processed abroad (s.49(1)). The Data Commissioner may ask for
    that proof and may prohibit, suspend or condition the transfer
    (s.49(2), (3)). This ADR does not claim the safeguards or consents are
    in place; that paperwork is UCESCO's, tracked in
    [`dpa-governance-for-ucesco.md`](../project/backlog/dpa-governance-for-ucesco.md).
  - **The VPS is in the maintainer's personal Gandi account.** The chain
    is UCESCO → maintainer → Gandi: UCESCO has no contract with the host,
    breach notices reach it second-hand, and the box would leave with the
    maintainer. ADR 0035 removes that chain; until then it stands.
  - Without an acceptance environment, a deploy is the first time a
    change meets the real data on a real server. `scripts/deploy.sh`
    takes a backup first, and the restore drill in `deployment-plan.md`
    §7 is the way back.
- **Reversibility:** moderate. The box can be rebuilt anywhere with a
  `docker compose pull`, a copy of the SQLite file and the two DNS
  records, and moving it is exactly what ADR 0035 asks for. Only the
  personal data already held in France cannot be taken back; destroying
  every copy is what ends that exposure.

## Alternatives considered

### 1. Wait for the Kenyan host before going live

**Rejected.** UCESCO needed the app in use now. The Kenyan provider is
not chosen and the account is UCESCO's to open, so waiting would have
left the Volunteer Manager on the legacy workbook for an open-ended time.

### 2. Keep the Gandi box after production moves to Kenya

**Rejected.** It would keep a copy of the real volunteer data in France,
a transfer with no end date, and a second bill in the maintainer's
account. Destroying it removes both.
