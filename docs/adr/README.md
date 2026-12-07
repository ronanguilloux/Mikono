# Architecture Decision Records

Each ADR states one decision **currently in force**: its context, the
choice, its consequences, and what was rejected.

ADRs are living documents. When a decision changes, rewrite its ADR in
place and bump its `Date:`; when a decision is abandoned, delete the file;
when two ADRs turn out to describe one decision, merge them. The history of
how a decision evolved lives in `git log -p docs/adr/`, not in the ADR.

What does **not** belong in an ADR:

- **How we got here** — session narrative, discarded first attempts, "this
  ADR first claimed…". That goes in [`done.md`](../project/done.md) or
  [`docs/brainstorm/`](../brainstorm/).
- **Transient status** — "outstanding as of", "not yet done". That is a
  card in [`docs/project/backlog/`](../project/backlog/).
- **Implementation inventories** — file lists, migration names, which
  templates were touched. The code and git hold those.

## Format

`NNNN-kebab-case-title.md` — four-digit zero-padded number, lowercase
title. Numbers are never reused; the file name is the stable id even when
the title is rewritten.

Standard sections:

- **Status** — Proposed / Accepted
- **Context** — the forces that make this decision necessary
- **Decision** — the choice
- **Consequences** — positive, negative/trade-offs, reversibility
- **Alternatives considered** — what was rejected and why

Start from [`template.md`](template.md). See
[`adr-scribe`](../../.claude/agents/adr-scribe.md) for the agent that
drafts and maintains these.

## Index

| # | Title | Status |
| --- | --- | --- |
| [0001](0001-use-adr-and-agents-for-decision-capture.md) | Capture decisions as living ADRs and brainstorm files, backed by two subagents | Accepted |
| [0002](0002-stage-symfony-php-skills-in-agents-skills.md) | Keep portable Symfony/PHP Agent Skills in `.agents/skills/` | Accepted |
| [0003](0003-adopt-docker-frankenphp-symfony-sqlite-tailwind-for-volunteer-manager.md) | Docker+FrankenPHP, Symfony 8.1, SQLite, and Tailwind+Symfony UX | Accepted |
| [0004](0004-adopt-phpunit-phpat-infection-panther-for-volunteer-manager-tests.md) | PHPUnit, PHPat, scoped Infection, and a route walk plus a monkey horde to exercise the app | Accepted |
| [0005](0005-adopt-phpstan-php-cs-fixer-rector-composer-audit.md) | PHPStan, PHP-CS-Fixer, Rector and composer audit, run by hook and CI | Accepted |
| [0006](0006-adopt-ucesco-theme-for-brand-identity.md) | "ucesco-theme": brand identity taken from ucesco.org | Accepted |
| [0007](0007-adopt-panther-for-adhoc-visual-verification.md) | Symfony Panther for every real-browser task, not playwright-php | Accepted |
| [0008](0008-add-other-activity-duration-with-free-text-companion-field.md) | An `Other` `ActivityDuration` case with a free-text companion field | Accepted |
| [0009](0009-adopt-knppaginatorbundle-for-list-pagination.md) | KnpPaginatorBundle for list pagination across every index view | Accepted |
| [0010](0010-build-in-ci-and-deploy-by-image-pull.md) | Build the production image in CI and deploy by pulling it | Accepted |
| [0011](0011-resolve-list-sorting-in-listpaginator-rather-than-knp-sortable.md) | Resolve list sorting in `ListPaginator`, not with Knp's sortable support | Accepted |
| [0012](0012-seed-fixtures-from-the-real-whatsapp-roster-archive.md) | Seed fixtures from UCESCO's real rosters and program listing, never from generated data | Accepted |
| [0013](0013-record-every-escort-on-an-activity.md) | Record every escort on an activity, not just one | Accepted |
| [0014](0014-make-a-volunteers-last-name-optional.md) | Make a volunteer's last name optional | Accepted |
| [0016](0016-admit-nodejs-as-a-test-dependency-not-as-application-code.md) | Node.js as a test dependency and ancillary tool, never as application code | Accepted |
| [0017](0017-host-production-on-gandicloud-vps-in-france.md) | Host production on a GandiCloud VPS in France until it moves to Kenya | Accepted |
| [0020](0020-keep-sessions-on-the-database-volume-in-files.md) | Keep sessions on the database volume, in files | Accepted |
| [0021](0021-read-usage-from-an-in-app-usage-screen-over-the-caddy-access-log.md) | Usage from the Caddy access log, read in an in-app `/usage` screen | Accepted |
| [0022](0022-split-next-steps-into-backlog-cards-and-a-thin-index.md) | Open work as per-item backlog cards behind a thin ordered index | Accepted |
| [0023](0023-degrade-malformed-query-input-to-a-default.md) | Treat malformed query input as a regular error | Accepted |
| [0024](0024-treat-dates-as-calendar-days-in-nairobi-time.md) | Treat dates as calendar days in Nairobi time | Accepted |
| [0025](0025-model-ucesco-branches-as-a-standalone-reference-entity-seeded-by-migration.md) | Model UCESCO branches as a standalone reference entity seeded by migration | Accepted |
| [0026](0026-attach-volunteers-to-branches-through-dated-stays-and-derive-active-from-them.md) | Attach volunteers to branches through dated stays and derive their status from them | Accepted |
| [0027](0027-tie-projects-to-a-branch-and-require-an-activitys-project-to-share-its-stays-branch.md) | Tie projects to a branch and require an activity's project to share its stay's branch | Accepted |
| [0028](0028-record-login-attempts-with-identifier-and-ip-for-90-days-admin-only.md) | Record login attempts, with identifier and IP, for 90 days, admin-only | Accepted |
| [0029](0029-export-every-list-view-to-csv-or-xlsx-with-openspout-open-to-all-signed-in-staff.md) | Export every list view to CSV or XLSX with OpenSpout, open to all signed-in staff | Accepted |
| [0030](0030-insert-programs-between-projects-and-activities.md) | Insert programs between projects and activities | Accepted |
| [0031](0031-show-production-errors-on-an-in-app-admin-screen-over-a-rotating-json-error-log.md) | Show production errors on an in-app admin screen over a rotating JSON error log | Proposed |
| [0032](0032-store-volunteer-profile-fields-as-optional-and-photos-as-re-encoded-jpeg-blobs-in-sqlite.md) | Store volunteer profile fields as optional and photos as re-encoded JPEG blobs in SQLite | Accepted |
| [0033](0033-encrypt-passport-numbers-at-rest-with-a-runtime-sodium-key.md) | Encrypt passport numbers at rest with a runtime sodium key | Accepted |
| [0034](0034-comply-with-kenyas-data-protection-act-2019.md) | Comply with Kenya's Data Protection Act 2019 across every personal-data field, store and processor | Proposed |
| [0035](0035-host-production-on-a-compute-engine-e2-small-in-johannesburg.md) | Host production in Kenya, with a provider that commits in writing to the Data Protection Act 2019 | Proposed |
| [0036](0036-manage-skills-as-a-seeded-list-shared-by-volunteers-and-programs.md) | Manage skills as a seeded list shared by volunteers and programs | Proposed |
| [0037](0037-record-a-volunteers-gender-for-accommodation-pairing.md) | Record a volunteer's gender for accommodation pairing | Proposed |
| [0038](0038-record-achievements-on-a-volunteers-stay.md) | Record achievements on a volunteer's stay | Proposed |
| [0039](0039-export-the-whole-database-as-an-admin-only-zip-of-per-table-csvs.md) | Export the whole database as an admin-only zip of per-table CSVs | Proposed |
| [0040](0040-keep-the-readers-scroll-position-when-a-control-re-renders-the-same-page.md) | Keep the reader's scroll position when a control re-renders the same page | Accepted |
| [0041](0041-record-where-each-volunteer-came-from-as-a-seeded-list-of-recruitment-sources.md) | Record where each volunteer came from as a seeded list of recruitment sources | Proposed |
| [0042](0042-match-available-volunteers-to-programs-by-skills-or-past-activity-type-at-their-branch.md) | Match available volunteers to programs by skills or past activity type at their branch | Proposed |
| [0043](0043-record-who-added-and-last-edited-volunteers-stays-achievements-activities-projects-and-programs.md) | Record who added and last edited volunteers, stays, achievements, activities, projects and programs | Proposed |
| [0044](0044-allow-syncing-production-database-to-local-development.md) | Allow syncing the production database to local development environments using a dedicated script | Proposed |
| [0045](0045-adopt-a-makefile-as-the-unified-entry-point-for-developer-commands.md) | Adopt a Makefile as the unified entry point for developer commands | Accepted |
| [0046](0046-link-each-volunteer-to-their-google-drive-folder.md) | Link each volunteer to their Google Drive folder | Proposed |
| [0047](0047-count-achievements-with-an-optional-indicator-and-quantity.md) | Count achievements with an optional indicator and quantity | Accepted |
| [0048](0048-draw-charts-as-server-rendered-html-and-css-from-twig-components.md) | Draw charts as server-rendered HTML and CSS from Twig components, with two client-side exceptions | Accepted |
| [0049](0049-record-branch-capacity-and-program-volunteers-needed-as-optional-targets.md) | Record branch capacity and program volunteers needed as optional targets | Accepted |
| [0050](0050-expose-a-read-only-api-and-mcp-server-to-claude-behind-oauth.md) | Expose a read-only API and MCP server to Claude behind OAuth, admin only | Proposed |
| [0051](0051-connect-chatgpt-through-a-seeded-public-oauth-client.md) | Connect ChatGPT through a seeded public OAuth client | Proposed |
| [0052](0052-let-volunteers-register-and-update-their-own-profile-through-a-separate-portal-firewall.md) | Let volunteers register and update their own profile through a separate portal firewall | Accepted |
| [0053](0053-serve-the-staff-screens-under-admin-and-the-volunteer-portal-at-the-root.md) | Serve the staff screens under `/admin` and the volunteer portal at the root | Accepted |
| [0054](0054-store-phone-numbers-in-international-format-from-a-country-code-and-a-number.md) | Store phone numbers in international format from a country code and a number | Accepted |

Missing numbers were merged on 2026-09-13: 0015 into
[0012](0012-seed-fixtures-from-the-real-whatsapp-roster-archive.md), 0018
into [0021](0021-read-usage-from-an-in-app-usage-screen-over-the-caddy-access-log.md),
0019 into [0007](0007-adopt-panther-for-adhoc-visual-verification.md).
