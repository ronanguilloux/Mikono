---
title: Remove production's old mikono volumes and container
created: 2026-12-07
source: ronan
status: deferred
size: XS
priority: next
labels: [ops]
---

## Why

On 2026-12-07 the compose project was renamed from `mikono` to
`volunteers` (`done.md`). Production's data was copied into the new
`volunteers_*` volumes, and the old `mikono_*` volumes and the stopped
`mikono-php-1` container were kept as the rollback. Left there, they
hold a second, stale copy of the personal data forever.

## Done when

- The live app has run on `volunteers_db_data` for a week with no
  problem, and a backup taken from it restores.
- As `deploy`: `docker rm mikono-php-1`, then
  `docker volume rm mikono_db_data mikono_log_data mikono_caddy_data mikono_caddy_config`.
  Check `docker ps` shows `volunteers-php-1` healthy **before** typing it.
- The local dev machine does the same (`mikono-php-1` and the four
  `mikono_*` volumes).

## Trigger

A week of production on the new volumes: 2026-12-14 at the earliest.
