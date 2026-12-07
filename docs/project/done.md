# Done

Append-only, growing log of completed work that isn't itself an
architectural decision (those live in [`docs/adr/`](../adr/) instead —
see that folder's README for the rule). Newest entries first. Add a
dated entry here whenever an item in
[`next-steps.md`](next-steps.md) is completed and isn't ADR-worthy.

## 2026-12-07 — Dropped the name Mikono

The app is now "UCESCO Volunteers" on screen, and `volunteers` everywhere
technical: the compose project (pinned with `name:` in `compose.yaml`,
since the checkout folder had been renamed and Compose lost the stack),
its volumes, `/opt/volunteers`, backup and export filenames, and
`McpTools`. The MCP server announces itself as `ucesco-volunteers`.
Docker can't rename a volume, so each was copied and checked file by file,
on the dev machine and on production, with the old `mikono_*` volumes kept
as the rollback ([card](backlog/remove-old-mikono-volumes.md)).
`deploy.sh` now refuses to start when the project's `db_data` volume is
missing, so a renamed project can never come up on an empty database.
Left alone: this log and `docs/brainstorm/` (history), the server's
hostname `srv-mikono`, and the old `mikono.guilloux.org` names in
`hosting-plan.md`. The GitHub repository was renamed to
`ronanguilloux/volunteers.ucesco.org` the same day; the production image
is named after the owner, not the repository, so deploys were unaffected.

## 2026-12-07 — Retired `deploy.mikono.guilloux.org`

Dropped from `SERVER_NAME` in the server's `deploy.env` and redeployed:
the old name now fails the TLS handshake. `make deploy`,
`scripts/sync-prod-db.sh` and the runbook SSH to
`deploy@volunteers.ucesco.org` instead, which follows production when
UCESCO re-points the name to Kenya. The two `deploy.mikono` records at
Gandi LiveDNS go with it.

## 2026-12-07 — Production answers at volunteers.ucesco.org

UCESCO pointed `volunteers.ucesco.org` (A and AAAA) at the Gandi box;
`SERVER_NAME` and `DEFAULT_URI` were switched in `deploy.env`, and Caddy
got a Let's Encrypt certificate over HTTP-01 on IPv4 and IPv6. The Gandi
box is now production until the move to Kenya:
[ADR 0017](../adr/0017-host-production-on-gandicloud-vps-in-france.md).
AI connections registered against the old `DEFAULT_URI` are reconnected
once from Admin → Connect an AI Agent.

## 2026-12-07 — Admin → Architecture page for the next maintainer

`/admin/datamap/architecture`, listed under "Data map" in the Admin menu,
does for developers what the Data map does for admins: a clickable
infrastructure map (commit → CI → GHCR → server, the container, its volumes,
cron, backups) and a software map (Caddy → kernel → the four firewalls →
controllers → services → SQLite), then the environments, secrets, release and
rollback, diagnosis, the traps and the quality gate. Static and hand-written;
the two pages now share `templates/datamap/_page_styles.html.twig`.

## 2026-11-22 — "⚙ Manage" links on every form that picks from a Settings list

Ronan validated the achievement-form pilot (entry below), so every other
field that picks from a Settings list now carries the link too:

- Activities, batch and edit: program, activity type, escorts.
- Volunteers: skills, sources.
- Projects: branch.
- Programs: project, activity types, skills, beneficiary groups.
- Stays: branch.

The branch form has none, because no field on it picks from another list.
Program's beneficiary-groups help no longer says "Manage the list under
Settings → Beneficiary groups": the link does that now.

Two cases the pilot hadn't covered were checked in Chrome through Panther,
on `/activities/new`:

- **The activity-type list.** It is narrowed to the chosen program, but a
  refresh brings back the server's unfiltered list. The refresh now also
  dispatches `manage-link:refreshed`, and the program select's
  `program-types` filter listens for it on `window`, so the list stays
  narrowed to the program after a refresh.
- **Checkbox groups (escorts).** A refresh brought back the missing escort
  and kept the one that was ticked.

`tests/Functional/ManageLinkTest` walks the new and edit pages and asserts
the exact set of links on each. That includes none on the branch form, and
that every link's row names a field the page really has.

## 2026-11-21 — "⚙ Manage" link beside the achievement form's Project and Indicator

The sentence above the achievement form pointing at Settings → Indicators
(entry below) is gone. In its place, the Project and Indicator label lines
each carry a small grey gear and the word "Manage", aligned right, linking
to `/projects` and `/indicators`. The word is visible because a phone has no
hover tooltip. The full name ("Manage indicators (opens in a new tab)") is in
the tooltip and the screen-reader text. Making the label itself the link
was rejected: a label reads as plain text, and clicking one normally focuses
its field.

The link opens a new tab, so nothing typed is lost. That tab's additions
would otherwise never reach the form's dropdown, so once the link has been
clicked, every return to the form tab re-fetches the page in the background
and swaps in the field's fresh options, keeping what's selected. The
request carries `X-Sec-Purpose: prefetch`, so `/usage` skips it like
Turbo's hover prefetches. Checked in Chrome through Panther: a removed
option came back, and the typed title and chosen project stayed.

A form type opts a field in with `manage_route` (`ManageLinkTypeExtension`),
and the theme's `form_row` does the rest. The other forms followed the next
day (entry above).

## 2026-11-21 — Starter list of 19 impact indicators in production

ADR 0047 left the indicator list for the VM to build, and UCESCO hadn't
named one. A starter list of 19 was drawn from ucesco.org's programs and
the app's projects, programs and activity types, then loaded into
production with a single `INSERT OR IGNORE` through `bin/console
dbal:run-sql`. That is data entry, not seeding: no migration and no fixture,
as the ADR requires. The list is a proposal for the VM to confirm. No
achievement counts any of them yet, so renaming or deleting one is free.
The list and the counting rules the VM needs (one achievement per event on
the lead volunteer's stay; totals are attendances, not unique people) are in
[brainstorm 18](../brainstorm/18-impact-indicator-shortlist.md).
The achievement add and edit pages now link to Settings → Indicators above
the form, and `/reports/achievements` has a Manage indicators link beside
Impact by month, which stays visible once the chart has data.
On the server, a `docker compose` command needs `--env-file deploy.env`
besides the two compose files, as `scripts/deploy.sh` passes it: without it
compose stops at interpolation, before touching the container.

## 2026-11-21 — PHP 8.5.13 for the November security release

PHP's 2026-11-19 release fixed about 17 CVEs, two of them use-after-free bugs
found only in 8.5. The dev container was still on 8.5.10. The Dockerfile
needed no change: `dunglas/frankenphp:1-php8.5` is a floating tag and already
pointed at 8.5.13 (FrankenPHP 1.14.0, Caddy 2.11.9). A cached image only picks
that up with `docker compose build --pull php`, so the tag alone never patches
a running image. CI builds on a fresh runner and resolves the tag on every run,
so the production image gets the new PHP on its next `build-image.yml` run,
started by a push to main or by hand. Full suite green on 8.5.13 (631 tests).

## 2026-11-21 — Achievements report says what it lists and who is missing

VM question: "when I click on achievements, it's only one volunteer
appearing?" The page lists achievements, not volunteers, and only one
volunteer had any yet. `/reports/achievements` now says so, counts
achievements and volunteers across the whole list, explains how to add one
(Volunteers → a stay's + Achievement) in a fold-out, and lists the
volunteers here now whose current stay has no achievement, each with a
+ Achievement link: the page's to-do list, like the "no skills" lists on
`/matches`.

Answering the same question showed that the empty chart's Settings →
Indicators link landed on Sources: `IndicatorController` had kept the
`source/` templates since it was copied, so every button there (Add,
export, Cancel) led to Sources and no indicator could be added from the UI.
It now renders `indicator/`, and tests check the heading and links.

## 2026-11-21 — Adding a volunteer goes straight on to their stay

VM feedback: after saving a new volunteer she landed back on the list and
had to find them, open them and click Edit to add their branch. Saving now
opens `/volunteers/{id}/stays/new`, where the branch and dates go; its
Cancel leads to the volunteer's page, for a stay not yet known. Branch
fields inside the volunteer form were not chosen: a second write path for
stays would have to repeat `StayController::fits()`.

The Symfony 8.1 components went to their latest patches (8.1.11 for the
affected ones) for 18 advisories, which were failing the audit in
`composer quality`; `composer.lock` only.

## 2026-11-01 — Home's project lists shortened, Projects Overview report added

The home page now shows "Recently visited projects" above "Projects
needing volunteers", ten rows each, both linking to the new
`/reports/projects`. That report covers active projects: tiles, projects
visited per month, places to fill, volunteer days per project and quiet
projects per branch, above a sortable, exportable table.

## 2026-10-31 — ChatGPT connect page follows the real flow

Rewrote the `/connect-ai/chatgpt` steps after connecting a Free account
for real: the Add menu, Advanced OAuth settings staying greyed out until
the URL is read, the expected DCR and CIMD notes, the panel opening beside
the form, and the Connect Mikono click that can close without opening
Mikono (retry from the plugin's page, don't re-add the server).

## 2026-10-31 — Read-only API and MCP server

Decision and detail in
[ADR 0050](../adr/0050-expose-a-read-only-api-and-mcp-server-to-claude-behind-oauth.md).
`symfony/mime` went to 8.1.10 for CVE-2026-45070, which was failing the
audit in `composer quality`.

## 2026-10-19 — Home reminds the VM of a stay about to end

The home page's Reminders card now lists each stay ending soon, from two
working days before its last day through that day ("👋 Margarita's stay
at Nairobi (HQ) ends Thursday 22 Oct — time to prepare a personal
thank-you."), linked to the stay page so its outcome is at hand while
writing. Working days are Monday to Friday; Kenyan public holidays are
not counted yet (`DepartureReminderFinder::workingDaysBefore()`). A stay
continued straight into another, a branch move, is no departure and is
left out.

## 2026-10-19 — The stay page shows what the volunteer did there

`/stays/{id}` now has three tiles (activities logged, days logged out of
the stay's length, achievements), "Where the days went" (a pie per
program and per activity type, and a waffle per program), and the
volunteer page's Impact and Activity history cards, all limited to the
stay. Planned activities count too, so a stay about to end already shows
its outcome (groundwork for the coming end-of-stay notification). Every
activity counts as one day whatever its duration: the VM counts days
given, not hours. The volunteer page's figures moved into
`VolunteerImpactCalculator` so both pages count alike. The chart forms
were chosen from eight rendered side by side; the pies are ADR 0048's
second client-side exception
([ADR 0048](../adr/0048-draw-charts-as-server-rendered-html-and-css-from-twig-components.md)).

## 2026-10-18 — Production disk full: deploys now prune old images

`make deploy` failed in its pre-deploy backup: `VACUUM INTO` hit
SQLITE_FULL. The 25G root disk was at 100%, 18.9GB of it from 43 GHCR
images left behind by earlier deploys. Fixed by hand with
`docker image prune -af`. `scripts/deploy.sh` now runs the same prune
after every healthy start. Rollback still works because it re-pulls the
previous SHA by tag.

## 2026-10-18 — Search the volunteer filter on /activities

After the legacy import, the Volunteer filter held hundreds of names, and
a native select only finds them by first letters. A Stimulus controller
(`searchable_select_controller.js`) now hides the select behind a search
box that suggests from a `<datalist>`, so any part of a name works. It
sets the hidden select and fires its `change`, so auto-submit and the
"no empty `?volunteer=`" rule are unchanged; with JavaScript off the
plain select stays. Other selects can opt in with
`data-controller="searchable-select"`. If the browser's suggestions fall
short, symfony/ux-autocomplete is the next step.

## 2026-10-18 — Reports → Volunteers' Origins

`/reports/origins`: volunteers per country of residence, as a world map
and a bar chart with each country's share, plus an export. Decision and
the map's one-exception status:
[ADR 0048](../adr/0048-draw-charts-as-server-rendered-html-and-css-from-twig-components.md).

## 2026-10-18 — The WhatsApp rosters (Aug → Oct 2026) are in production

The VM's evening roster posts in the volunteers' WhatsApp group, from
the app's own "Export chat" file, are now activities. Source choice,
parser shapes, matching rules and the owner's decisions:
[brainstorm 16](../brainstorm/16-whatsapp-roster-import.md); the upload
rules: [ADR 0044](../adr/0044-allow-syncing-production-database-to-local-development.md).

- **Result:** 46 roster posts, 240 lines covering 04/08 → 15/10/2026.
  220 activities created, 11 already logged by the VM (skipped), 2 had
  their blank escort filled, 2 travel days skipped. Production went from
  73 to 293 activities.
- **Clashes:** 5 lines differed from an activity already logged — one on
  04/08, four on 13–15/10. The owner chose the roster: each activity was
  changed in place, its notes keeping what it was ("Changed to the
  WhatsApp roster posted …, was …").
- **Created beyond activities, each approved row by row:** 12 projects
  and 13 programs (an Orientation program at Office (Mombasa) among
  them), 2 escorts, 2 volunteers known only by a first name. No branch,
  no activity type.
- **Stays:** 3 created, 2 extended by a day or two, 3 moved from Nairobi
  to Mombasa where the rosters placed them, 1 split around a Samburu
  trip. Two duplicate pairs of volunteers were merged as the same person,
  one pair's two overlapping stays becoming one.
- **How:** a one-off `app:import:whatsapp-rosters` command, never
  committed: one transaction per run, rolled back on `--analyse`, with
  the app's own activity and stay checks, a report and a decisions file
  the owner approved. Run on a fresh production copy, which every table
  fingerprint showed unchanged in production at swap time, then swapped
  in through the restore drill. The live file was checked against the
  verified copy afterwards.
- **Not imported:** July 2026. The exporting account joined the group
  on 03/08, and WhatsApp gives no earlier history. Nor were days with no
  roster post filled in (01–07/10, 09–11/10).
- **Open with the VM:** the inferred stays, sites and mappings —
  [her questions card](backlog/roster-archive-open-questions.md).
- The export, the working files and the rollback copy were deleted the
  same day, at the owner's request.

## 2026-10-18 — A volunteer's edit form is laid out like their page

`/volunteers/{id}/edit` and `/volunteers/new` now use the show page's cards:
📌 At a glance, 🪪 Profile, 📋 Background and 📝 Notes, in the same order,
in two columns. The edit page also has the show page's header (photo or
initials, name, status). `FormShell` takes an optional `sections` list
(key, emoji, title, field names). The grouping is in
`templates/volunteer/_form.html.twig`. Text areas and checkbox lists span
both columns. A field no section lists still renders below the cards. Each
card's Edit link on the show page opens the matching card
(`/edit#profile`). Save sits in a sticky bar, and saving or cancelling an
edit returns to the volunteer's page instead of the list. Notes and Legacy
record open six rows tall. The other `FormShell` screens are unchanged.

## 2026-10-17 — A volunteer's Instagram links to their profile

On `/volunteers/{id}`, the Background card's Instagram value links to
`https://www.instagram.com/<handle>/` when it names exactly one account:
a bare handle, `@handle` or a profile URL (`Volunteer::getInstagramHandle()`).
Anything else stays the text on file (two handles, a name, an email). The
edit form keeps it free text. Before this, every legacy value was checked
against Instagram: 145 of 178 resolve, 18 look like handles but are gone
(renamed, deleted or mistyped) and still link, for the VM to correct by
hand, and 9 are ambiguous and stay text. Migration `Version20261017200000`
nulls the 5 non-answers ("Yes", "I'm not on social media") and strips an
"Instagram name:" prefix. It matches on values, never ids or handles.

The generic "Social media link" field is gone (`Version20261017212439`
drops `volunteer.social_media_url`). Of the 28 values on file, 27 repeated
the dedicated Instagram, Facebook or LinkedIn field word for word. The
remaining one, a GitHub link on its owner's own record, is re-entered by
hand after the deploy. ADR 0032 now says
social accounts live only in their dedicated fields.

## 2026-10-17 — The "By period" tab opens on a chart

With the legacy import, `/reports/volunteers?tab=month` runs to 40-odd
months over two pages. A `ColumnChart` of "Volunteers present" now sits
above the table (`templates/report/_period_chart.html.twig`, also on the
print panel). It covers the whole history up to the current period:
later months are bookings, which the table tags Planned and a column
can't. It follows the branch and step selects. By month, only January
carries a label, its year, because 40-odd month names don't fit a phone. Only
"present" is drawn: arrivals and engaged stay in the table, and three
series with no axis would not read. Days stacked by branch, the
[dataviz card](backlog/dataviz-first-charts.md)'s proposal 1, is still
open.

## 2026-10-17 — Programs have a page of their own

`/programs/{id}`, the twin of the branch and project pages: period pill,
project and branch links, totals (activities, volunteers engaged, total
days, last activity), the facts (booked from today against volunteers
needed, activity types, skills, beneficiary groups, roles, reach), a
volunteers-per-month chart, a by-activity-type table, then two lists —
volunteers who worked on it and its activities — each paginated and sorted
on its own (`volunteers*` / `activities*` params). The volunteers list is
`ActivitySummaryCalculator::summarizeByVolunteer($program)` through
`sortArray()`/`paginateArray()`, as on `/reports/volunteers`. Program names
now open this page from the program index, the project page, every
activity row (`ActivityController::linkedRow()`) and `/users/{id}`;
`/matches` keeps its "tick them" links on the edit form. No achievements
section: achievements belong to a stay and a project, not a program.

## 2026-10-17 — The legacy volunteer workbook is in production

UCESCO top management asked for the whole pre-Mikono Google Sheet
("VOLUNTEER INTRODUCTION FORM (Responses)") in production, with every
personal-data value it holds. Plan, decisions and data profile:
[brainstorm 15](../brainstorm/15-legacy-workbook-import.md); the upload
rules: [ADR 0044](../adr/0044-allow-syncing-production-database-to-local-development.md).

- **Result:** 415 volunteers added (251 with dated stays, 163 with no dates
  in any tab, 1 known only from the ACK tab), 11 existing ones filled,
  252 stays and 54 ACK Clinic activities. Production went from 13 to 428
  volunteers, 13 to 265 stays, 19 to 73 activities.
- **Production won:** no value already in production was overwritten
  (blanks filled only, overlapping legacy stays skipped); users, projects,
  programs and every reference list stayed byte-identical.
- **Schema:** fifteen optional `Volunteer` columns for the intro form's
  other answers, plus `legacyRecord`, which keeps verbatim every value with
  no typed home (roster lines, partial dates of birth); shown in a
  Background card on the profile.
- **How:** a one-off `app:import:legacy-workbook` command (OpenSpout over
  the `.xlsx`, Doctrine entities and the Validator), reviewed through
  `mapping.yaml`, `people.csv` and `ack.csv`, run on a local production
  copy, replayed in full from the pristine copy, then swapped in with the
  restore drill after a per-table fingerprint proved production unchanged
  since the sync. The command, `src/Import/` and their test were deleted
  once it landed; they are in git at `687725d`.
- **Data traps found:** Sheets had read day-first dates month-first (the ACK
  tab, some DIRECT rows), proved by weekdays and row order before swapping;
  the 2024/2025 rosters are grouped by country, with each country's name
  typed in the NAME column (26 rows skipped); most social-account answers
  were "NA"/"N/A"/"-" (stored blank); same-name form re-submissions under
  two emails were merged.
- **Found, not fixed:** two `volunteer_skill` rows still point at deleted
  volunteer #2 (SQLite runs without foreign keys), and two pairs of
  production volunteers share an email.
- The rollback copy and the uploaded file were deleted from the server the
  same day, at the owner's request; the workbook and review files were
  removed from the maintainer's machine. ODPC review of the imported data:
  [its card](backlog/odpc-compliance-review-of-imported-data.md).

## 2026-10-13 — /activities links each volunteer to their page

The Volunteer cell, in the desktop table and the mobile card, links to
`/volunteers/{id}` through DataTable's `links` map. It's the only linked
column for now: programs, escorts and activity types have no detail page,
and the project page (2026-10-11, below) isn't linked here yet — add
`project` to the row's `links` to do so. The export keeps the plain name.

## 2026-10-11 — The layout is 1280px wide, not 1024px

`base.html.twig`'s header and `<main>` go from `max-w-5xl` to `max-w-7xl`.
At 1024px `/programs`' eight columns plus Matches · Edit · Delete scrolled
sideways even on a 1440px laptop with empty margins either side; now they fit
from 1280px. Every wide list gains the same room. Forms keep their own
`max-w-lg` (`FormShell`), so they don't stretch.

## 2026-10-11 — A page per project

`/projects/{id}` (`ProjectController::show()`) is the branch page's twin: the
branch, ownership and description; distinct volunteers per month over the
last 12 months, planned activities included; then its programs (with
volunteers booked and an activity count linking to `/activities?program=`),
its activities and its achievements. The month chart gave
`ActivityRepository::findVolunteerDates()` an optional project. Every
read-only link to a project now lands here instead of its edit form: the
project index, the dashboard's anniversaries and "Projects needing
volunteers", the branch page, `/reports/volunteers?tab=project` and the user
timeline.

## 2026-10-11 — A page per branch, linked from the home screen's charts

`/branches/{id}` (`BranchController::show()`) gathers one branch: its zones
and focus, volunteers present per month, the home screen's 12-week
occupancy chart, then who is on site or arriving, its projects with their
last activity, and its activities.

Every list on both pages is a `DataTable` paginated and sorted like an
index, each on its own: a prefix keeps their URL params apart, as on
`/usage` (`?activitiesPage=2`, `?programsSort=name`), now that
`ListPaginator::paginateQuery()` and `applySort()` take one too. They reuse
their index's `COLUMNS`, `SORT_MAP` and `cells()`, made public for it, less
the columns the page makes redundant. They don't export: each links to its
filtered index, which does. `DataTable`'s sort links now carry the route's
own params, which a list on a show page needs for its `{id}`. Each section
links to the list or report already filtered by that branch. It adds no
query of its own: the month chart is `PeriodTotalsCalculator`'s "present"
column with the future months cut, and the occupancy chart is a shared
partial (`branch/_occupancy_chart.html.twig`) so the two screens' summaries
can't drift. `ColumnChart` gained an optional `href` for the title, and
each home-screen chart now links to its branch's page, as does every name on
the branch index.

## 2026-10-11 — "Projects needing volunteers" lists never-visited projects at once

A project with no activity used to count its quiet days from `createdAt`,
which is when it was entered in the app, not its real age. So every
project loaded on 2026-09-28 with nothing logged stayed hidden while the
dashboard said "Every active project has been visited in the last 30
days". `QuietProjectFinder` now lists a never-visited project from day one,
as critical and ahead of the quiet ones, with a "Never visited" badge.
A future-dated activity still counts as a visit.

## 2026-10-11 — Dashboard reminders: daily arrivals by branch, birthdays 0–3 days

Arrival reminders now show every day for the week before a stay starts,
not only at 7, 3 and 1 days. Every stay start counts: the continuation
skip is gone, so a volunteer moving branch the next day is reminded as an
arrival at the new branch. The dashboard groups them by branch, then by
days away ("Arriving in 4 days at Mombasa"). Birthday reminders shrink to
the day itself and the three days before; the week-ahead one is gone.

## 2026-10-04 — Activity forms warn before booking a volunteer twice on one day

Both activity forms (`/activities/new` and edit) come back with a 422
listing any volunteer who already has an activity that day, and save only
once "Log anyway" is ticked — a warning, never a block, since a morning and
an afternoon session is a real day. The box carries the ids of the
activities it warned about, so a changed date or volunteer list warns
afresh (`ActivityController::unconfirmedSameDay()`). On `/matches`, see
ADR 0042: a Booked column, and Assign opens on the first free day.

## 2026-10-04 — /matches groups its "what to tick" lists

Programs with no recommended skills are grouped by branch, then project;
available volunteers with no skills by present now and upcoming. Every
program link there opens the edit form at `#skills`.

## 2026-10-04 — A page per user, with who added and last edited what

See ADR 0043. `/users/{id}` lists the account's sign-ins, logged
activities and the records it added or last edited.

## 2026-10-04 — /matches lists what to tick for more matches

See ADR 0042, "What to tick for more matches".

## 2026-10-04 — Local backups keep the newest 5

`scripts/backup-db.sh` now keeps the newest 5 `.db` files in its
destination (`KEEP_COUNT`, default 5), not 30 days (`KEEP_DAYS` is gone).
The daily cron and the pre-deploy backup share `backups/`, so the rule
covers both: about 5 days of local history. Files are picked by the UTC
stamp in their name, and the prune only runs after a verified copy. The
installed crontab's `KEEP_DAYS=30` is now ignored; re-run the §7 install
snippet in `deployment-plan.md` to tidy it. The DPIA draft says the same.

## 2026-10-04 — Data map brought up to date

`/datamap` gains a Source box, chip and ADR 0041 row. The volunteer's
four-way status replaces "active" (ADR 0026), Matches is the single
`/matches` page on skills or past activity types (ADR 0042), and gender is
noted as carried by the admin database export (ADR 0037). The page is
hand-written, so a model change has to reach it by hand.

## 2026-10-04 — A stay page for its achievements

`/stays/{id}` shows a stay with its achievements (add, edit, delete), and
every achievement save returns there; see ADR 0038.

## 2026-10-03 — Reports becomes a menu of reports

More reports are coming, so the nav's Reports link is now a dropdown group
built from the same `menu_groups` loop as Settings. It lists
**on Volunteers**: the former `/reports`, now `/reports/volunteers`, titled
"Volunteering Report", route `report_volunteers`, template
`report/volunteers.html.twig`. It also lists **on Achievements**: the list and
its export moved to `/reports/achievements` and `…/export.{format}`. Their
route names are unchanged, and edit and delete stay at `/achievements/{id}/…`
(ADR 0038). A new report is one more item in that group.

There is no landing page: we decided against one. Instead, the bare
`/reports` is a permanent (301) redirect to the home screen, set in `config/routes.yaml`
(`reports_redirect`). `RouteSmokeTest` asserts that redirect rather than a
2xx.

## 2026-10-03 — Volunteer totals by month or by year

The "By period" tab, `/reports?tab=month`, asked for by Edna to follow the
trend and compare months. `?step=month|year` (default `month`) picks one row
per Nairobi calendar month or year, newest first, from the first stay's
period to the last stay's, always including the current one. Three totals,
each counting a volunteer once per period:

- **Volunteers present**: a stay overlaps the period. It starts in it, ends
  in it, spans it, or both starts and ends in it.
- **New arrivals**: a stay starts in the period.
- **Volunteers engaged**: an activity is dated in the period, planned ones
  included as on every tab.

Each total has a change column against the period before. By month, a second
one compares with the same month a year before; by year, that would repeat
the first, so it's left out. A change is `—` when that period falls before
the first listed one, so the first rows don't show a jump from nothing. A
period after the current one is tagged `Planned`.

`?branch=<id>` narrows all three totals to stays at that branch, an activity
going by its stay (ADR 0026), so moving branch counts as an arrival at the new
one. Malformed `step` or `branch` input falls back to the default (ADR 0023).

`App\Report\PeriodTotalsCalculator` shares no code with
`ActivitySummaryCalculator`. It reads stays and a scalar list of activity
dates, never the hydrated activities the other tabs walk. In the same change,
the By source tab dropped its "Volunteers present" column. It keeps
"Volunteers engaged", the label every other tab uses, since it tracks the
recruitment pipeline rather than headcounts (ADR 0041).

## 2026-10-03 — Count volunteers and their work per recruitment source, by year

`/reports?tab=source`. See
[ADR 0041](../adr/0041-record-where-each-volunteer-came-from-as-a-seeded-list-of-recruitment-sources.md).

## 2026-10-03 — Record where each volunteer came from

See
[ADR 0041](../adr/0041-record-where-each-volunteer-came-from-as-a-seeded-list-of-recruitment-sources.md).

## 2026-10-03 — /usage's In-page actions table sorts and pages

Same treatment as Sign-ins: its own `events`-prefixed sort and page params
(`eventsSort`, `eventsPage`, …) through `ListPaginator`'s `$prefix`, so it
never disturbs the other two tables, and a new date range resets it to
page 1. Sorting by "In-page action" follows the label on screen.

## 2026-10-03 — Sorting, paging and filtering keep the reader's place

See
[ADR 0040](../adr/0040-keep-the-readers-scroll-position-when-a-control-re-renders-the-same-page.md).

## 2026-09-28 — Whole-database zip export

Admin → Export database. See
[ADR 0039](../adr/0039-export-the-whole-database-as-an-admin-only-zip-of-per-table-csvs.md).

## 2026-09-28 — Filter programs by every column

`/programs` gains one filter per column: a name search (`?q=`), project,
branch, dates (`?period=current|upcoming|ended`, where an undated bound is
open, so "Always on" is current), activity type, recommended skill and
beneficiary group. They combine, reach the export through
`listQueryBuilder()`, and use `MEMBER OF` for the collections so no row is
duplicated under the paginator. Malformed values fall back to no filter
(ADR 0023). Same form shape as `/volunteers`.

## 2026-09-28 — Admin menu split out of Settings

The top bar's Settings dropdown had grown to hold two kinds of things: the
reference lists that activities and volunteers point at (Branches, Projects,
Programs, Activity Types, Skills, Beneficiary Groups, Escorts) and the
admin-only tools (Users, Usage, Data map). The admin tools now have their own
**Admin** dropdown after Settings, shown only to `ROLE_ADMIN`. The mobile menu
gets a matching section. Each dropdown is a `dropdown` Stimulus controller;
opening one closes the other. ADR 0031's future Errors screen goes under Admin.

## 2026-09-28 — Filter volunteers by status and branch

`/volunteers` gains `?status=active|inactive` and `?branch=<id>` selects
beside the search and skill filter. They combine with the existing filters
and reach the export through `listQueryBuilder()`. Both are read from stays
(ADR 0026), so nothing is stored. With both set to active, the *same* stay
must cover today at that branch: someone active at Nairobi (HQ) after an
old Mombasa stay is not an active Mombasa volunteer. Branch alone means any
stay there, past or future. Malformed values fall back to no filter
(ADR 0023). This covers the "branch and volunteer status" part of UCESCO's
recap. Interests, being free text, get no filter.

## 2026-09-28 — UAT database replaced by the local dev database

Deployed 282d686 to `deploy.mikono.guilloux.org`, then swapped
`data_prod.db` for a `VACUUM INTO` snapshot of the local `data_dev.db`,
following the restore drill in `deployment-plan.md` §7. The online fixture
data was fake and disposable. Both databases were at the same migration, so
the entrypoint reported "Already at the latest version". Sessions were
dropped. No passport numbers were stored, so the dev and prod keys being
different doesn't matter. The previous UAT database is kept on the server as
`backups/mikono-prod-20260928T210418Z.db`.

## 2026-09-28 — Achievement anniversary reminders on the dashboard

The Reminders panel also lists every achievement whose `achievedOn` falls on
today's or tomorrow's month and day, one or more whole years ago (29
February → 28 February in a non-leap year), as one sentence naming the
volunteer (linked), the achievement, the project (linked to its edit page,
there being no project page) and the stay's branch
(`AnniversaryReminderFinder`). The lead-in and cheer depend on the count —
one year, 2–4 years, 5+ — never chosen at random, so the panel is stable on
reload. No phone or email shortcut: the volunteer's page has them.

## 2026-09-28 — Achievements on a volunteer's stay

Recorded in [ADR 0038](../adr/0038-record-achievements-on-a-volunteers-stay.md).

## 2026-09-28 — Test suite given its own memory limit

`docker compose exec php php bin/phpunit` died in
`VolunteerControllerTest::anUploadedPhotoIsTurnedUprightShrunkAndStrippedOfMetadata`
with `Allowed memory size of 134217728 bytes exhausted`. It happened in
`FileinfoMimeTypeGuesser` when finfo tried to allocate 7 MB for its magic
database. It fails every time from a cold `var/cache/test` under Xdebug
`develop`, and never from a warm one. The run peaks at 125 MB cold and
105 MB warm, or 97 MB with Xdebug off. The whole suite shares one process,
so memory used compiling the container on the first test stays for the
rest of the run.

`phpunit.dist.xml` now sets `memory_limit` to 512M for the tests only;
the 128M limit for dev and prod is unchanged. An intermittent exit 137
(SIGKILL) seen once while investigating did not come from the container's
out-of-memory killer (`memory.events` showed `oom_kill 0`), and it did not
recur.

## 2026-09-28 — Programs tagged with beneficiary groups

Recorded in [ADR 0030](../adr/0030-insert-programs-between-projects-and-activities.md).

## 2026-09-28 — Breach-response runbook

`deployment-plan.md` gains §11, "Personal-data breach", the procedure
ADR 0034 rule 9 points to. It covers what counts as a breach, the
containment steps (rotate `APP_SECRET`, delete the session files because
they survive a new secret, reset passwords, read `login_attempt`), the
s.43 clocks as a who/whom/deadline table (48 h to UCESCO, 72 h to the
Data Commissioner, volunteers in writing unless the data was encrypted),
a notification template covering s.43(5)(a)–(e), and the fields of the
s.43(8) record, which lives in UCESCO's private storage. The passport key
is **not** rotated during an incident by replacing it: no rotation
command exists (ADR 0033), so a leaked key makes writing one the incident
task. §9's checklist now asks for UCESCO's data-protection contact.

## 2026-09-28 — Arrival reminders on the dashboard

The home screen's Birthdays panel is now **Reminders**. Beside the
birthdays it lists every stay starting tomorrow, in 3 days or in a week, one
heading per offset, each row naming the volunteer (linked), the branch and
the stay's dates (`ArrivalReminderFinder`, `StayRepository::findStartingBetween()`).
A stay starting the day after the same volunteer's previous stay ends is a
continuation and is left out. The panel still disappears when it has
nothing to say. Sending these by SMS or email stays with
[automated-outbound-reminders](backlog/automated-outbound-reminders.md).

## 2026-09-28 — Fixtures drop the roster's people

`AppStory` no longer seeds the roster archive's volunteers, stays or
activities. In their place it seeds one fake volunteer (Ronan, entered by
hand in the dev app and copied over), with dates relative to the load day:
a stay covering the current month, one Computer Tuition activity today, and
a birth date 20 years ago today.
It has no passport number (ADR 0033) and no photo. Escorts, activity types, projects and
programs still come from `docs/fixtures/rosters.yaml`, which is unchanged
and still guarded by `RosterArchiveTest`. The home screen's roster panels
start empty.

## 2026-09-28 — Skills as a managed list

See [ADR 0036](../adr/0036-manage-skills-as-a-seeded-list-shared-by-volunteers-and-programs.md).

## 2026-09-28 — Impact on the volunteer page and in /reports

From the meeting recap's "Impact & Reporting". The volunteer page has a new
**Impact** card with one table per program and one per project, built from
past activities only (planned ones don't count, as in "Days logged"). Each
row has the volunteer's **activities**, their **days** (distinct dates, the
"Days logged" rule), and the **volunteers engaged** there: everyone with a
past activity in that program or project, this volunteer included
(`ActivityRepository::countVolunteersEngaged()`; a project's figure is
distinct across its programs). Program rows also show the new optional
`Program::$beneficiariesReached` free text, entered on the program form
(ADR 0030). Hours aren't shown because they aren't stored. The fixtures
leave the new field empty: the roster archive has no such data.

`/reports` got the same figure. The project, program and branch tables have
a sortable **Volunteers engaged** column (distinct people per row, counted
in `ActivitySummaryCalculator::summarize()`), and the Volunteers tile adds
"N engaged" (people with at least one activity). Unlike the Impact card,
these counts include planned activities, like every other `/reports`
column; a note under the table says so. The volunteer table has no such
column, since it would always say 1. Beneficiaries are free text, so the
print view lists them as notes under the program table instead of adding
a column.
Project names on the By project tab now link to the project's edit form,
the only project page there is.
The tabs now run By branch, project, program, activity type, volunteer,
escort (print view too; the default stays By volunteer). By project has a
Branch column; By program shows the plain program name with a Project
column instead of the old "Project — Program" label. The new **By activity
type** tab has the same columns as the others (activities, total days,
volunteers engaged, most recent); its names aren't links because
`/activities` has no type filter.

## 2026-09-28 — Birthday reminders on the dashboard

Kingsley asked for birthday reminders "to help us recognize our previous
volunteers". The home screen now has a **Birthdays** panel listing every
volunteer, active or not, whose birthday is today, tomorrow, in 3 days or
in a week (`App\Report\BirthdayReminderFinder`, offsets in `DAYS_AHEAD`).
The panel is hidden when nobody is due. Each line links the first name to
the volunteer's page and never shows an age. A 29 February birthday falls
on 28 February in a common year. Month/day matching is done in PHP over
`VolunteerRepository::findWithDateOfBirth()`, since SQLite can't do it
portably. Only filled-in `dateOfBirth` fields count. Arrivals, the other
half of that card, are still open. The volunteer list's names now link
to the volunteer page too.

## 2026-09-28 — "Days on site" and "Days logged" on the volunteer page

Nickson asked for "automatically calculated days contributed". The volunteer
page's single "Total days" summed activity durations: "Other" counted 0 and
two activities on one day counted it twice. It now shows two derived
figures, neither stored. **Days on site** is the calendar days covered by
the volunteer's stays up to today (`Volunteer::getDaysOnSite()`).
**Days logged** is the distinct past dates carrying an activity. Planned
activities don't count. Hours aren't recorded, so neither figure uses them.
`/reports` still sums durations.

## 2026-09-27 — "Who attended?" picker empty on /activities/new

The picker offered only volunteers whose stay ends today or later. Once
every stay had ended (locally and on UAT) the list was empty, and the JS
said "No volunteer matches". It now offers every volunteer with a stay and
filters by the form's date on the client, so a past session can be logged
for someone who has since left. When nobody's stay covers the date, it
says so and points to adding a stay. `resolveStays()` still checks on save.

## 2026-09-27 — Prod 500 on the volunteer screens: missing passport key

The server's `deploy.env` predated ADR 0033 and had no
`PASSPORT_ENCRYPTION_KEY`. Compose only warned and passed a blank value.
`PassportNumberCipher` then threw in its constructor, so every volunteer
screen returned a 500, while the healthcheck still reported healthy.
`compose.prod.yaml` now uses `${VAR:?…}` for `APP_SECRET` and the key, so a
deploy missing either one fails before it starts. `scripts/backup-db.sh`
now passes `--env-file deploy.env` by default, because interpolation runs on
`exec` too.

## 2026-09-25 — Second slice of volunteer profile fields

Supervisor, accommodation preference, pickup airport, social media link and
passport (number + expiry) are on the volunteer form and profile; history
is derived from past stays. See
[ADR 0032](../adr/0032-store-volunteer-profile-fields-as-optional-and-photos-as-re-encoded-jpeg-blobs-in-sqlite.md)
and, for the encrypted passport number,
[ADR 0033](../adr/0033-encrypt-passport-numbers-at-rest-with-a-runtime-sodium-key.md).

## 2026-09-24 — Totals per branch on /reports

`/reports` has a fifth tab, **By branch**. It has the same columns and
duration-to-days rules as By project, and the branch name links to
`/activities?branch=<id>`. `ActivitySummaryCalculator::summarizeByBranch()`
counts an activity **by its stay's branch** (ADR 0026), the same rule as
the Activities filter. It doesn't use the project's branch, though ADR 0027
keeps the two equal on every write path.

How the card's design questions were settled:

- **Shape:** a tab, so no tiles and no project rows grouped under a
  branch. It reuses the existing breakdown and `DataTable` code without
  changes.
- **Zero rows:** hidden. Branches with no activity (Samburu, Uganda, USA
  today) get no row, like every other breakdown.
- **Print panel:** it carries the branch table too, so it now prints five
  tables.

Tests:

- `ActivitySummaryCalculatorTest` covers the half day, the "Other"
  duration (counted, no days) and the missing branch.
- `ReportControllerTest` covers the tab and the link.

Both use volunteers with no stay. The default volunteer's Nairobi stay
covers random factory dates, and it pulled a "Mombasa" activity onto
Nairobi.

## 2026-09-24 — Seed real programs from UCESCO's Volunteer World listing

`docs/fixtures/rosters.yaml` has a `programs:` section: the 40 programs on
UCESCO's Volunteer World listing, each read from its own page, plus
Computer Tuition at Peggy Lucas. The demo now shows projects running
several programs. The listing gives a city, never a site, so each program
sits on its branch's hub: UCESCO HQ (21 programs), the Mombasa Office (12),
and two new hub projects, Ichingei Village for Samburu (4) and Ggaba for
Uganda (3). Only Peggy Lucas runs two programs at an archive site.
Which program runs at which site is now a question for Edna
([roster-archive-open-questions](backlog/roster-archive-open-questions.md)).

What the listing could not supply: **dates**. "1–50 weeks" is how long a
volunteer may stay, so every program is seeded always-on, and the card's
hope of a dated demo program is unmet until a real source gives one. For
the same reason, the card's check for "a roster activity no program
covers" is the resolution test, not a date test. `AppStory` still throws if
a program ever fails to cover its roster day.

`RosterArchive` parses the section into `ArchivedProgram`s and refuses to
load on:

- an unknown project
- an empty `activity_types`
- an end before its start
- a roster site at a project with no `activity_type` (the hubs have none)

`listedProgramFor()` resolves a roster activity's program and throws when
two listed programs would match. Where none matches, `AppStory` keeps the
project's generated always-on program. That covers every archive site
except Peggy Lucas's Computer Tuition, which sits beside its School
support. `RosterArchiveTest` gains resolution tests and five rejection
cases built from temp YAML.

Rules: `docs/fixtures/README.md`, "Second source". ADR 0012 was rewritten
to admit the listing.

## 2026-09-24 — Search the volunteer list

`/volunteers?q=<text>` lists only volunteers whose full name or email
contains the text, ignoring case — Kingsley's request, for when the list
runs to hundreds. It matches the full name rather than each part, so
"aisha nj" finds Aisha Njoroge; `COALESCE` keeps first-name-only volunteers
matchable (ADR 0014). LIKE's `%` and `_` are escaped, so they are searched
literally.

The filter is an optional argument to
`VolunteerRepository::createOrderedByNameQueryBuilder()`, applied in
`VolunteerController::listQueryBuilder()`, so the "Current view" export
keeps it with no second query (ADR 0029). A blank, whitespace-only or
`q[]=x` value means no filter (ADR 0023). The search box sits above the
table, copies the activity filter form's shape (other params carried
through, `page` dropped), submits on Enter or blur via `auto-submit`, and
offers "Clear search" once a search is active. Three tests in
`VolunteerControllerTest`: matches and export, sort/page carry-through,
malformed values.

## 2026-09-24 — One form logs every new activity, at /activities/new

There used to be two forms for logging activities. `/activities/new` was
the single-volunteer form. `/activities/new-batch` did the same job for one
volunteer or many, and was where the home screen already linked (ponytail
audit). We deleted the single-volunteer form, its action and its template.
Then we moved the batch form to the URL it left free: it is now
`/activities/new`, route `activity_new`, action `ActivityController::new()`.
The page is titled "Log activities", and so is the one button on
`/activities`. The old batch URL has no redirect.

The pilot is still a UAT and test environment, so no bookmark or `/usage`
history needed preserving.

These names were kept: `BatchActivityFormType`, `BatchActivityInput`, the
`batch_activity_form[...]` field names and the `batch-activity-form`
Stimulus controller. They name the one-submission-to-many-activities
mechanism, not the URL.

A volunteer's page links to `/activities/new?volunteer=<id>`. That new
prefill ticks the volunteer only when the picker offers them, meaning they
have a current or upcoming stay (the same query the picker uses). Anything
else is ignored, not preselected invisibly (ADR 0023).

`ActivityFormType` now backs `/activities/{id}/edit` only. Tests that
created activities through the old form now seed them with
`ActivityFactory`, or go through the remaining form. Four validation tests
now run on the edit form: the "Other" duration, no stay that day, another
branch's program, and a type the program doesn't offer.
`resolveStays()` still guards edit, and the batch form had its own tests
for each case already. The E2E smoke test drives the remaining form. It
had gone stale: it still selected the `activity_form[project]` field that
ADR 0030 removed. One `method.nonObject` entry was removed from the PHPStan
baseline.

## 2026-09-24 — Escort::$isActive filters the escort pickers

Before this, `Escort::$isActive` was a checkbox and a Status column that
nothing read. Both activity pickers listed inactive escorts, with no label
(ponytail audit). We kept the field and gave it a job instead of deleting
it. The escort delete-guard blocks deleting anyone with logged activities,
so deactivating is the only way to retire a staff member who has left.
Without the flag, they would stay in the pickers for good.

Both pickers now use `EscortRepository::createActiveOrderedByNameQueryBuilder()`.
On `/activities/{id}/edit`, `ActivityFormType` passes the activity's own
escorts as the escape hatch, the same one the volunteer picker has. They
stay offered and are labelled `(inactive)`. For escorts this matters more
than it does for volunteers. The field is an expanded multi-select, so an
escort missing from the choices would be silently removed when the form
was saved unchanged. A functional test covers that round trip. The index
and its export still list every escort.

`EscortFactory::inactive()` now has callers in those tests.
`ProjectFactory::inactive()`, the other dead state the card mentioned, is
now used by `QuietProjectFinderTest`.

## 2026-09-24 — /activities filters by branch

`/activities?branch=<id>` narrows the log to one branch, from a Branch
select next to the volunteer and program ones. It filters on the stay's
branch (`a.stay` → `s.branch`), where ADR 0026 anchors an activity's
branch, and the join is added only when filtering. The filter is applied in
`listQueryBuilder()`, so the "Current view" export keeps it. It combines
with `?volunteer=` and `?program=`, survives sort and page links, and any
unusable value means no filter (ADR 0023). The list offers inactive
branches too, since this page reads history.

One trap turned up. The program select's `<optgroup>` loop had a
`{% set branch = … %}`, and a `set` inside a Twig `for` leaks past the loop,
so it overwrote the new `branch` variable. The loop's local is now `group`.
Also, a factory-default volunteer carries a stay covering today at a random
branch, so a branch test needs stayless volunteers (`'stays' => []`) for the
activity factory to build each stay at the program's branch.

## 2026-09-22 — A fresh checkout now boots with a first paint

A clean clone 500'd on every page, `/login` included: `base.html.twig`
throws when `var/tailwind/` holds no built CSS, and nothing in dev ever
built it. The production image was fine and always had been — its builder
stage runs `tailwind:build --minify` before `asset-map:compile`, so the CSS
ships baked in. Dev had no equivalent: `frankenphp_dev` copies no
application source (it lives on the bind mount), so the image can't build
it; `var/` is gitignored and `compose.override.yaml` hides it behind an
anonymous volume, so nothing on the host reaches it either. The README's
"first run auto-bootstraps the app" was true for vendor, database and
migrations, and false for the stylesheet.

`frankenphp/docker-entrypoint.sh` now builds it when `var/tailwind/*.built.css`
matches nothing, next to the `composer install` guard that already worked
this way. The glob does the environment check on its own: production's copy
exists, so the step is skipped there, and one entrypoint stays one
entrypoint. Restyling later is still manual, unchanged.

`compose.override.yaml` gives the healthcheck `start_period: 5m`, dev only.
Downloading the standalone binary and building put the first
`up -d --wait` at 3 min 13 — the image's 60s would have called the container
unhealthy mid-download. Production keeps the short period, so a genuinely
broken start is still caught quickly there.

Verified by wiping `var/tailwind/` entirely, rebuilding the dev image and
starting from cold: `Healthy`, CSS present, `/login` 200. A restart after
that skips the build.

The README also gained the `export COMPOSE_FILE=…compose.local.yaml` trap
that surfaced alongside this: forgetting it in a new shell recreates the
container without the `tls` directive, Caddy silently falls back to its own
untrusted certificate, and the browser blocks the page — which looks exactly
like the Tailwind 500 from the outside. `openssl s_client … | openssl x509
-noout -issuer` tells the two apart.

## 2026-09-17 — Volunteer profile fields and photo

See [ADR 0032](../adr/0032-store-volunteer-profile-fields-as-optional-and-photos-as-re-encoded-jpeg-blobs-in-sqlite.md). Document attachments were split out to [their own card](backlog/volunteer-document-attachments.md).

## 2026-09-17 — Per-program totals on /reports, program filter on /activities

`/reports` has a fourth tab, "By program", with the same columns as "By
project" and a fourth table in the print panel. Rows read "Project —
Program", since "School support" runs at three schools, and the name links
to `/activities?program=<id>`. That filter sits next to the volunteer one
in the same form, so the two combine, and it reaches the export through
`listQueryBuilder()`. `ActivityController::requestedId()` now reads all
three query-string ids (volunteer, program, project) the ADR 0023 way.

## 2026-09-17 — Programs between projects and activities

Shipped: [ADR 0030](../adr/0030-insert-programs-between-projects-and-activities.md).

## 2026-09-16 — /reports "Most recent" dates link to their activity

On all three breakdowns (and the print panel), the Most recent date links
to the edit form of the activity it came from — an activity has no other
page. `ActivitySummaryCalculator` now carries `mostRecentActivityId` next
to `mostRecent`; on a date with several activities (an escort's group day)
the link lands on one of them. Name links are unchanged: volunteers only.

## 2026-09-16 — escorts read back out: a /reports tab and an Activities column

See [ADR 0013](../adr/0013-record-every-escort-on-an-activity.md).

## 2026-09-16 — every list exports to CSV or Excel

See [ADR 0029](../adr/0029-export-every-list-view-to-csv-or-xlsx-with-openspout-open-to-all-signed-in-staff.md).

## 2026-09-16 — the batch form's typeahead speaks to screen readers

The volunteer search on `/activities/new-batch` already worked from the
keyboard; now it says so. `#volunteer-suggestions` is a `role="listbox"`,
each row an `option` with an id and `aria-selected`, and the input carries
`aria-autocomplete="list"` plus an `aria-activedescendant` that
`highlightRows()` points at the highlighted row — the one place the
highlight is set, including on first render. Escape now goes through the
same `closeSuggestions()` as blur, so it also resets `aria-expanded`
(it used to leave it `true` on a hidden list). The ponytail audit's
original idea of replacing the widget with a label filter was dropped:
see [`07-ponytail-audit.md`](../brainstorm/07-ponytail-audit.md).

## 2026-09-09 — the ponytail audit's "Shrink" backlog, five of seven

Same behaviour, ~150 fewer lines, and the PHPStan baseline shrank with it
(46 → 39 errors, since several of the deleted lines were the baselined ones).

- **One ordered-by-name query.** The project, activity-type and escort
  pickers on both activity forms called
  `createOrderedByNameQueryBuilder()` on the repository instead of
  re-typing it inline — **six** sites, not the four `next-steps.md`
  claimed; the two project pickers had been missed. The two *volunteer*
  pickers deliberately stay hand-rolled: `VolunteerRepository`'s version
  leads with an `isActive DESC` tie-break, which would sink an activity's
  own deactivated volunteer to the bottom of the `/edit` dropdown instead
  of leaving them in alphabetical place. Both docblocks now say so.
  `EscortRepository::findAllOrderedByName()` and
  `ActivityTypeRepository::findAllOrderedByName()` deleted — no callers;
  the `Volunteer`/`Project` twins stay, called by `ReportMetricsCalculator`
  and `ActivityController`, so the quartet is now deliberately asymmetric.
- **The "Other needs `durationOther`" rule is written once**, as
  `ActivityDuration::checkOtherIsSpecified()`. `Activity`'s
  `#[Assert\Callback]` and `BatchActivityFormType`'s class-level one both
  call it — the batch form is backed by a DTO rather than the entity, which
  is why there are two callbacks at all.
- **`CreateUserCommand` uses the `SymfonyStyle` it already had** —
  `$io->ask()`/`$io->askHidden()` in place of `getHelper('question')` and
  three `Question` objects. `askHidden()` *is*
  `setHidden(true)` + `setHiddenFallback(false)`.
- **The delete token comes from Twig's `csrf_token()`.** Rows now carry the
  token *id* (`delete-escort-12`) rather than a minted token, and
  `RowActions` mints it — so six controllers lost their
  `CsrfTokenManagerInterface` constructor arg and their `csrfToken()`
  method. `csrfTokenId()` stays in each: `delete()` validates against it,
  and both ends now read the same string. Not `#[IsCsrfTokenValid]`, which
  403s where these flash "Invalid security token" and redirect.
  This gained two tests it should always have had: an Activity delete
  round-trip (the only one of the six areas without one) and the
  tampered-token branch, which nothing anywhere covered.
- **`templates/components/FormShell.html.twig`** replaces five
  `_form.html.twig` partials. Four were byte-identical bar the cancel
  route; Projects differ only in passing `formAttr: {}`, its form
  attributes living in `ProjectFormType`. `activity/_form.html.twig` keeps
  its own file — it carries usage-event Stimulus wiring.

Two bullets were **not** shrinks and left the backlog:
`batch_activity_form_controller.js`'s hand-rolled listbox earns its 168
lines (arrow keys, the mousedown-vs-blur race, `aria-expanded`) and the
real gap there is a *missing* `role="listbox"`/`aria-activedescendant`,
now the one surviving item; and thinning `RosterArchive` would trade ~200
lines of loud-failing, PHPStan-`max`-typed parsing for array shapes and a
bigger baseline. `docs/brainstorm/07-ponytail-audit.md` carries both
corrections.

## 2026-09-09 — `/usage` answers for a period, not for the whole log file

`/usage` aggregated the entire access log and reported one `since`/`until`
span, so "did anyone use the thing I shipped last week" could only be answered
by reading the `lastSeen` column row by row. It now takes a date range:
presets for last 7 / 30 / 90 days, year to date and all time, plus a custom
`from`/`to` pair.

**The screen opens on the last 7 days, and says so** — the preset control ticks
the resolved range rather than the URL, so a bare `/usage` shows "Last 7 days"
already active. A screen that opens filtered without showing it reads as
"nobody ever used this" when the truth is "not in the last week". That is also
why `all` is a listed preset rather than the absence of one: with a filtered
default, the unfiltered view has to be reachable from the control.

Three things were the actual work, and each has a test that fails if it is
undone:

- **The range is applied in the streaming pass**, not to the finished rows —
  `AccessLogReader` computes the per-row counters, `p95` and `lastSeen` in the
  same `fgets` loop, so filtering afterwards would leave every number
  describing the whole file.
  `aRangeChangesThePerRowCountersAndNotJustWhichRowsAppear()` is the guard: it
  asserts a `p95` that drops from 2.5s to 0.1s once the window excludes the
  slow request. The check sits **above** the prefetch and unrouted branches
  deliberately, so "hover-prefetches ignored" and "requests for assets" cover
  the same window as the table.
- **The 60-second cache key includes the resolved range**
  (`usage.access_log.<from>-<to>`), or every filter would serve the previous
  one for up to a minute. Keyed on the dates rather than the preset name, so
  `?range=7d` and the pair it resolves to share one entry.
- **`UsageEventRepository::summarize()` takes the same range**, or the two
  tables on the screen would describe different periods.

`src/Usage/UsageDateRange.php` is the single place `range`, `from` and `to` are
read, the way `ListPaginator` owns `page`/`perPage`/`sort`/`direction`, and it
keeps that class's promise: nothing 400s. Bad input lands on the *default*
preset rather than on unbounded — a typo'd `?range=abc` must not silently show
more than the control says is on screen. `createFromFormat('!Y-m-d', …)` is
round-tripped through `format()` because it otherwise accepts overflow and
turns `2026-13-45` into a real date in February 2027.

Presets are links (the `/reports` tab idiom) and the custom pair is a small GET
form with two native `<input type="date">`. Not one control: a preset `<select>`
submitted alongside two filled date inputs has no well-defined winner. No new
JavaScript, and sort headers and page links carried the range through for free.

The rotation ceiling is stated rather than implied: at `roll_size 10MiB` /
`roll_keep 3` the log reaches back only as far as rotation does, so "Year to
date" routinely covers less than a year. The screen says "The log holds nothing
older than that" whenever the earliest record is later than the window's start —
phrased about what the file contains, because it cannot distinguish "rotated
away" from "nobody used the app then".

## 2026-09-09 — The delete-guard note moved from the list to the edit screen

`/volunteers` and `/projects` each opened with an amber banner counting the
rows on the current page that can't be deleted — "15 volunteers on this page
have logged activity, so Delete is unavailable for those rows — mark them
inactive instead". On a full page that is noise twice over: the rows already
render Delete inert via `disabledReason`, and nobody deletes a volunteer from
the list — they are on that volunteer's own screen when they try.

The note now lives on `/volunteers/{id}/edit` and `/projects/{id}/edit`, said
per record. Both edit actions ask the repository for
`countReferencingActivities()` and pass the controller's existing
`guardReason()` output to the template as `deleteGuardReason`, so the note, the
index's greyed-out Delete title and the flash `delete()` raises are all the same
sentence and can't drift apart. The volunteer note adds a "See in Activities →"
link to `/activities?volunteer=<id>`, the same filtered list
`volunteer/show.html.twig` already offers.

`/projects` followed rather than being left alone — two list screens that used
to carry byte-identical banners should not diverge over a wording change. The
project note carries no link: `/activities` filters by volunteer only, and
adding a `?project=` filter is a feature, not part of a wording move.

`$guardedCount` is gone from both `index()` actions and both index templates;
the `$referencingCount > 0` ternary that builds the inert Delete action is
untouched, as is the server-side guard in `delete()`. This was wording, not
enforcement. The four index tests that asserted on `[data-delete-guard-note]`
were retargeted: two now assert the index has *no* note, and four new tests
cover the edit screens (present with the right sentence and, for volunteers,
the right href; absent for a record with no activity).

## 2026-09-08 — A volunteer's name on `/reports` led to a list, not to the volunteer

`/reports` prints the same volunteer name twice — once in the Top volunteers
card, once in the "By volunteer" breakdown table — and both linked to
`/activities?volunteer=<id>`. The card is the odd one out: it ranks people by
days contributed and hands out medals, so it recognises a *person*, and a click
on a person's name should land on that person rather than on a filtered log.

Both now point at `volunteer_show`
([`templates/report/index.html.twig`](../../templates/report/index.html.twig)
for the card,
[`ReportController::toRows()`](../../src/Controller/ReportController.php) for
the table). The breakdown followed the card deliberately rather than being left
alone: one page offering two destinations for the same name is the kind of
inconsistency nobody remembers the reason for six months later.

Nothing was lost. `volunteer/show.html.twig` already carries a "See in
Activities →" link to exactly the old destination, so the filtered list is one
click further on from either name.

Two things stayed put. The `{% if row.id %}` guard in the card and the
`null !== $id` guard in `toRows()` both remain — the Unknown bucket is nobody in
particular and keeps rendering as plain text. And the project breakdown stays
unlinked: `toRows()`'s `$linkVolunteers` flag is unchanged, though its docblock
needed a new reason for the asymmetry. It used to say projects have nowhere to
link because there is no `/activities?project=` filter; the honest reason now is
that a project has no show page at all, only `/projects/{id}/edit`, which is not
where a report name should land.

`ReportControllerTest` asserted both hrefs, so both tests moved with the code
(and lost the now-wrong `…ToThatVolunteersActivities` in their names). The
breakdown test's click-through landing assertion changed from
`h1` = "Activities — Ronan Guilloux" to just the name, which is what
`volunteer/show.html.twig` renders.

## 2026-09-07 — Six query params answered a malformed URL with an error page

`ListPaginator`'s docblock and the CLAUDE.md paragraph about it both promise
the same thing: bad query input degrades to a default, it never errors. Four
readers in that class already honoured it — `sort` and `direction` go through
`query->all()` precisely because `InputBag::get()` throws a
`BadRequestException` on a non-scalar, and `perPage` casts rather than calling
`getInt()` because that throws on anything non-numeric. Six other readers of
the same query string did not, and each one answered a malformed URL with an
error page instead:

| URL | was |
| --- | --- |
| `?page[]=2`, `?perPage[]=25` (every list) | 400 |
| `/reports?tab[]=project` | 400 |
| `/activities/new-batch?project=abc`, `?project[]=1`, `?date[]=x` | 400 |

Two of them were the interesting ones.
[`ActivityController::requestedProject()`](../../src/Controller/ActivityController.php)
used `getInt()` while sitting four methods below `requestedVolunteer()`, whose
docblock warns in as many words that "getInt() throws on `?volunteer=abc`" —
the rule written down immediately adjacent to its own violation. And
[`ReportController`](../../src/Controller/ReportController.php)'s `?tab=`
read threw on `?tab[]=`, on the very line whose comment says a stale tab should
land on the default "rather than an error page".

This is not only a hand-edited-URL problem: the home screen links straight to
`?project=<id>` and `?date=<Y-m-d>`
([`templates/dashboard/index.html.twig`](../../templates/dashboard/index.html.twig)),
so a truncated or stale bookmark of a link the app itself hands out was the
realistic way in.

**The one that only showed up under real HTTP.** Fixing the controllers made
`?perPage[]=25` *worse* before it made it better — 500 instead of 400. The
same throwing `query.get('perPage')` also lived in
[`PaginationBar.html.twig`](../../templates/components/PaginationBar.html.twig),
and previously the controller threw first so the template was never reached;
once the controller survived, the exception moved into rendering, where it is a
500. Every other query-string read in `templates/` already went through `.all`
with an `is not iterable` guard — that line was the lone outlier. A unit test
on `perPage()` stayed green throughout and would never have caught it; walking
the routes over real HTTP after each edit did.

All six now read through `query->all()` and guard with `is_scalar()`, matching
the readers that were already right. Regression cases went in beside the
existing ones rather than into a new file: the array shape joins
`rejectedPageSizes` and `nonPositivePages` in `ListPaginatorTest` (both
widened to `mixed`, as `unusableSortParams` already was), `?tab[]=project`
joins the tab-fallback test, and `theBatchFormShrugsOffUnusablePrefillParams`
covers all six malformed prefills on `/activities/new-batch`.

Found by building a graphify knowledge graph over the repo, which linked
`SORT_MAP`-as-whitelist to `UsageEventName`-as-whitelist as the same "a
server-side map is the trust boundary" pattern, and asking whether that
pattern was actually applied everywhere. It was not.

## 2026-09-06 — The migration-history wipe, fixed at the cause after four hand-repairs

The dev container's restart loop — `doctrine_migration_versions` empty while
the full schema and all 102 activities sat there, so the entrypoint replayed
migration 1 onto live tables and died on `table "user" already exists` — has
now happened **four times**: 2026-08-31, 2026-09-02, 2026-09-03 and today.
Each time it was repaired by hand with `doctrine:migrations:version --add`
and written up as a curiosity. The 2026-09-03 entry had already found the
mechanism and even predicted the recurrence ("if it recurs after loading dev
fixtures, that is the fix"); what nobody had done was stop it happening.

**The cause, precisely.** `foundry:load-fixtures` resets the database through
`resetBeforeFirstTest()`, and Foundry's default `schema` reset mode runs
`doctrine:schema:drop --force --full-database`
(`SchemaDatabaseResetter.php:54`). `--full-database` is the operative word: it
drops *every* table, not just the mapped ones, so the unmapped
`doctrine_migration_versions` goes with them — and `schema:update` then
rebuilds only what the entity metadata describes. The versions table comes
back empty, and the entrypoint's
`doctrine:migrations:migrate --all-or-nothing`
([`frankenphp/docker-entrypoint.sh:38`](../../frankenphp/docker-entrypoint.sh))
does exactly what it is told with a history that says nothing has ever been
applied.

**The fix is one config key.** Foundry ships a second reset mode whose
resetter drops the SQLite file and runs `doctrine:migrations:migrate` instead
of the schema tool, which leaves the version history correct by construction
rather than by repair. `config/packages/zenstruck_foundry.yaml` now sets
`orm.reset.mode: migrate`, under the existing `when@dev`/`when@test` anchor
so both environments get it. Note the key sits under a top-level `orm` node,
*not* under `persistence` beside `flush_once` — the obvious guess is rejected
by the config tree.

Rejected: patching the entrypoint, which is shared with production where this
bug does not exist and where replaying migrations on boot is the entire point;
and a wrapper script or composer alias around `load-fixtures`, which is new
surface for something a config key already solves.

**Verified, in the order that makes the claim mean something.** A reseed now
leaves all eight migrations `migrated` — and the timestamps show they were
applied *by that reseed*, which is the actual proof, since the old failure
mode was an empty table rather than a stale one. Then `docker compose restart
php` came back `healthy` with no `already exists` in the logs, and the seeded
data is intact at 15 volunteers / 13 sites / 5 escorts / 102 activities on a
from-scratch rebuild. Suite green at 230 tests / 1050 assertions in 13.9 s;
the added cost is one `migrations:migrate` per run, not per test, because DAMA
makes `ResetDatabaseManager::canSkipSchemaReset()` true and the per-test reset
is skipped. `composer quality` clean, `doctrine:schema:validate` in sync.

Two side effects worth knowing. Migrations are now the source of truth for the
dev and test schema, so a migration that drifts from the entity metadata will
surface as a failing test run rather than as a silent divergence — a feature,
but it means a broken migration now breaks the suite. And `AGENTS.md` said the
archive seeds 90 activities; the real number is 102, corrected while adding
the note there that warns against setting the mode back to `schema`.

Cleanup: `data_dev.db.bak-before-version-repair`, the backup taken before
today's hand-repair, was deleted from the `db_data` volume once the eight
migrations were confirmed tracked.

## 2026-09-06 — The suspected Turbo/422 bug wasn't one; the `/usage` metric it was about was

`next-steps.md` carried a suspected live bug, written up honestly as an
inference from code rather than a reproduction: invalid submissions return
200, Turbo Drive is on globally with no opt-out, and Turbo refuses to
render a non-redirect 2xx form response — so validation errors might never
reach the screen.

**The mechanism was right; the premise wasn't.** The app does not return
200. Symfony 6.2 moved the 422 out of the deprecated `renderForm()` and
into `render()` itself: framework-bundle's `AbstractController.php:480-486`
sets 422 whenever a submitted, invalid `FormInterface` is among the render
parameters, and all thirteen `new`/`edit` actions pass `'form' => $form`
rather than a `FormView` (there is no `createView()` call anywhere in `src/`
or `templates/`). The grep that started it —
`grep -rn '422' src/ config/` finding nothing — was true and misleading:
the 422 comes from the framework, not from app code. Three confirmations
before touching anything: that source, five `assertResponseStatusCodeSame(422)`
assertions the functional suite had been making all along, and the live dev
access log, which held zero non-GET 200s across 98 requests.
`SecurityController` needed nothing either — `form_login` has no
`failure_path`, so a failed login redirects rather than re-rendering.

No controller changed. What was added is the guard, because the mechanism
really is that unforgiving: the E2E smoke test now submits the activity
form once with duration **Other** and the "specify" field blank before
saving it properly. That is the failure a real browser can actually send —
`durationOther` is `required: false`, so no HTML5 constraint blocks the
submit, while `Activity::validateDurationOther()` rejects it server-side.
Forcing that branch back to 200 as a probe makes the test hang for its full
30-second timeout and fail: Turbo renders **nothing**, exactly as predicted.
`WebTestCase` cannot see this — it reads the re-rendered HTML either way.

The investigation then found a real bug in `/usage`, hours old, in the code
from the entry below. `AccessLogReader` classified statuses `>= 500`, then
`>= 400`, then "non-GET answering exactly 200" — so a 422 was caught by the
`>= 400` branch and the third never fired. In production the **Rejected**
column was a constant `—` and its KPI tile a constant 0, while every
rejected submission inflated **Errors** instead. The integration test missed
it because its fixture asserted against a `POST … 200` this app cannot
produce: a dead branch exercised by a synthetic event, passing. Fixed by
testing 422 above `>= 400` — friction is not breakage, and the two tiles say
different things — with the fixture flipped to 422 and a new
`aRejectedSubmissionIsNotAlsoCountedAsAClientError`, since `clientErrors`
had no coverage at all, which is precisely how the ordering slipped through.
ADR 0021 carries the correction; it had recorded the false premise as fact.

## 2026-09-06 — A `/usage` screen over the Caddy access log

Decision and reasoning live in
[ADR 0021](../adr/0021-read-usage-from-an-in-app-usage-screen-over-the-caddy-access-log.md).
Two things it turned up that are recorded elsewhere rather than here: the
migration-version repair this needed on the dev database (the schema was
current but `doctrine_migration_versions` was empty, so the entrypoint
tried to replay every migration and the container restart-looped), and a
suspected Turbo/422 bug — which turned out not to exist, though chasing it
found the Rejected-column bug in this same screen. See the entry above.

## 2026-09-06 — Doors into the `?volunteer=` activity filter

`/activities?volunteer=<id>` shipped earlier the same day with nothing
linking to it — the filter was only reachable from the select on the
Activities index itself. Two doors now lead there, both pointing at that
existing URL rather than inventing a second shape:

- **The volunteer show page.** `/volunteers/{id}` already rendered a
  read-only activity timeline; its "Activity history" heading gained a
  "See in Activities →" link to the editable, paginated list, in the same
  heading/link layout the Notes section above it already used. Chosen over
  the two spots `next-steps.md` named — the edit form is a bare form, and
  the index row already has three actions plus a View that leads here.
- **`/reports`.** Both the "Top volunteers" card and the "By volunteer"
  breakdown link each name to that volunteer's filtered list. The "By
  project" breakdown does not: there is no `?project=` filter to link to.

The trip back exists too: the Activities index shows a "View profile →"
link beside the volunteer filter, but **only while a volunteer is
selected** — an unfiltered list has no one profile to point at.

Two things fell out of doing it:

- `ActivitySummaryCalculator` now **buckets by id, not by label**, which is
  what makes a row linkable — and fixes a latent bug on the way: two
  volunteers sharing a full name used to merge into one row with double the
  days. `tests/Functional/ReportControllerTest.php` pins that. The
  no-volunteer bucket keeps a null id and so renders unlinked rather than
  pointing somewhere wrong.
- `DataTable` rows gained an optional `links` map — column key => URL,
  mirroring how `badges` already works. The URL stays out of the cell
  string for the same reason a badge does: `cells` must remain the plain
  formatted value that sorting, `number_format()` and every text-matching
  test still see. No print variant was needed — an `<a>` prints as its own
  text, so the print panel takes the same rows.

`composer infection` still reports 100% MSI on the calculator.

## 2026-09-06 — Show/hide toggle on the password field

`/users/new` and `/users/{id}/edit` grew the ordinary "show what I am typing"
affordance on `plainPassword` — a button inside the field flipping the input's
`type`, worth having on a phone keyboard. It reveals nothing stored: that field
is unmapped and always a *new* password; the saved one is a hash and no screen
ever knows it.

The markup is a `password_widget` override in
`templates/form/tailwind_theme.html.twig`, not a hand-edited template, so it
follows `PasswordType` wherever one is added. `/login` is untouched — its
markup is hand-rolled, not themed.

Accessibility: the visible word flips Show/Hide and `aria-pressed` follows it,
with an `sr-only` suffix making the accessible name "Show password" rather than
a bare "Show" — visible text rather than `aria-label`, so voice control still
matches what is on screen. JavaScript off leaves an inert button beside a
normal password field.

Verified both ways: `UserControllerTest` asserts the wiring renders, and a
`scripts/panther-screenshot.php --click` run confirmed the label actually
flips in a real browser (the five-line Stimulus controller has no test of its
own).

## 2026-09-06 — The roster archive can end past its anchored pair

Monday 2026-09-07's roster was transcribed in, and arrived carrying
`anchor: tomorrow` beside the one Friday 09-04 already had. Only one thing was
actually wrong there — the anchor, not the roster. The archive runs Monday to
Friday, so a roster posted over a weekend is the archive's last day without
being adjacent to the day before it, and the anchored pair has to be two
consecutive calendar days: one offset shifts the whole archive, so a
`tomorrow` three days past `today` leaves the home screen's tomorrow panel
empty.

So the new day seeds un-anchored, a few days out, and the pair stays
03/09 + 04/09. Seeded on 2026-09-06 that puts four activities on 2026-09-10 —
a future-dated roster, which `/reports` badges as "Planned" and nothing else
in the fixtures produced. Both home-screen panels still fill.

`RosterArchiveTest` had encoded the stronger invariant: the last un-anchored
roster must land the day before the anchor, i.e. the archive ends at the pair.
Relaxed to "the day before the anchor exists", with the adjacency of the pair
itself still asserted exactly. Added `theArchiveRunsInDateOrder()`, since an
out-of-order date is now the tell that a hand-transcription landed in the
wrong place — the check the old end-of-file assumption used to give for free.
`docs/fixtures/README.md` says all of this too; it claimed the pair was always
the last two days.

## 2026-09-06 — `/activities` filters by a single volunteer

`?volunteer=<id>` on the Activities index, with a picker beside the heading.
The URL shape is the point: it is what the two remaining "doors into it" items
(the `/reports` Top-volunteers links, the shortcut from the volunteer screens)
will link to, and it had to survive paging and sorting.

Almost none of that survival needed code. The sort headers
(`templates/components/DataTable.html.twig`), the page links (Knp's own
`pagination.getQuery()`), the page-size form and the mobile sort selects
already carry every scalar query param through allow-everything-except loops,
so the filter rides along untouched — the only new URL-building is the picker
form itself. `ListPaginator::applySort()` resets the `orderBy` DQL part and
nothing else, so an `andWhere` added before it is safe, and PaginationBar's
"Showing X–Y of N" reads the filtered count for free.

- `ActivityRepository::createOrderedByDateDescQueryBuilder()` grew an optional
  `?Volunteer`, bound as a parameter. `findByVolunteerOrderedByDateDesc()` was
  a byte-identical hand-rolled copy of that query plus the same `WHERE`; it now
  delegates, a net deletion.
- `ActivityController::requestedVolunteer()` reads the param through
  `query->all()`, not `InputBag::get()`/`getInt()` — the same reason
  `ListPaginator` does: `?volunteer[]=1` and `?volunteer=abc` each throw a
  `BadRequestException` through those. Blank, non-numeric, an array, or an id
  that no longer exists all mean "no filter", never a 400 or a 404, matching
  the paginator's documented bad-input contract. Note `requestedProject()` on
  the same controller still uses `getInt()`; it serves `/activities/new-batch`
  and was left alone.
- The picker lists **all** volunteers, inactive ones suffixed `(inactive)` —
  deliberately unlike the activity forms, which offer active volunteers only.
  Those write new rows; this reads history, and a volunteer who finished their
  stint has to stay findable.
- A GET form submits every named control, so choosing "All volunteers" would
  have put an empty `?volunteer=` in the URL — and because the carry loops
  copy every scalar param into every other control's links, an empty param
  once created is never dropped again. Fixed at the source instead of in the
  three shared templates: `auto_submit_controller.js` disables empty controls
  for the duration of `requestSubmit()` (the browser omits disabled controls
  and serializes the form synchronously, so they are re-enabled immediately
  after). That also retires the same noise `?sort=` had since SortSelect
  shipped, from its own "Newest first" option. With JavaScript off the sr-only
  Apply button still submits the empty param; harmless, and it filters nothing.
- The check for that lives in the E2E smoke test, since it only exists once
  JavaScript runs: filter, then clear, then assert the URL has no `volunteer=`.
  Run it with
  `docker compose exec php php bin/phpunit --testsuite="End-to-End Test Suite"`.
- Four functional tests, including the desktop/mobile pair (that file treats a
  split between the two renderings as a bug class) and the one that asserts a
  sort link and a page link still carry `volunteer=<id>` — the proof the
  carry-through holds without any code of its own.

## 2026-09-06 — Untracked the generated `config/reference.php`

1,691 lines of generated PHP came out of git. `PhpConfigReferenceDumpPass`
writes the file at container compile
(`vendor/symfony/framework-bundle/FrameworkBundle.php:224`), registered only
under `kernel.debug` — dev and test, never prod. Nothing loads it: it is the
only file under `config/` referencing `Loader\Configurator`, and PHPStan
scans `src/` and `tests/`. Seven commits had touched it, each one a bundle or
dependency change. Bonus: `.dockerignore` doesn't exclude `config/`, so it
was also shipping 102 KB into the production image.

**The php-cs-fixer exclusion stayed, and that is the non-obvious part.** The
[ponytail audit](../brainstorm/07-ponytail-audit.md) said to drop it "with
it"; that would have broken CI. The `notPath` entry in
`.php-cs-fixer.dist.php` exists because the file sits *on disk in dev*, not
because it was committed — and gitignoring changes nothing about that. CI
runs `bin/console cache:warmup` in the dev container before
`composer quality`, so on a clean checkout the generator has put all 1,691
lines back before `cs-check` reads them. Both the fixer config and
`.gitignore` now carry a comment saying so.

Safe by construction on the read-only path: the dump pass is guarded by
`is_dir($dir) && is_writable($dir)`, so it skips silently rather than
failing when it can't write.

The audit's two neighbouring "dead code" bullets did **not** survive the
same check — `ProjectFactory::partner()` has two live callers, and the
repository-finder deletion is smaller than advertised. Corrections are in
the audit file; the surviving work moved into `next-steps.md`'s Shrink and
decision lists.

## 2026-09-06 — Merged the duplicate `twig-components` skill pack

`.agents/skills/` carried two packs on the same subject, both loaded:
`twig-component/` (a real pack — a triggering description plus
`references/api.md`, `gotchas.md`, `patterns.md`) and `twig-components/`,
whose `SKILL.md` was generic "establish boundaries / propose smallest
adjustment" boilerplate and whose `reference.md` had lost most of its PHP
method bodies to a broken generation pass.

Kept the singular pack; ported the three things only the plural one had —
the `readonly`-on-props caveat (into `gotchas.md`), CVA variants and
`InteractsWithTwigComponents` testing (into `patterns.md`) — and deleted
`twig-components/` along with its row in `.agents/skills/README.md`. First
item off the `.agents/skills/` list in
[`docs/brainstorm/07-ponytail-audit.md`](../brainstorm/07-ponytail-audit.md).

## 2026-09-06 — `deploy.sh` refuses to run as the wrong user

A deploy attempted as `debian@` rather than `deploy@` failed on git's
*"dubious ownership"* — but only after printing *"Nothing running yet;
skipping the pre-deploy backup"*, because `debian` is not in the `docker`
group and the `PREVIOUS` lookup swallows that error. Had the git step
come later, that is a deploy without its backup.

`scripts/deploy.sh` now compares `id -un` against the owner of the
checkout and exits with the correct `ssh` line if they differ — the
directory's owner rather than a hard-coded `deploy`, so a second server
with a different user needs no edit. `deployment-plan.md` §6 and
`AGENTS.md` now say which user is which: §3's `debian` is host admin
only, §6's `deploy` owns `/opt/mikono`.

## 2026-09-06 — Sessions survive a deploy

Sessions moved off the cache directory and onto the `db_data` volume, and
their idle lifetime went from 24 minutes to 8 hours:
[ADR 0020](../adr/0020-keep-sessions-on-the-database-volume-in-files.md).

## 2026-09-06 — UAT server resized to V-R2 (2 GB)

`srv-mikono` moved from GandiCloud **V-R1 (1 CPU / 1 GB)** to **V-R2
(1 CPU / 2 GB)**, same 25 GB disk, same addresses. The 2 GB swapfile
stays in place — harmless on the larger plan, and the deploy overlap
still briefly runs two containers.

This closes half of `next-steps.md`'s "resize off the 1 GB plan" gate:
the box that exists is off it, and production has to be ordered on V-R2
rather than V-R1 when it exists. The CPU is still 1 against
`hosting-plan.md` §2's recommended 2 vCPU / 2 GB, so that half is not
closed. [ADR 0017](../adr/0017-host-production-on-gandicloud-vps-in-france.md)
records the V-R1 sizing as it stood when the decision was made; it is
immutable, and this entry is the update.

## 2026-09-06 — Two ways to break the app before Edna does

The "Researched, nothing decided" section of `next-steps.md` is gone: its
two items are now decided
([ADR 0021](../adr/0021-read-usage-from-an-in-app-usage-screen-over-the-caddy-access-log.md),
[ADR 0007](../adr/0007-adopt-panther-for-adhoc-visual-verification.md))
and the exercise tooling from
[brainstorm 05](../brainstorm/05-exercising-the-app-and-the-panther-question.md)
is built. A route walk finds crashes that come from *coverage*; a horde
finds crashes that come from *sequences*. Both, because they miss
different things.

**`tests/Functional/RouteSmokeTest.php`** — walks every GET route the
router reports (23 today) in two passes: authenticated as an admin,
asserting each one renders; and anonymous, asserting each one redirects
to `/login`. A route added tomorrow joins both for free.

- **No new dependency.** `http-smoke-testing` and
  `Pierstoval/SmokeTesting` were both weighed and skipped: the router
  already hands over the list, and the whole thing is ~70 lines. Not an
  ADR — nothing installed, nothing structural.
- `catchExceptions(false)`, because `WebTestCase` otherwise renders the
  error page and returns a 500 that reads as a bare failed assertion with
  no stack trace. This is the trap the brainstorm flagged.
- It asserts **2xx**, not "below 500". A missing fixture 404s, and a
  `< 500` assertion would pass vacuously while hiding the very server
  errors the walk exists to find.
- `{id}` comes from an explicit map of Foundry-created entities' ids,
  matched longest-prefix-first (`activity_type_` before `activity_`). Not
  from assuming id `1`: DAMA's transaction rollback does not reliably
  reset SQLite's rowid sequence between tests.
- The admin login is not incidental — `/users*` is
  `#[IsGranted('ROLE_ADMIN')]`, so a `ROLE_USER` walk would assert four
  403s and prove nothing about those screens.
- Verified by canary: a temporary `throw` in `EscortController::index()`
  failed the walk naming that route, with the real stack trace.

**`scripts/gremlins.php`** — a gremlins.js horde on the running dev app,
riding the same Panther client as
[`panther-screenshot.php`](../../scripts/panther-screenshot.php) (whose
`getopt` normalizer, login flow and `var/screenshots/` block it reuses
rather than reinvents).

- **No npm, no Composer package, nothing vendored.** The horde is one
  pinned dist file (`gremlins.js@2.2.0`) loaded from unpkg into the page
  at run time. Nothing reaches the production image.
- **It refuses any host but the local container, with no override flag.**
  The horde clicks Delete; a run against real data is not a mistake worth
  making convenient.
- Turbo Drive is pinned for the run by cancelling `turbo:before-visit`,
  so the body is not swapped out from under the horde and findings stay
  attributable to one page.
- Findings come from `window.onerror`, `unhandledrejection`, a patched
  `console.error`, gremlins' own mogwai alarms, and a check for a Symfony
  error page at the end. Non-zero exit when anything is caught, and the
  `--seed` in the summary reproduces it.
- It also reports how many events actually landed — a clean run is only
  reassuring if the horde wasn't inert. First runs: 227 events landed of
  400 attacks on `/activities`, nothing caught. Verified by canary: a
  temporary throwing click listener in `base.html.twig` was reported.

Reseed after a run:
`docker compose exec php bin/console foundry:load-fixtures --no-interaction`.

## 2026-09-05 — Volunteers list the active ones first

`/volunteers` ordered by surname alone, so someone who finished their
stint three weeks ago sat between two people working this week.
Volunteers leave after a few weeks — the reason the activity forms
already filter their picker to active volunteers — and the index now
reflects the same reality without hiding anyone.

One line: `VolunteerRepository::createOrderedByNameQueryBuilder()` puts
`v.isActive DESC` ahead of the name order. Nothing else moved. Sorting
composes for free — `ListPaginator::applySort` puts the reader's chosen
column first and keeps the repository's own `ORDER BY` only as a
tie-break
([ADR 0011](../adr/0011-resolve-list-sorting-in-listpaginator-rather-than-knp-sortable.md))
— so clicking any header still re-orders the whole list and active-first
decides only ties. No `SORT_MAP` entry, no sortability flag, no template
change. The other caller, `findAllOrderedByName()`, feeds only
`ReportMetricsCalculator`'s counters, where order is irrelevant.

The Status column's own sort was the thing to check, and it behaves:
`?sort=status` now emits `ORDER BY v.isActive ASC, v.isActive DESC,
v.lastName ASC, v.firstName ASC`. The duplicate term is inert — SQL
settles on the first key — and it is the same harmless duplication
`?sort=name&direction=desc` has produced since ADR 0011, so
`applySort` needed no de-duplication. Three DQL strings in
`ListPaginatorTest` grew the term; one new functional test asserts an
active volunteer outranks an inactive one who sorts ahead of her by name.

## 2026-09-05 — `next-steps.md` cleaned back to forward-only, and the rule moved where agents read it

A re-read of [`next-steps.md`](next-steps.md) against
[`README.md`](README.md)'s own rule found the file had drifted: 449 lines,
of which roughly 130 were retrospective and one whole item was stale
enough to be actively misleading.

**What was wrong:**

- **Item 2, "Then do the first deployment"** — domain, server bootstrap,
  `deploy.env`, backup cron and the restore drill — was fully done as of
  2026-09-05, and item 0 said so ten lines above it. A session reading
  top-to-bottom would have redeployed. Only the "whose name is the domain
  in" paragraph survived.
- **The header contradicted the body**: it claimed item 0 was "down to the
  restore drill and the cutover" while the body recorded the drill as
  passed.
- **Three retrospective preambles** ("Open work", the fixtures section,
  item 0's first paragraph) duplicated `done.md` entries that already
  existed.
- **A 35-line "Known conventions to not violate" section** violated
  `README.md`'s "`AGENTS.md` stays stateless on purpose — it documents
  stable facts and conventions". It even admitted the duplication in its
  own heading. Three of its bullets turned out to exist *only* there —
  the bare-`docker run` CI gotcha, `--entrypoint php`, and
  `ActivityFactory`'s midnight dates — so they were moved into `AGENTS.md`
  rather than deleted.
- **Two research sections** (monkey testing, usage analytics — 132 lines,
  30 % of the file) were pre-decision narrative, which by this repo's own
  rule belongs in `docs/brainstorm/`. They became
  [`05-exercising-the-app-and-the-panther-question.md`](../brainstorm/05-exercising-the-app-and-the-panther-question.md)
  and
  [`06-usage-analytics-cockpit.md`](../brainstorm/06-usage-analytics-cockpit.md),
  each fitted with the four sections that folder's README requires, and
  `next-steps.md` now links to them in four lines.

**The root cause, and the actual fix.** The rule was correct and complete
— in [`docs/project/README.md`](README.md), a 38-line file no session ever
opens. In `AGENTS.md`, the file loaded into every session, the
next-steps/done split appeared only as an annotation on the directory map,
and the "What's next" pointer sat on the last line, phrased as a
reference rather than an instruction. Nothing said *read this at the
start* or *remove it when you finish*. So the half that was prescribed
(ADRs, `done.md`) kept working, and the half that was merely implied (the
purge) drifted.

`AGENTS.md` now opens with a **Working rhythm** block, immediately after
the intro and before "Decision capture": read `next-steps.md` first,
remove the item when it's done, ADR-or-`done.md` but not both, narrative
goes to `docs/brainstorm/`, and conventions live in `AGENTS.md` and are
not copied into `next-steps.md`.

`next-steps.md`: 449 → 205 lines, no retrospective content, no stale item.
The ADR side of the process needed nothing — 16 records, index current,
0007 correctly marked as partially superseded by 0016.

**One mechanical guard, because the instruction alone is what already
drifted.** `.githooks/pre-commit` now prints a non-blocking warning when a
staged `next-steps.md` passes 250 lines. Accumulation *is* the failure
mode — history cannot be added without making the file longer — so a
`wc -l` catches it with none of the false positives a past-tense word
grep would produce ("the restore drill passed" and "nothing has been
sent" are both legitimate forward-looking sentences). It warns and exits
0; a genuinely large new item is allowed through. The file is 205 lines,
so there is ~45 lines of headroom before it speaks.

**And `docs/brainstorm/` is deliberately *not* read at session start.**
It is 55 KB against `next-steps.md`'s 11 KB, and four of its six files
describe decisions already locked into ADRs and shipped — a dead-to-live
ratio that only worsens, since the folder is immutable and append-only.
`next-steps.md` is the index; a brainstorm file is opened when its item is
picked up, via the link the item carries. Reading the folder wholesale
would pay a growing cost for a shrinking payload.

## 2026-09-05 — First real deployment: the pilot is live on GandiCloud VPS

`srv-mikono` — GandiCloud VPS V-R1, Debian 13 trixie, Paris SD6 — was
provisioned on 2026-09-04 and deployed on 2026-09-05, serving
`https://deploy.mikono.guilloux.org` with **no real data on it**. Machine
specifics are in the gitignored `server.local.md`; this entry records
what it settled.

**All five things [`next-steps.md`](next-steps.md) item 0 said could only
be tested on a real machine now pass**, and none of them needed a second
attempt:

- **ACME certificate issuance** — Let's Encrypt, valid 2026-09-05 to
  2026-12-04. Which also proves **port 80 is reachable from outside**,
  since HTTP-01 could not have completed otherwise.
- **HTTP/3 on 443/udp** — Caddy advertises `alt-svc: h3=":443"`, and
  Chrome negotiated `h3` on the second load. So **Gandi does not filter
  UDP 443** — question 4 of the five in `hosting-plan.md` §5, answered by
  measurement rather than by a sales desk.
- **DNS** and **the Docker/UFW interaction** — the latter harmless
  exactly as `deployment-plan.md` §3 predicted.

The image pulled and started clean: `linux/amd64`, 583 MB, healthy in
7.9 s, migrations applied by the entrypoint. The login page renders
**styled** (`tailwindcss v4.3.3`, 27 KB, versioned by AssetMapper), which
is the check that catches a missing `tailwind:build` in the image.

**Three runbook defects the real machine exposed**, all fixed in
[`deployment-plan.md`](deployment-plan.md) §3:

1. **You do not log in as root on a cloud image.** Gandi's Debian admits
   `debian` with passwordless sudo, and root's `authorized_keys` wraps
   the key in a forced command. §3's step 1 copied *root's*
   `authorized_keys` to the `deploy` user — which would have carried that
   forced command across and locked `deploy` out, on a box whose password
   authentication the next step disables. The key now comes from the
   admin user's file, with a verification line after it.
2. **Never `sed` `/etc/ssh/sshd_config`.** It begins with
   `Include /etc/ssh/sshd_config.d/*.conf`, and OpenSSH keeps the *first*
   value it obtains — so a cloud image's `50-cloud-init.conf` wins and the
   sed silently changes nothing. Replaced by a `01-mikono.conf` drop-in
   plus `sshd -T` to assert the effective config rather than the edit.
   (This image ships no cloud-init drop-in, so the hazard did not bite
   here — the fix stands anyway.)
3. **Step ordering.** `usermod -aG docker deploy` in step 1 needs a group
   that step 5 creates. Recorded rather than renumbered.

Two additions the 1 GB plan forced: a **2 GB swapfile** (951 MB usable
and no swap at all — FrankenPHP in worker mode with a 256 MB opcache
leaves nothing for an image pull, and those get OOM-killed rather than
slowed), and the concrete Docker apt-repository steps in place of a
pointer to docs.docker.com.

**[`scripts/deploy.sh`](../../scripts/deploy.sh) is new**, and passed its
first run by being that run. It is §6's three commands plus the two
things a human gets wrong: it always passes both compose files and
`--env-file`, and it **backs up before pulling** — §6 says to back up
before any deploy carrying a migration, and nobody reliably remembers
which those are. It also creates the first admin account, but **only when
the database holds no users at all**, so it can never reset a password
changed later from inside the app. It deliberately does not roll back on
failure: a migration is not reverted by rolling the image back, so an
automatic rollback would sometimes leave a new schema under old code.

Deploying from CI over SSH was considered and rejected — it needs a
GitHub secret that is root-equivalent on the server, and would let any
commit to `main` reach production unattended, on the machine holding the
only copy of the volunteer database. At one maintainer, a deploy is a
decision, not a trigger.

**Backups and the restore drill, same day.** Three more things the
minimal cloud image did not provide, all fixed in §7: `cron` was not
installed at all; `/opt/mikono/backups` did not exist, so cron's own
`>> backup.log` redirect would have failed *before* the script that
creates the directory ever ran; and the clock was `Etc/UTC`, making the
crontab's "02:15 EAT" comment wrong by three hours — the host timezone
is now `Africa/Nairobi`, matching the `date.timezone` the app already
uses.

**The drill passed**, with the marker test §7 insists on: an account
created *after* the backup was gone after the restore, which is the only
thing that distinguishes a real drill from a restore that changed
nothing. The entrypoint logged `Already at the latest version` rather
than replaying migrations. Two findings went back into §7: the restore
used `debian:13-slim`, which **had to be pulled mid-restore** — a
restore must not depend on a reachable registry, so it now uses the
app's own image, already on the machine; and `docker compose exec -T`
**consumes stdin**, so a drill script piped into `ssh bash -s` had the
console command silently swallow the rest of the script and skip every
remaining step with no error.

**What this deliberately does not settle:** the box is in Paris, and the
Kenya-versus-France question stays open until real data goes on it
(`next-steps.md` item 1). Every backup still sits on the same disk as
the database it protects — the encrypted off-site copy is the one piece
of §7 still missing.

## 2026-09-04 — Domain settled: `mikono.guilloux.org`, no purchase

`hosting-plan.md` §3 had DuckDNS as the way to get a real certificate
without paying a registrar, and §6 carried the domain as an open
decision. Both are resolved more cheaply than either assumed: the
maintainer already owns **`guilloux.org`**, DNS at Gandi.net, so the
name is two A records and no money.

- `deploy.mikono.guilloux.org` — the throwaway the production box is
  *brought up* on, so Let's Encrypt's five-duplicate-certs-per-week
  budget is not spent on the real name while the first deploy is still
  error-prone ([`next-steps.md`](next-steps.md) item 0).
- `mikono.guilloux.org` — the real one. The cutover is an *addition*,
  not a re-point: same IP, so no propagation window and no TTL to lower
  first. Create the record, change `SERVER_NAME`, redeploy, delete the
  `deploy.` record.

DuckDNS is kept in §3 as a labelled fallback rather than deleted. What
this does **not** settle is whose name it is: `guilloux.org` is the
maintainer's, not UCESCO's, which is a governance dependency invisible
until the day it matters. §6 now says so, and a UCESCO-held `.co.ke` —
a few hundred shillings against the ~$275/year hosting bill — is the
coherent end state once the app is theirs rather than a pilot.

## 2026-09-04 — Hosting shortlist verified; the cheap candidate is probably not in Kenya

[`hosting-plan.md`](hosting-plan.md) §5 carried prices that had "not been
verified against the providers' own pages". They are now, and the
verification changed the decision rather than confirming it.

**HostPinnacle SM-VPS 1 — 1,100 KSh/month for 4 vCPU / 6 GB — does not
say where the machine is**, and that price is five to ten times cheaper
per GB of RAM than every provider that does name Nairobi. The providers
selling both locations are explicit about the gap: Truehost charges
788 KSh for 2 GB in Europe/USA against 2,800 KSh for 2 GB in Nairobi;
Hostnali, 1,480 KSh for 8 GB international against 4,360 KSh for 2 GB in
Nairobi. §5 had used HostPinnacle's spec as evidence that in-country
hosting is cheap enough to skip the 1 GB minimum. It is not evidence of
that. "Which datacentre is this plan physically in?" is now question 1
of five, because it is the same question as §5's data-residency
argument asked about a price.

**Two providers were added to the shortlist**: Lineserve (Nairobi
`ke-1a`, per-unit pricing so the box can be sized to §2 exactly,
on-demand snapshots and scheduled backups published) and Hostnali
(Nairobi, KIXP-peered, KVM and Docker support stated on the page). Both
answer more of the five questions on their own pages than either
original candidate does.

**The real Nairobi cost of the §2 recommended 2 vCPU / 2 GB box is
2,600–3,000 KSh/month plus VAT — roughly $260–290/year**, not the
~$100/year assumed elsewhere in these documents. Affordable, but worth
naming to UCESCO before committing; it also makes the `.co.ke` domain
argument stronger, since a few hundred shillings against $275 is
rounding error.

The five questions are now drafted as one sendable email in
[`provider-questions.md`](provider-questions.md). Nothing has been sent
and no provider is chosen — that is still
[`next-steps.md`](next-steps.md) item 1.

## 2026-09-04 — CI is green, for the first time since it was added

[ADR 0010](../adr/0010-build-in-ci-and-deploy-by-image-pull.md) made
`ci.yml` the quality gate "somewhere it cannot be skipped"; it had been
red on every run since. It now passes: quality clean, 194 tests, 844
assertions. The deploy is no longer gated on it.

Found by replicating CI's exact `docker run -v "$PWD:/app"` against a
clone with no `var/` and no `assets/vendor/` — none of it reproduces
under `docker compose exec`. Three causes, plus one real bug they hid:

1. **`composer install --no-scripts` skipped `importmap:install`**, so
   `assets/vendor/` was never populated. The flag's comment reasoned that
   "the image already ran post-install-cmd" — true, and irrelevant: the
   bind mount lands *on top of* the image's own `/app`, hiding everything
   that build wrote outside `vendor/`. Dropping the flag fixes it.
2. **`var/tailwind/` held no built stylesheet**, so AssetMapper could not
   resolve `@import "tailwindcss"` out of `assets/styles/app.css`. A
   `tailwind:build` step now runs before the tests, for the same reason
   the prod builder stage in the `Dockerfile` already has one.
3. **`var/data/` did not exist**, so SQLite could not create the database
   file and the entrypoint's readiness check failed. `mkdir -p var/data`.

**The memory limit was a symptom, and `next-steps.md` was right to
forbid raising it.** Either of the first two causes makes every page
rendering `base.html.twig` return a 500, and Symfony's exception pages
are big enough that `dom-crawler` exhausts 128 MB partway through the
suite — surfacing as `Premature end of PHP process` in whichever test
happened to be running (hence the wandering culprit: `ReportControllerTest`
one run, `UserControllerTest` the next). With the assets present the
suite peaks at 95 MB. `memory_limit` was never touched.

**The bug underneath.** With the suite finally running end to end, one
genuine failure remained: `ActivityFactory` dated activities with
faker's time component, but `Activity::$date` is a `date_immutable`
column that drops it on the way to SQLite. A just-created entity
therefore disagreed with its own hydrated row — and since `/reports`
computes `Planned` as `mostRecent > today` against midnight, any
activity faker happened to date *today* got badged `Planned` on the
first request and not on the second. 4 of 15 runs failed before,
0 of 25 after normalising the factory to `->setTime(0, 0)`. Not a CI
problem at all; CI just ran often enough to catch it.

## 2026-09-03 — The partner-organization field appears only when it applies

`next-steps.md` had this down as "needs light JS or a LiveComponent". It
is light JS: `assets/controllers/partner_field_controller.js` hides the
partner-organization row unless Ownership is Partner, and sets `required`
on it while it is shown. A LiveComponent would be a server round-trip to
show and hide a div.

**Nothing about the rule moved.** `Project::validatePartnerOrganizationName()`
already enforced it and its test already existed; this is the hint, not
the guard. That is also why the field ships *visible* and the controller
hides it on connect rather than the markup shipping it hidden — with
JavaScript off the form still works, the field is simply always there and
its help text ("Required if this is a partner project") is exactly right.
For the same reason the form option stays `required: false`: making it
required server-side would give the label its asterisk, but would also
stop a no-JS reader saving a UCESCO-owned project.

Two supporting changes:

- The theme's `form_row` now honours `row_attr`, which it had been
  discarding along with the label's `for`. That is what lets a field carry
  a Stimulus target without `_form.html.twig` rendering every row by hand.
- The value the controller compares against is passed from
  `ProjectOwnership::Partner->value` through the form's `attr`, so the
  enum's backing string is not repeated in JavaScript. The form's width
  class moved there too, since `form_start(form, {attr: …})` would
  otherwise replace the wiring.

The controller also clears the input when it hides it: a name typed
before switching to UCESCO-owned would otherwise be saved on a project
with no partner, and the server rule only checks the partner case.

One functional test holds the wiring — controller attached, select
reporting changes, row findable, value coming from the enum. The show and
hide themselves are Stimulus, so they were verified in a real browser
instead.

## 2026-09-03 — Expanded choices go inline, and every label gets its `for` back

`next-steps.md` had the five stacked escort checkboxes down as a styling
annoyance. It was, but the cause was a real defect one level up.

The theme's `form_label` override had dropped the base theme's
`label_attr.for`, so **no label anywhere in the app was associated with
its input** — none clickable, none announced. It also emitted a second
`class` attribute after the caller's and relied on browsers honouring the
first, which worked but made the hardcoded `block` impossible to remove
for the choice children that need to sit inline. Fixing `form_label`
fixes every field, not just Escort; compound fields (the Duration and
Escort groups themselves) still get no `for`, since they label a
container rather than an input.

With that fixed, `choice_widget_expanded` renders each option as an
input/label pair inside its own flex item, wrapping horizontally. Both
activity forms lose four rows of height: Duration and Escort are one line
each. `radio_widget` also picked up the `h-4 w-4` sizing the checkboxes
already had — radios were rendering with no class at all.

## 2026-09-03 — The delete guard is visible before it fires

`next-steps.md` asked for the volunteer/project delete-guard rule to be
surfaced *before* a blocked delete, not only as a flash afterwards. Both
indexes now render Delete as inert on rows with logged activity, with the
guard's own sentence as the tooltip, plus a note above the table saying
the rule in words.

- **The server guard did not move.** `delete()` still counts and still
  refuses; the index only reads the same rule ahead of time. The two
  existing "delete is blocked" tests now reach it the way a real reader
  would — a page rendered *before* the activity existed, then submitted —
  which is a better test than the old one and documents why the
  controller check stays.
- **One sentence, one place.** Each controller grew a private
  `guardReason()` used by both the tooltip and the flash, so the warning
  and the refusal cannot drift apart.
- **One query, not twenty-five.** `countReferencingActivitiesFor()` on
  both repositories returns counts keyed by id for a whole page.
  Entities with no activities are absent rather than zero, so callers
  read it with `?? 0`.
- `RowActions` gained `disabledReason`: an action carrying it renders as
  an `aria-disabled` span with the reason in `title` *and* in `sr-only`
  text, since a non-interactive element takes no focus and a tooltip
  alone reaches nobody else. The note above the table is what actually
  explains it to a keyboard user — that is why both exist.

The note's count is page-scoped and says so ("on this page"), because it
comes from the same single query that builds the rows; a roster-wide
figure would be a number nothing measured.

## 2026-09-03 — The Reports breakdowns tag what hasn't happened yet

The last of the five mockup-5 findings: a future-dated "Most recent"
cell now carries a `Planned` pill, the way the Activities cards, the
home screen's tomorrow roster and the "incl. N planned" tile already do.

**`ActivitySummaryCalculator` did not need to change**, contrary to what
`next-steps.md` predicted — and that is the finding worth keeping. The
calculator already reports each bucket's latest date; comparing it to
today adds no domain knowledge, only a label this one view draws. So the
boolean is derived in `ReportController::toRows()`, which now takes the
`$today` the KPI tiles were already computing, and the class inside the
Infection scope is untouched. The planned integration tests were not
written for the same reason: there is nothing new in `src/Report/` to
test, so the coverage is functional, in `ReportControllerTest`.

The one shared-component change is
[`DataTable`](../../src/Twig/Components/DataTable.php), which grew an
optional per-row `badges` map — column key => badge label, drawn as a
pill after that cell's text. Keyed by column so a badge lands on the
cell it qualifies, and deliberately *not* concatenated into the cell
string: `cells` stay the plain formatted value, so sorting,
`number_format()` and the tests that match a cell by its text are all
unaffected. Additive and null-safe — the other six lists pass no
`badges` and render exactly as before. This is the seam `next-steps.md`
names for cross-cutting list behaviour, so the next list-wide tag
(Inactive, say) has somewhere to go.

Two details that are easy to get wrong:

- **The badge carries print variants** (`print:border print:text-slate-700`).
  Browsers drop background colours on paper by default, so without a
  border the pill would simply vanish from the print panel — which
  renders both breakdowns in full and therefore gets badges too.
- **Today is not planned.** The boundary is `> $today`, matching the
  Activities index and the KPI tile, and a test pins it.

Seven functional tests in
[`ReportControllerTest`](../../tests/Functional/ReportControllerTest.php)
cover both tabs, both print tables, the today boundary, a bucket mixing
past and future dates (the badge follows "Most recent", not the bucket),
and that unbadged rows on the same page stay unbadged. Verified visually
against the dev fixtures as well: four badged rows, matching the
"incl. 4 planned" tile above them.

## 2026-09-03 — A test now holds the Nairobi day boundary

`next-steps.md` hosting item 5: `date.timezone = Africa/Nairobi` in
[`frankenphp/conf.d/10-app.ini`](../../frankenphp/conf.d/10-app.ini) was
the only thing making the home screen's rosters resolve
`new \DateTimeImmutable('today')` to the Kenyan calendar date, and
nothing failed if it reverted to UTC — the app would keep passing every
test while showing *yesterday's* roster between 00:00 and 03:00 EAT,
which is exactly when a VM checks the schedule before an early start.
[`tests/Integration/Report/RosterDayBoundaryTest.php`](../../tests/Integration/Report/RosterDayBoundaryTest.php)
now holds it: five tests, three of which fail under
`php -d date.timezone=UTC` (verified).

The design point worth keeping. None of the four `'today'` call sites
takes an injectable clock, and adding one was more change than this
warranted, so the test uses a private `todayAt(instant)` stand-in —
wall-clock date in `date_default_timezone_get()`, truncated to midnight,
which is what `'today'` does. Two things keep that from being circular:
it reads the ambient default timezone rather than naming Nairobi, so it
moves when the setting moves; and a separate test asserts the stand-in
agrees with a real `new \DateTimeImmutable('today')`, so it fails if the
two ever diverge. The rosters are then built through the real
`RosterBuilder` against seeded activities on both adjacent days, so the
assertion is on the schedule the VM would actually see, not on a date
string.

One caveat is recorded in the test's docblock: `10-app.ini` is copied
into the image rather than bind-mounted, so an edit to it only reaches
this test after a `docker compose build php`.

## 2026-09-03 — The pre-production rehearsal drops its second server

`next-steps.md` item 0 required the runbook to be exercised end to end on
a disposable Hetzner box before UCESCO was contacted. Reviewed and
narrowed: the box bought a *rehearsal* and a *control variable* — a
server known-good, so any failure had to be the runbook's — and only the
first is worth a second server.

- The rehearsal is now a **local dry run of the production stack**,
  [`deployment-plan.md`](deployment-plan.md) §10: both compose files, a
  separate `-p mikono-dryrun` project name, `SERVER_NAME=localhost`. It
  covers the GHCR pull, migrations onto an empty volume, whether the
  image really contains a built Tailwind bundle, and — the reason it
  exists — the §7 restore drill, whose Compose volume name and
  `chown 33:0` step had never been observed to be right.
- What needs a real server (ACME issuance, port 80 from outside, HTTP/3
  on 443/udp, DNS, the Docker/UFW iptables interaction) happens on the
  production box, brought up on **a DuckDNS hostname, not the real
  domain**, with no real data. That protects Let's Encrypt's
  duplicate-certificate budget — five per week per hostname — while
  mistakes are still likely, which is the one failure in the sequence
  that trying again does not fix.
- **The control variable is genuinely lost**, and it is written into
  `hosting-plan.md` §6 rather than glossed: the first real deploy now
  debugs the runbook and the provider at once. Judged acceptable because
  every provider-specific surprise behind §5's four questions surfaces on
  the Nairobi box either way, so the second server only ever separated
  those two unknowns for the failures the local dry run already catches.

The `-p` flag is not incidental: [`compose.yaml`](../../compose.yaml)
declares its volumes unqualified, so a dry run without it attaches the
production container to the dev `mikono_db_data` volume and the restore
drill overwrites the development database.

### And then it was actually run, the same day

The dry run above is not a plan — it was executed on 2026-09-03, on an
arm64 macOS host, against the CI image of 2026-09-02. **The runbook was
substantially right**, which is the useful finding: nothing about the
deployment shape needed rethinking. Confirmed for the first time, all of
it previously only asserted:

- The **GHCR pull is anonymous** (no credentials cached), so the package
  is genuinely public — the one prerequisite `deployment-plan.md` §5
  does not set up a token for.
- **Seven migrations applied to an empty `db_data` volume** and the
  container reported healthy on first boot, in `env: prod`.
- **The image really contains a built Tailwind bundle** — ~27 KB of CSS
  served 200, not a `<link>` pointing at a 404. This is the exact defect
  [ADR 0010](../adr/0010-build-in-ci-and-deploy-by-image-pull.md) exists
  to prevent, now observed from outside the image rather than trusted.
- **A freshly pulled production image is empty**: zero volunteers,
  projects and activities. Foundry being `require-dev` is what stops the
  August roster reaching a public server, and that now has evidence.
- **The whole §7 restore drill worked as written** — volume name,
  `chown 33:0`, restart. Proved properly, by creating a user *after* the
  backup and confirming it was gone afterwards. The entrypoint reported
  "Already at the latest version" rather than replaying migration 1 onto
  live tables, which is the 2026-09-01 failure further down this file.

Four corrections went back into `deployment-plan.md`:

1. **The `export COMPOSE="…"; $COMPOSE pull` shorthand is a bash-ism.**
   It relies on word splitting of an unquoted expansion, which zsh does
   not do — and zsh is the default shell on macOS, where §10 runs. It
   fails as `command not found: docker compose -p …`. Harmless on the
   server (bash), so §2 flags it and §10 uses a function instead.
2. **An arm64 host needs `DOCKER_DEFAULT_PLATFORM=linux/amd64`**, since
   the published image is amd64-only. It runs fine emulated — which
   proves nothing about a server, and `next-steps.md` item 0 says so.
3. **Login cannot be scripted with `curl`.** Stateless CSRF
   (`config/packages/csrf.yaml`) ships the form with the literal
   placeholder `value="csrf-token"` for Stimulus to replace, so a
   scripted POST gets 400 and burns one of the five attempts
   `login_throttling` allows per 15 minutes. The production image has no
   Panther or Chromium either. The workaround, now in §10: run the *dev*
   image as a sibling container on the dry-run network and point
   `scripts/panther-screenshot.php --base-url=http://php` at it, using
   the `php:80` site `compose.yaml` already defines.
4. **The restore drill did not remove stale SQLite sidecar files.** A
   clean `down` leaves none, so the drill passed — but a crashed
   container can leave a `-journal`, which SQLite would then replay onto
   the file just restored. §7 grew a step.

`.gitignore` also gained `/deploy.env*`, outside the Flex-managed
recipe block: §4 and §10 both write a file holding a real `APP_SECRET`
into the working directory, and this repository is public.

## 2026-09-03 — The test suite is repeatable again: login throttling isolated in test

`next-steps.md` recorded that running the suite three or four times over
started failing
`SecurityControllerTest::correctCredentialsAuthenticateAndLandOnTheHomeScreen`,
with `cache:pool:clear --all --env=test` as the workaround. Fixed in one
line of configuration, but the mechanism is worth keeping so it isn't
rediscovered:

- `login_throttling` (5 attempts / 15 minutes, `security.yaml`) stores its
  counters in `cache.rate_limiter`, which the framework defines as a child
  of `cache.app` — real files under `var/cache/test/pools`. `cache.yaml`
  was untouched boilerplate, so that default stood, and nothing in
  `tests/bootstrap.php`, `phpunit.dist.xml`, or any test reset it.
- The key is `hash_hmac('sha256', $username.'-'.$clientIp, %container.build_hash%)`,
  so it is **stable across runs** unless the container is rebuilt, and
  every functional test shares `127.0.0.1`.
- `AbstractRequestRateLimiter` is *peekable*, so `LoginThrottlingListener`
  consumes a token only on **failed** login and **never resets on
  success**. `wrongPasswordShowsAnErrorAndDoesNotAuthenticate` therefore
  added exactly one token per run to the `vm@example.org` bucket, and the
  fifth run inside the window threw before
  `correctCredentialsAuthenticateAndLandOnTheHomeScreen` — declared right
  after it, same username — ever reached a password check. The per-IP
  global bucket (limit 25, +3 per run) was the same bug on a longer fuse.
  Reproduced exactly: by run 7 the suite showed three failures, including
  "Too many failed login attempts, please try again in 13 minutes."

The fix is a `when@test` block in
[`config/packages/cache.yaml`](../../config/packages/cache.yaml) pointing
`cache.rate_limiter` at `cache.adapter.array`. Overriding the name works
because `FrameworkExtension::load()` registers cache pools *after* the rate
limiter's own definition and ends with `setDefinition()`. Verified with
`debug:container cache.rate_limiter --env=test` (now `ArrayAdapter`) and
five consecutive full-suite runs, all `OK (175 tests, 767 assertions)`.

**Known consequence, deliberately accepted:** throttling is now *inert*
in the test environment, not merely isolated. Every cache pool is tagged
`kernel.reset` and `ArrayAdapter::reset()` clears the array, so the
services resetter empties the counters at each request boundary of the
test client — `$client->disableReboot()` does not prevent it. A
behavioural throttling test was written, failed for exactly this reason,
and was dropped rather than papered over; the alternative (a filesystem
pool cleared once per run from the bootstrap) was rejected because it
reintroduces the same intra-run coupling in miniature. Throttling is
unchanged in dev and prod. Don't write a test asserting login throttling
fires — it can't, and the reason is commented in `cache.yaml`.

Unrelated but found while verifying, and worth knowing: the dev container
had been crash-looping. `foundry:load-fixtures` resets the schema with the
schema tool, which empties `doctrine_migration_versions`, while the
entrypoint runs `doctrine:migrations:migrate --all-or-nothing` on every
boot — so it replayed migration 1 onto live tables and failed with `table
"user" already exists`. Repaired non-destructively with
`doctrine:migrations:version --add --all` after `doctrine:schema:validate`
confirmed the schema was already in sync. If it recurs after loading dev
fixtures, that is the fix — not a rebuild.

## 2026-09-01 — Hosting docs: three gaps closed, one recommendation held

A second opinion on [`hosting-plan.md`](hosting-plan.md) arrived arguing
for Vultr Johannesburg, Hetzner, AWS Cape Town, or DigitalOcean. It was
reasoning from latency and had not read §5, where latency is explicitly
the *weaker* argument and Kenya's Data Protection Act 2019 is the
deciding one — so every option it ranked first is one the plan already
ranks second or third. **The recommendation stands unchanged:** a KVM VPS
in Nairobi, shortlist HostPinnacle and Truehost, pending the measurements
§5 still asks for. What it did surface was three things the docs had not
written down:

- **The published image is amd64-only** — §2 claimed "x86_64 or arm64",
  true of the source but not of the artifact. `build-image.yml` passes no
  `platforms:` to `docker/build-push-action`, so an AWS `t4g.*` Graviton
  instance — exactly the cost-efficient choice someone would reach for —
  cannot start the container. §2 now says x86_64 and explains what an
  arm64 host would cost to enable.
- **An off-site backup inherits the residency question.** The free-egress
  defaults (R2, B2) have no Kenyan region, and that copy is the entire
  volunteer database in one file. `deployment-plan.md` §7 already said to
  choose the destination on residency grounds; §4 of the hosting plan now
  says so too, where the backup design is actually described.
- **UFW does not gate the container.** Docker publishes ports through its
  own iptables chain, consulted before UFW's INPUT rules, so the firewall
  block in `deployment-plan.md` §3 was not doing what its position in the
  runbook implies. Harmless as configured — 80 and 443 are meant to be
  open — and now annotated rather than silently misleading.

The §5 ranking gained named providers for its second choice (Vultr
Johannesburg, AWS `af-south-1`), so the fallback is actionable if neither
Kenyan candidate clears the four questions.

## 2026-09-01 — The dev dataset is the VM's real August

`AppStory` no longer generates anything. The whole dev and demo dataset
— 15 volunteers, 5 escorts, 13 sites, 90 activities — is transcribed
from a month of Edna's own WhatsApp roster messages (03/08 → 01/09/2026)
into [`docs/fixtures/rosters.yaml`](../fixtures/rosters.yaml), read by
`App\Fixture\RosterArchive`. The rule and its privacy boundary are
[ADR 0012](../adr/0012-seed-fixtures-from-the-real-whatsapp-roster-archive.md);
this entry records what the ADRs don't.

- **The real data caught two model gaps in the first hour.** The rosters
  of 30 and 31/08 read "Accompanied by Edna and Sam", which a single
  `ManyToOne` escort could not hold —
  [ADR 0013](../adr/0013-record-every-escort-on-an-activity.md), now a
  `ManyToMany` with a migration that carries existing escorts across.
  And every volunteer in every roster is a first name only, which a
  `NotBlank` surname could not hold —
  [ADR 0014](../adr/0014-make-a-volunteers-last-name-optional.md). Both
  had survived to "v0.1 feature-complete" behind generated fixtures that
  could not contradict them.
- **The raw exports are gitignored** (`docs/fixtures/*_dumps.txt`) and
  the committed extract carries no sponsored child, donor, or contact
  detail. This repo is public; the exports name minors with their school
  and grade.
- **The extract is maintained by hand, and a test guards it.**
  `tests/Integration/Fixture/RosterArchiveTest.php` fails if a roster
  names someone not declared at the top of the file, if a site has no
  volunteers, if the today/tomorrow anchors go missing, or if the
  two-escort roster behind ADR 0013 ever disappears from the archive.
  The transcription rules it can't check are written down in
  [`docs/fixtures/README.md`](../fixtures/README.md).
- **Three fields are documented defaults, not archive data**: duration
  (always a half day — the rosters never state one), `loggedBy` (the one
  admin account), and the anchoring of the last two archive days onto
  today/tomorrow so the home screen's roster panels aren't empty. Said
  out loud in the ADR and the fixtures README rather than hidden in the
  story class.
- **The dev database's migration history was broken** — the schema
  existed but `doctrine_migration_versions` was empty, so
  `doctrine:migrations:migrate` failed on "table user already exists".
  Fixed by marking the six existing migrations as applied
  (`doctrine:migrations:version --add`) before running the new one; the
  schema then validated clean. Worth knowing if another checkout does
  the same.
- **The roster's escort line now reads the way Edna writes it** —
  "Accompanied by Edna and Sam", not "Edna, Sam". `RosterGroup::escortLine()`
  joins the last pair with "and" and feeds both the home screen panel and
  the WhatsApp preview text, which exist to be copied into the group
  verbatim.
- Verified end to end: 175 tests green (7 of them new), `composer
  quality` clean (PHPStan max, PHPat, cs-fixer, audit), and the home
  screen screenshot shows the real roster — "Peggy Lucas school ·
  Daphne, Marco · Accompanied by Edna and Sam".

## 2026-09-01 — Sortable columns on all seven list views

Every column header on the six CRUD indexes and both `/reports`
breakdowns is now a link: ascending on the first click, descending on
the second, with the active column showing its direction. The mechanism
is
[ADR 0011](../adr/0011-resolve-list-sorting-in-listpaginator-rather-than-knp-sortable.md)
— our own sort resolution in `App\Pagination\ListPaginator`, with Knp's
sortable support switched off — so this entry records only what the ADR
doesn't.

Four things worth knowing:

- **The design in `next-steps.md` was followed with two deviations**,
  both found by checking the vendor code rather than its README.
  Sortability lives *only* in each controller's `SORT_MAP`, not also as
  a flag on the column definition, so the two can't drift; and Knp's
  sorting is disabled by passing `SORT_FIELD_PARAMETER_NAME => null`
  rather than an unused-looking parameter name, which would still be
  forgeable by hand in the URL bar.
- **The boolean column is `isActive`, not `active`.** Every Status
  column maps to `v.isActive` / `p.isActive` / `e.isActive` /
  `u.isActive`. `v.active` would have been a silent DQL error on four
  views at once.
- **Volunteer's `name` maps to two fields.** `getFullName()` has no
  single column behind it, so the map holds `['v.lastName',
  'v.firstName']` and both flip together — which is why `applySort()`
  takes a list of fields per key rather than one.
- **Doctrine echoes the ORDER BY direction verbatim**, so `applySort()`
  uppercases it on the way into DQL. Without that the generated query
  reads `ORDER BY v.isActive asc, v.lastName ASC` — valid, but a
  needless inconsistency with every repository's own ordering.

Verified beyond the 51 new tests: `/volunteers` sorted by Status pages
without repeating a row (the tie-break), the Activities mobile card list
sorts through its own select, `/reports` sorted by Most recent orders
the whole list with empty cells last, and the print panel ignores the
sort entirely.

## 2026-09-01 — Reports tabs + unified pagination across every list view

Slice 2 of mockup 5, and the last of the five validated 2026-08-28
screen designs to ship. The mechanism was decided ahead of the code in
[ADR 0009](../adr/0009-adopt-knppaginatorbundle-for-list-pagination.md)
— KnpPaginatorBundle for the windowing math, our own Tailwind markup,
rendered through `DataTable` — so this entry records only what the ADR
doesn't.

What landed: `/reports`' two breakdowns became tabs over one shared
table region (`?tab=volunteer|project`), and all seven list views (six
CRUD indexes plus Reports) gained a page-size selector and windowed
`‹ 1 … 32 33 34 … 66 67 ›` controls. `App\Pagination\ListPaginator` is
the single place `page` and `perPage` are parsed; `DataTable` grew
`pagination` and `withActions` props; the Reports template lost its
hand-rolled `summary_table` macro in favour of `DataTable`.

Five things worth knowing that aren't in the ADR:

- **ADR 0009 predates the Escort CRUD area** (commit `62f608f`). Read
  its "five CRUD lists / six list views" as "six CRUD lists / seven
  list views". The decision itself is unchanged, so this is recorded
  here rather than as a superseding ADR.
- **`perPage=all` maps to a finite ceiling** (`ListPaginator::ALL_PER_PAGE`,
  100 000), not 0 or `PHP_INT_MAX`: the bundle divides by the limit to
  get the page count, so 0 is a division by zero, and a bigint `LIMIT`
  is dialect-fragile.
- **Bad input never 404s.** An unknown `perPage` falls back to 25, a
  `page` below 1 clamps to 1, a `page` past the end serves the last
  page. Note that `InputBag::getInt()` could not be used for this — in
  Symfony 8 it *throws* on non-numeric input, which would have made
  `?page=abc` a 400.
- **Print did not regress.** The print-friendly view has always put both
  breakdowns on paper in full, so tabbing the screen would have halved
  it. A `hidden print:block` panel renders both complete tables
  alongside the paginated screen panel, at no extra query — both
  summaries come from one in-memory pass either way. The consequence is
  in `tests/E2E/VolunteerManagerSmokeTest.php`: Panther reads only
  *visible* text, so its `Bright Achievers` assertion now requests
  `/reports?tab=project`.
- **The bundle's `knp_pagination_render()` is not used.** Its render
  helper requires a `TranslatorInterface` this single-locale app doesn't
  have (its skipped contrib recipe would have enabled it), and it only
  contributes `route`/`query` to the template context — both public on
  the pagination object. `PaginationBar` includes
  `templates/pagination/tailwind.html.twig` directly instead, so no
  translation subsystem was added to serve a template with no
  translatable strings.

The windowing math is pinned by
`tests/Integration/Pagination/ListPaginatorTest.php`, which renders the
controls template against a synthetic 67-page pagination and asserts the
exact reviewed sequence at both ends and the middle — including the
empty-list case, where the bundle's page range computes to `[1, 0]` and
would otherwise render a link to page "0". Suite went from 73 tests to
116.

## 2026-09-01 — Production readiness: hosting review and its fixes

A review of `Dockerfile`, `compose*.yaml`, `frankenphp/`, and the app
config, prompted by [ADR 0003](../adr/0003-adopt-docker-frankenphp-symfony-sqlite-tailwind-for-volunteer-manager.md)
having deferred every hosting question out of v0.1. It produced
[`hosting-plan.md`](hosting-plan.md), [`deployment-plan.md`](deployment-plan.md),
and [ADR 0010](../adr/0010-build-in-ci-and-deploy-by-image-pull.md) — and
found two defects that a first deployment would have hit head-on:

- **The production image could not be built at all.** The `Dockerfile`
  ran `asset-map:compile` without ever running `tailwind:build`, and
  `TailwindBuilder::getOutputCssContent()` *throws* when the built CSS is
  missing (strict mode is on outside the `test` env) — a hard build
  failure, not degraded styling. Nobody had seen it because the
  `frankenphp_prod` target had never been built. Fixed by running
  `tailwind:build --minify` before `asset-map:compile`; the production
  image now builds and serves 26 KB of minified CSS.
- **The server ran in UTC while every user is in Kenya (EAT, UTC+3).**
  The home screen's "Today's roster"/"Tomorrow's roster" and the greeting
  resolve `new \DateTimeImmutable('today')` against PHP's `date.timezone`,
  so between 00:00 and 03:00 local time the app showed the *previous*
  day's roster. `date.timezone` is now `Africa/Nairobi` in
  `frankenphp/conf.d/10-app.ini`. PHP bundles its own timezone database,
  so the slim production image needs no `tzdata`.

Also in this pass:

- Panther's Chromium install moved from `frankenphp_base` to
  `frankenphp_dev`. The production *builder* stage inherits from the
  base, so every production build was downloading a browser the final
  image never ships. Both Panther entry points run in the dev container,
  so nothing else changed.
- `symfony/monolog-bundle` added — the app had no logging at all. The
  official recipe's Docker variant already writes production logs to
  `php://stderr` as JSON, which is what `docker compose logs` wants.
- `login_throttling` (5 attempts / 15 minutes) on the `main` firewall,
  via `symfony/rate-limiter`. The login form is the app's only
  internet-facing entry point and had no brute-force protection. Symfony
  surfaces the limit as an ordinary authentication error ("Too many
  failed login attempts…"), not an HTTP 429.
- `scripts/backup-db.sh` — hot backup via SQLite's `VACUUM INTO` through
  `pdo_sqlite`, verified with `PRAGMA integrity_check` before it leaves
  the container. No downtime, and no `sqlite3` binary (the slim
  production image has none).
- `.github/workflows/` — the repository had no CI whatsoever; the only
  quality gate was the local, bypassable pre-commit hook. `ci.yml` runs
  `composer quality` and `bin/phpunit`, and separately proves the
  production target still builds on every pull request. `build-image.yml`
  publishes it to GHCR on `main`.
- `compose.prod.yaml` now carries `DEFAULT_URI`, an `IMAGE_TAG`, and the
  comment explaining why both compose files must always be passed.

**One-off for anyone with an existing checkout:** `10-app.ini` is copied
into the image rather than bind-mounted, so the timezone fix needs
`docker compose build php && docker compose up -d --wait` to take effect
locally.

## 2026-08-31 — Reports dashboard, slice 1 (mockup 5, minus tabs/pagination)

`/reports` was two tables and nothing else. It now opens with four KPI
tiles (Volunteers, Projects, Activities logged, Total days contributed),
a "Top volunteers" recognition card, and a print-friendly view. The two
existing tables are untouched below it — this was purely additive.

Mockup 5 was deliberately split. The tabs, the 25/50/100/All page-size
selector, and the windowed `« 1 2 3 … 66 67 »` controls are **slice 2**:
they pull in KnpPaginatorBundle per
[ADR 0009](../adr/0009-adopt-knppaginatorbundle-for-list-pagination.md),
touch all six index views, and extend `DataTable` — a different blast
radius, worth landing on its own.

New domain code, both under `src/Report/` and therefore inside Infection's
scope (`infection.json.dist` lists the directory):

- `ReportMetrics` — readonly VO carrying the four tile figures plus the
  sub-line figures under them.
- `ReportMetricsCalculator` — counts in PHP from the finders that already
  exist (`findAllOrderedByName()` × 2, `findAllOrderedByDateDesc()`).
  **No new repository methods on purpose:** `src/Repository` is in
  Infection's scope too, so a `countActive()` there would need its own
  mutation-killing tests for nothing —
  `ActivitySummaryCalculator` already walks every activity the same way,
  and this app serves one user over hundreds of rows.

Two domain rules, both reused rather than invented:

- **Planned = future-dated**, the same rule the Activities mobile cards
  ship with, so the word means one thing app-wide.
- **`ActivityDuration::Other` contributes 0.0 days** by design
  ([ADR 0008](../adr/0008-add-other-activity-duration-with-free-text-companion-field.md)
  — its free-text value is never parsed). A total-days tile that silently
  under-reports is a trap, so `ReportMetrics::hasUncounted()` exists and
  the sub-line reads `all-time · N not counted` whenever such rows exist.

The top-5 list is `byVolunteer|slice(0, 5)` in the template rather than a
second service: `summarizeByVolunteer()` already sorts by total days
descending, so there's no second sort and no second pass over the data.

Printing needed no CSS file — Tailwind's built-in `print:` variant does
it, with `print:hidden` on the base template's `<header>` and on the
button itself. Verified twice over: a functional test asserts both
elements carry the class, and the compiled `var/tailwind/app.built.css`
really contains the `@media print` rule.

Two fixes came out of screenshotting the result rather than trusting the
markup: the mockup's 🖨 emoji rendered as a tofu box (no emoji font in the
container, and no reason to gamble on the viewer's), so the button is
plain text; and at 375px the volunteer names — the entire point of a
recognition card — were truncating to `Stewart M…`, so the stat now drops
to its own line below `sm`.

## 2026-08-31 — Mobile card layout for the Activities index (mockup 4)

Below `md` (768px), `templates/activity/index.html.twig` now renders one
card per activity instead of the horizontally-scrolling table: date (plus
a `· Planned` tag on future-dated rows, in brand colour) and the duration
pill on the top line, volunteer name prominent, `Project · Activity type`
as a secondary line, Edit/Delete as plain text links. **The desktop table
is unchanged** — this is a mobile-only swap, exactly as the 2026-08-28
mockup review validated it. Both renderings ship in every response and
CSS picks one (`hidden md:block` / `md:hidden`), so only one is ever in
the accessibility tree.

The breakpoint is `md` (768px), not the `sm` the nav hamburger uses: the
two swaps answer different questions — the nav swaps when the header runs
out of room, the table swaps when six columns stop fitting. Measured in
headless Chrome against the seeded worst case ("UCESCO Mombasa Youth
Centre" × "Vocational training support"), the table's own width:

| viewport | table behaviour              |
| -------- | ---------------------------- |
| 414px    | scrolls sideways (+236px)    |
| 640px    | scrolls sideways (+10px)     |
| 700px    | fits, cells wrap to 3 lines  |
| 768px    | fits, cells wrap             |
| 900px    | fits, cells wrap to 2 lines  |
| ≥1024px  | one line per row             |

Those widths come from a four-row sample; a screenshot of the full seeded
list at 1280px still shows a few two-line rows (the long project names,
and the `Wed 26 Aug 2026` date column). Desktop wrapping was left alone —
the table is deliberately untouched here — but tightening the date column
is an easy future win if it ever grates.

Sideways scroll — the thing the cards exist to kill — stops at roughly
650px, so `sm` (640px) sits just on the wrong side of it and has no margin
for a project name longer than today's longest. `md` clears it with ~120px
to spare. Above `md` the table degrades gracefully (it wraps, it doesn't
scroll), so the wrapped 768–1023px band is an acceptable middle rather than
a second failure. If that band ever feels cramped, the honest next move is
`lg` plus a two-column card grid — but that goes beyond what the mockup
review validated, so it wasn't done pre-emptively.

Supporting changes:

- `templates/components/RowActions.html.twig` — new anonymous
  TwigComponent holding the Edit link and the CSRF-protected,
  `data-turbo-confirm`-guarded Delete form. `DataTable` and the card list
  both render it (only the classes differ, via props), so the delete
  path can't drift between the two.
- `ActivityController::index()` adds a `planned` boolean per row,
  deliberately outside `DataTable`'s own `cells`/`actions` row shape,
  which ignores it. That keeps the "planned" tag card-only rather than
  changing the desktop date column.
- Two functional tests: one asserting both renderings coexist (table rows
  *and* cards, each card carrying a real POST delete token), one
  asserting only the future-dated card is tagged `Planned`.

Escort is still absent from both the table and the cards — *where* escort
should be read back out remains open in
[`next-steps.md`](next-steps.md), and this change deliberately didn't
pre-empt it.

## 2026-08-31 — Activity forms only offer active volunteers

Both activity-logging forms listed every volunteer, active or not, and
merely annotated the departed ones — `ActivityFormType` appended
"(inactive)" to the label, `BatchActivityFormType` passed a
`data-inactive` attribute the Stimulus controller used to grey out chips
and suggestions. Since UCESCO's volunteers come for a few weeks and then
leave, that list only grows, and none of it is a valid answer to "who
attended?". Both `query_builder` closures now filter on
`v.isActive = true`, and the dead greying-out branches came out of
`batch_activity_form_controller.js` with the `data-inactive` attribute.

**One deliberate exception:** `ActivityFormType` also backs
`/activities/{id}/edit`, so its query adds an `orWhere` for the
activity's *current* volunteer, read from `$options['data']`. Without it,
fixing a typo on a historical entry would have found its volunteer
missing from the dropdown and forced reassigning the activity to someone
who wasn't there. `editingAnOldActivityKeepsItsSinceDeactivatedVolunteerSelectable`
covers exactly that.

Typing those two closures' `$repo` parameters as `VolunteerRepository`
(instead of leaving them untyped, as the remaining ones still are)
resolved six baselined `method.nonObject` findings, so
`phpstan-baseline.neon` shrank from 62 to 56 — regenerated after
confirming the run reported nothing but over-counted entries, so no new
error was absorbed.

## 2026-08-31 — Work-focused home screen (mockup 1)

`DashboardController`'s `app_home` route stopped being a bare redirect to
`/reports` and now renders `templates/dashboard/index.html.twig`: Today's
roster and "Projects needing volunteers" in the centre column, Tomorrow's
roster in the side panel, per the 2026-08-28 mockup review. The firewall's
`default_target_path` moved from `report_index` to `app_home` at the same
time — Reports was only ever the landing page because `app_home` had
nothing of its own to show.

Three new pieces of domain code, all under `src/Report/` so the existing
Infection scope picks them up:

- `ActivityRepository::findByDate()` — one day's rows, oldest id first,
  with the escort left-joined in. Insertion order, not project name, is
  what orders the roster: it's the closest proxy for the order the VM
  actually worked through the day.
- `RosterBuilder` + `Roster`/`RosterGroup`/`RosterSlot` readonly value
  objects — groups a day by project *and* activity type (the WhatsApp
  format's `📍 Site (Activity type)` heading), dedupes escorts per group,
  and marks a volunteer's second site of the same day `(later)`.
  `Roster::toWhatsAppText()` renders the schedule body only, with no
  greeting: every real message opens in the VM's own voice, so that half
  is deliberately left to her.
- `QuietProjectFinder` + `QuietProject`/`QuietProjectSeverity`, backed by
  a new `ProjectRepository::findActiveWithLastActivityDate()`.

**The one real product decision here:** the mockup's "Needs a check-in"
listed stale volunteers *and* stale projects. It shipped as **"Projects
needing volunteers"** — projects only, never volunteers. UCESCO's
volunteers come for a few weeks and then leave, often for good, so a
volunteer who has stopped appearing has usually finished rather than
lapsed; most won't be back, and a list of people who are never returning
would bury the signal that is actionable. A quiet project always is: it's
somewhere the next arriving volunteer can be assigned, which is what the
VM actually does with this list. A project with nothing ever logged
against it therefore stays on the list and is aged from its `createdAt`
rather than being skipped — that's the site most in need of attention.
Amber at 30+ days, red at 50+, quietest first; anything dated today or
later counts as zero days, so work already planned ahead never reads as
stale. Each row carries an "Assign volunteers" link into the batch form
pre-filled with that project. **Do not "complete" this by adding
volunteers back in** — their absence is the decision.

This is the first read path for `Activity::$accompaniedBy`: both rosters
render an "Accompanied by ..." line per project group, closing the loop
with the message format the VM already sends by hand.

Supporting changes: a `clipboard` Stimulus controller (clipboard API,
falling back to selecting the always-selectable textarea when the browser
refuses access); `/activities/new-batch` now honours a `?date=Y-m-d`
query param (and a `?project=` one, for "Assign volunteers") so
"+ Plan activity" opens already dated tomorrow;
`AppStory` seeds a today/tomorrow roster relative to load time plus the
three named escorts (nothing seeded escorts before, and fixed fixture
dates would have left the new screen looking empty).

Tests: `DashboardControllerTest` (6 functional cases) plus a new
`tests/Integration/` directory holding `RosterBuilderTest` and
`QuietProjectFinderTest`, which exercise the date/severity rules directly by
passing a fixed "today" into the finder rather than manipulating
fixtures' `createdAt`. The E2E smoke test and two functional tests that
asserted a post-login redirect to `/reports` were updated to `/`.

## 2026-08-31 — Escort as a field on the single-activity forms

Write-path parity for `Activity::$accompaniedBy`, which until now could
only be set from the batch form: `ActivityFormType` (used by both
`/activities/new` and `/activities/{id}/edit`) gained the same optional
`accompaniedBy` `EntityType` — escorts ordered by name, `— No escort
recorded —` placeholder, label "Accompanied by" — placed between the
duration fields and `notes`. It binds to the `accompaniedBy` property
directly, where the batch form's equivalent field is called `escort`
because it's backed by `BatchActivityInput` rather than the entity. No
entity, migration, controller or template change was needed; the shared
Tailwind form theme renders it.

Two `ActivityControllerTest` cases cover it: the Bright Achievers worked
example now logs an escort and asserts it persisted, and a new
`escortCanBeSetAndClearedFromTheSingleActivityEditForm` walks the edit
round-trip — logged with no escort, corrected to one, then cleared back
to none. That second case needed a `reloadActivity()` helper that clears
the entity manager first: the manager the test holds keeps the
pre-submission object in its identity map, so a plain `find()` after a
form submission silently returned the stale escort and the clear step
looked like it had failed. The new `query_builder` closure adds one more
occurrence of the untyped-`$repo` PHPStan pattern already baselined for
this file (and for `BatchActivityFormType`), so two baseline counts went
3 → 4.

Reading escort back out — an Activities-index column, mobile-card line,
or per-escort report — remains deliberately unbuilt and undesigned; see
next-steps.md's "Escort display and reporting".

## 2026-08-31 — Batch/group activity logging form (mockup 2)

Second half of next-steps.md's item 1, now the batch/group activity
logging form itself is done too: `/activities/new-batch`
(`ActivityController::newBatch()`), backed by an unbound
`BatchActivityFormType` (`data_class` → the new `App\Dto\BatchActivityInput`,
not an entity — one submission fans out into one `Activity` per selected
volunteer, all sharing the same date/project/type/duration/escort/notes).
Matches the validated mockup: native date input with "Today"/"Tomorrow"
quick-set buttons, the same expanded duration radio group as the
single-activity form with the "Other" free-text field enabled/disabled
live, an optional single-select `accompaniedBy` (Escort) field, and the
deliberate scope increase — a chips + search-autocomplete attendee picker
(keyboard ↑/↓/Enter, muted "Inactive" pill for inactive volunteers) built
on a real `EntityType` multiple/expanded checkbox group progressively
enhanced by a new Stimulus controller
(`assets/controllers/batch_activity_form_controller.js`), so the raw
checkboxes stay the actual form-submission mechanism. "Save" and "Save
and add another" are separate submit buttons (`name="save_action"`)
read in the controller to decide the redirect target. A cross-field
"Other" duration requires free text) validation is wired as a
`Assert\Callback` on the DTO form, same message as the single-activity
form's entity-level callback. Five functional tests added to
`ActivityControllerTest`. The Activities index page also gained a "Log
group activity" button next to the existing "Log activity" one.

## 2026-08-31 — Escort entity, migration, and 6th CRUD area

First half of next-steps.md's item 1: the `Escort` lookup entity
(id/name/`isActive`, same shape as `ActivityType`) plus a nullable
`Activity::$accompaniedBy` (`ManyToOne` → `Escort`) — schema captured
in `migrations/Version20260831150157.php`. Added the `EscortController`/
`EscortFormType`/`EscortRepository` (with the same
`countReferencingActivities()` delete-guard as the other four lookup
repositories) and `templates/escort/` (index/new/edit/_form, following
the `ActivityType` CRUD area's shape exactly), an `EscortFactory` for
tests and fixtures, an "Escorts" link in the Settings nav, and five
functional tests (`EscortControllerTest`). The batch/group activity
logging form (mockup 2) that consumes `accompaniedBy` is done too —
see the entry above.

**Dev-environment note (unrelated to this feature):** the local SQLite
database's `doctrine_migration_versions` table had been reset to empty
while the actual schema from all five prior migrations was still
present, so `doctrine:migrations:migrate` failed on
`Version20260824204146` with "table user already exists". Fixed by
backfilling version tracking for the five already-applied migrations
via `doctrine:migrations:version --add --range-from=... --range-to=...`
before running the new one normally. `doctrine:schema:validate`
confirms the schema is in sync after.

## 2026-08-31 — Volunteer timeline "show" page

Implemented mockup 3 from the 2026-08-28 validated screen designs
([`next-steps.md`](next-steps.md)): the one CRUD area still missing a
show view. New `volunteer_show` route (`GET /volunteers/{id}`) renders
`templates/volunteer/show.html.twig` — header with Active/Inactive
status pill and "Volunteer since" date, an "At a glance" card (email,
phone with a non-blocking "+ Add" nudge when missing, activities
logged, total days, most-recent-activity date tagged "Planned" when
future-dated), a Notes card with an inline Edit link, and a
reverse-chronological activity timeline (hollow marker on planned/
future entries, solid on past ones). `ActivityRepository` gained
`findByVolunteerOrderedByDateDesc()`, same join/order shape as
`findAllOrderedByDateDesc()`; the "at a glance" stats are computed
directly in the controller from that per-volunteer list rather than
touching `ActivitySummaryCalculator` (which aggregates across all
volunteers). Added a "View" action ahead of Edit/Delete in the
Volunteers index `DataTable`, and two functional tests
(`VolunteerControllerTest`).

## 2026-08-28 — Five System-of-Work mockups reviewed and validated

Before touching any Twig for the System of Work initiatives and the P1/P2
UX-review findings in [`next-steps.md`](next-steps.md), five key screens
were mocked up as interactive HTML Artifacts and reviewed: the
work-focused home screen, the batch/group activity logging form, the
volunteer detail/timeline page, a card-based mobile layout for the
Activities index, and a Reports dashboard (KPI tiles, top-volunteers
recognition, tabbed + paginated tables, print-friendly view). All five
are now validated; the resulting design decisions are recorded directly
in `next-steps.md` as the implementation-ready spec. No application code
changed — mockups only.

## 2026-08-28 — Activity duration "Other" option

Decision and implementation recorded in
[ADR 0008](../adr/0008-add-other-activity-duration-with-free-text-companion-field.md).

## 2026-08-27 — Dev fixtures: real UCESCO project/activity-type breadth

`src/Story/AppStory.php` gained the projects, activity types, and
activities observed in the Volunteer Manager's real nightly WhatsApp
roster messages (clinics, schools, MVETI, orphanage, beach clean-ups,
home visits, orientation, etc. — see
[`docs/brainstorm/04-system-of-work-for-the-volunteer-manager.md`](../brainstorm/04-system-of-work-for-the-volunteer-manager.md#evidence-from-real-roster-messages-2026-08-27)),
so dev fixtures and future mockups stop looking like a two-project toy
dataset ("Bright Achievers" / "Mombasa Youth Centre" only).

Commit: `4b07740`.

## 2026-08-27 — P0 UX review fixes

Implemented the six P0 (quick, low-risk) findings from the 2026-08-26
UX review in [`next-steps.md`](next-steps.md):

- Required-field indicator (`*`) in `templates/form/tailwind_theme.html.twig`'s
  `form_label` block, driven off the form view's existing `required` var.
  Fixed a follow-on regression this surfaced: the block bypassed
  Symfony's `form_label_content` fallback (humanizing the field name
  when no explicit `label` option is set), so `Activity`'s `date`,
  `volunteer`, and `project` fields — none of which set a `label`
  option — rendered with no label text at all, leaving a lone floating
  `*`. Fixed by delegating to `parent()` in a `form_label_content`
  override instead of reimplementing label rendering, and by excluding
  individual `radio`/`checkbox` choice options (via `block_prefixes`)
  from the asterisk so expanded fields like `Duration` don't repeat it
  on every option ("Half day \*", "Full day \*").
- Flash messages gained `role="alert"`/`aria-live="polite"` and an
  explicit `error`/`warning`/`success` style map in `base.html.twig`,
  replacing the old binary `label == 'error'` check.
- Visible focus ring (`focus:ring-2 focus:ring-brand-500`) restored on
  all text/select/textarea inputs, alongside the existing border-color
  swap — helps both keyboard users and outdoor/bright-sunlight phone use.
- Copy consistency: `user/index.html.twig`'s empty state now matches the
  other 4 CRUD areas' call-to-action phrasing; Activity's edit page
  title/heading and delete-confirm string now name the date and
  volunteer instead of the generic "Edit activity"/"Delete this
  activity entry?", avoiding a wrong-day accidental delete.
- Nav accessibility: `aria-expanded` on both nav toggles (wired through
  `nav_controller.js`), `aria-current="page"` on the active nav link,
  and Escape-to-close on the Settings dropdown.
- Removed the dead, redundant `sm:hidden` on the mobile nav panel in
  `base.html.twig` (already always-`hidden`, toggled by JS).

## 2026-08-26 — Top nav reorder, Panther-based ad-hoc UI screenshots

Reordered the top nav to lead with the frequently-used items
(Activities, Volunteers, Reports) and moved Projects, Activity Types,
and Users into a Settings dropdown (desktop) / grouped mobile section.

Also added `scripts/panther-screenshot.php`, a standalone CLI script
for ad-hoc visual verification during UI work — logs in, navigates,
resizes the viewport, waits out Turbo Drive, clicks, and screenshots
the already-running dev app via Panther's `Client::createChromeClient()`,
no PHPUnit/Playwright/Node needed. The tool choice itself is recorded
in [ADR 0007](../adr/0007-adopt-panther-for-adhoc-visual-verification.md);
this entry is the implementation, plus two related fixes it surfaced:

- `init: true` on the `php` service (`compose.yaml`) so Docker's
  built-in `tini` reaps orphaned Chrome subprocesses left behind by
  Panther, instead of letting them accumulate as zombies.
- Granted the `Skill` tool to the `adr-scribe` and `context-capturer`
  subagents — both instructed themselves to "run the
  `ronan-markdown-lint` skill" but had no way to actually invoke it,
  silently falling back to a manual lint pass every time.

Commit: `3cd5afa`.

## 2026-08-26 — ucesco-theme brand identity, app:user:create CLI flags

UCESCO mark/logo, favicon, and brand color palette applied across
templates. The identity decision itself is recorded in
[ADR 0006](../adr/0006-adopt-ucesco-theme-for-brand-identity.md); this
entry is the implementation. Also: `app:user:create` gained
`--email`/`--full-name`/`--password` options so seeding a dev user is
a one-liner instead of interactive prompts (dev/local convenience
only — the password then lands in plaintext in shell history).

Commit: `5f23469`.

## 2026-08-26 — Panther E2E test, scoped Infection, Foundry dev fixtures

Closed out the rest of phase 11 and all of phase 12 from the original
build plan (`docs/brainstorm/02-volunteer-manager-v0.1-context.md`).
The tooling choice itself (Panther for one smoke test, Infection scoped
to the app's real logic) was already decided in
[ADR 0004](../adr/0004-adopt-phpunit-phpat-infection-panther-for-volunteer-manager-tests.md) —
this entry is the implementation:

- `tests/E2E/VolunteerManagerSmokeTest.php` — one real-browser test:
  login, create a Volunteer, create an Activity, see it in the list and
  `/reports`, plus a mobile-nav check. Runs Panther's own built-in
  webserver against `public/`, not a second Docker service.
- `infection.json.dist` — mutation testing scoped to
  `src/Report/ActivitySummaryCalculator.php` and the delete-guard
  methods in the four repositories that have one. Baseline: 100%
  Mutation Code Coverage, 100% Covered Code MSI (59/59 killed).
- `src/Story/AppStory.php` — Foundry `DemoDataStory` seeding the Bright
  Achievers worked example plus extra volunteers/activities. Load with
  `docker compose exec php bin/console foundry:load-fixtures --no-interaction`.
- `AGENTS.md` sanity pass — removed the "not yet wired" caveat, documented
  the new `tests/E2E/` suite and `composer infection`.

Commits: `47a6f42`, `5f24564`.

## 2026-08-24 — Quality tooling adopted

PHPStan (level `max`), PHP-CS-Fixer, Rector (dry-run only), and
`composer audit`, aggregated into `composer quality` and enforced by a
local pre-commit hook. The tool choices themselves are recorded in
[ADR 0005](../adr/0005-adopt-phpstan-php-cs-fixer-rector-composer-audit.md);
this entry just marks the implementation done.

Commit: `7320cf1`.

## 2026-08-24 — v0.1 feature build: CRUD, auth, reports, tests

The initial build, per
[ADR 0003](../adr/0003-adopt-docker-frankenphp-symfony-sqlite-tailwind-for-volunteer-manager.md):
Docker+FrankenPHP scaffolding, Doctrine/SQLite, authentication, all five
CRUD areas (Volunteers, Projects, Activity Types, Users, Activities),
the Reports view, and the 25-test functional suite (PHPUnit + Foundry +
DAMA, per [ADR 0004](../adr/0004-adopt-phpunit-phpat-infection-panther-for-volunteer-manager-tests.md)).

Commits: `53f2a88`..`1ff9748` (see `git log` for the full list).
