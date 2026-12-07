---
title: Move production from Gandi to Kenya, then destroy every copy of the data in France
created: 2026-10-04
source: ronan
status: blocked
size: S
priority: next
labels: [ops, security]
epic: production-readiness
---

## Why

Production runs on the GandiCloud VPS in France (`srv-mikono`) only until
the Kenyan host is up
([ADR 0017](../../adr/0017-host-production-on-gandicloud-vps-in-france.md)).
It holds the real volunteer data, so every day it runs is a transfer out
of Kenya. **Blocked on** a Kenyan box serving the app on a throwaway name
([`choose-kenyan-production-host`](choose-kenyan-production-host.md)).

## Done when

- **The move:** a fresh backup from Gandi is restored on the Kenyan box
  ([`../deployment-plan.md`](../deployment-plan.md) §7), its `deploy.env`
  carries the same `PASSPORT_ENCRYPTION_KEY` and `SERVER_NAME` /
  `DEFAULT_URI` = `volunteers.ucesco.org`, and UCESCO re-points the A and
  AAAA records. The Kenyan box has a valid certificate on that name.
- Every copy of the Gandi database is destroyed, not just the live one:
  - the `db_data` volume;
  - the local backups written by `backup-db.sh`;
  - any off-site copy of it, and the crypt key that went with it;
  - any copy on a maintainer's machine taken before the move.
- The VPS is deleted in the Gandi console, with its disks and snapshots.
- The `deploy.mikono.guilloux.org` DNS record is removed, if still there.
- `server.local.md` says the box is gone, with the date.
- A dated entry in [`../done.md`](../done.md) lists what was destroyed.
  ADR 0017 is deleted or rewritten, via `adr-scribe`.

## Notes & links

- The filename still says UAT: the box was UAT until 2026-12-07.
- Whether a UAT comes back afterwards (on the Kenyan provider, or
  nowhere) is a separate question. Don't let it hold this card up.
