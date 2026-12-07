# 0053. Serve the staff screens under /admin and the volunteer portal at the root

Date: 2026-12-06

## Status

Accepted

## Context

UCESCO Volunteers serves two audiences from one domain: UCESCO's staff, who run the
Volunteer Manager (VM) screens, and volunteers, who sign up and keep their
own profile through the portal
([ADR 0052](0052-let-volunteers-register-and-update-their-own-profile-through-a-separate-portal-firewall.md)).
UCESCO wants the site to be the volunteers' by default: the address a
volunteer is given, typed bare, should land on the portal, and short
addresses such as `/login` should be theirs.

The forces:

- **Symfony picks a firewall by path.** Staff and volunteers sign in
  through two firewalls, two providers and two security contexts, so
  every path has to belong clearly to one side. Whichever side owns the
  root also owns every path nobody thought to list.
- **A page added later must fail closed.** A new staff screen reached
  anonymously, or a new volunteer page reached by a staff session, has to
  be refused without anyone remembering to write a rule for it.
- **Connected AI assistants point at fixed URLs.** Claude and ChatGPT were
  given `/mcp`, find the authorization server through `/.well-known/*`,
  and sign in through `/authorize` and `/token`; ChatGPT's single seeded
  redirect works because of what those endpoints answer
  ([ADR 0050](0050-expose-a-read-only-api-and-mcp-server-to-claude-behind-oauth.md),
  [ADR 0051](0051-connect-chatgpt-through-a-seeded-public-oauth-client.md)).
  Moving those paths disconnects every assistant.
- **Every template, redirect and form builds its links with `path()`** on
  a route name, so a route's path can move without touching its callers,
  as long as its name stays.
- **The portal launch depends on two open cards.** The privacy notice and
  sensitive-data consent texts are drafts until UCESCO agrees them
  ([`volunteer-privacy-notice-and-consent`](../project/backlog/volunteer-privacy-notice-and-consent.md)),
  and UCESCO Volunteers sends no email, so there is no password reset
  ([`volunteer-password-reset-and-email`](../project/backlog/volunteer-password-reset-and-email.md)).

## Decision

**Every Volunteer Manager screen lives under `/admin`, the volunteer
portal owns the site's root, and the API and OAuth endpoints stay where
connected assistants already point.**

### 1. Staff screens under `/admin`

- Every staff screen is under `/admin`: the home screen at `/admin`, the
  login at `/admin/login`, logout at `/admin/logout`, and every list,
  form and report, such as `/admin/volunteers`, `/admin/reports/...`,
  `/admin/usage`, `/admin/connect-ai`, `/admin/datamap` and the database
  export.
- **The prefix comes from the namespace, not from each controller.** Staff
  controllers live in `src/Controller/Admin/`, and `config/routes.yaml`
  imports that directory with `prefix: /admin` and
  `trailing_slash_on_root: false`, so the home screen is `/admin`, not
  `/admin/`. A second import, `public`, takes only the top-level glob
  `../src/Controller/*Controller.php`, so it never picks up the `Admin/`
  directory a second time. The bare `/admin/reports` redirects to the
  home screen.
- **Route names carry no prefix** (`volunteer_index`, `app_login`,
  `app_home`), so no `path()` call changes when a path moves.
- **`RouteSmokeTest::everyStaffRouteLivesUnderAdmin` fails on any staff
  route outside `/admin`**: only `portal_*` routes, the API, MCP and OAuth
  routes, and the framework's and UX's own routes may sit elsewhere. A new
  staff controller left in `src/Controller/` would land at the root, under
  the volunteers' firewall; that test is where it shows.
- **Staff paths named in older ADRs and docs are now under `/admin`.**
  `/reports/volunteers`, `/usage`, `/matches` and the like, where an older
  record names them, read as `/admin/reports/volunteers`, `/admin/usage`
  and `/admin/matches`. An older record's `/login` is the staff login, now
  `/admin/login`, and its `/` the staff home screen, now `/admin`. Those
  records are not rewritten for it.

### 2. The volunteer portal at the root

The portal's paths (ADR 0052) are:

- `/`: redirects a signed-in volunteer to `/profile` and anyone else to
  `/join`;
- `/login` and `/logout`;
- `/join` and `/privacy`;
- `/profile`, `/profile/{step}` and `/password`.

### 3. API and OAuth stay at the root

`/api`, `/mcp`, `/authorize`, `/token`, `/device-code` and
`/.well-known/*` keep their paths, because connected assistants and the
seeded ChatGPT redirect point at them. Only the Connect-an-AI pages, which
staff open in a browser, move to `/admin/connect-ai`.

### 4. Firewalls and access control, default-deny on both sides

- **`main`** has the pattern `^/(admin|authorize)(/|$)`. `/authorize`
  stays on it so a person connecting an assistant signs in through the
  throttled staff login at `/admin/login` (ADR 0050).
- **`portal` has no pattern: it is the catch-all**, after `dev`,
  `oauth_public`, `api` and `main`. Any path no earlier firewall claims is
  the volunteers'.
- `access_control`, after the API rule, reads in this order:
  1. `^/admin/login$`: public;
  2. `^/(admin|authorize)(/|$)`: `ROLE_USER`;
  3. `^/(join|privacy|login)?$`: public, which covers `/`, `/join`,
     `/privacy` and `/login`;
  4. `^/`: `ROLE_VOLUNTEER`.

  So a future root page is volunteer-only unless it is added to rule 3,
  and a future `/admin` page is staff-only. A staff session on `/` is sent
  to `/join`, since the root is the volunteers'; a volunteer session on
  `/admin` meets the staff login.
- **Don't widen rule 3 into a prefix** (`^/join`, `^/login`): its anchors
  are what keep `/profile` and every later portal page behind
  `ROLE_VOLUNTEER`.

### 5. Old staff URLs are not redirected

`/volunteers/12` is a 404, like any path with no route. Staff bookmarks
and phone home-screen shortcuts must be made again. The old staff `/` and
`/login` now open the portal: a staff member who types them lands on the
volunteers' join or login page.

### 6. No production gate

There is no `VOLUNTEER_PORTAL_ENABLED` flag and no `PortalGate`: the
portal is open in production from the deploy that ships it. Two
consequences follow, and stay true until their cards are done:

- **The privacy notice volunteers see is the draft**, with its unsettled
  facts in visible brackets, until UCESCO agrees the text. Collecting from
  volunteers under a notice that isn't final is a DPA s.29 exposure
  ([ADR 0034](0034-comply-with-kenyas-data-protection-act-2019.md)),
  tracked on `volunteer-privacy-notice-and-consent`.
- **A forgotten password has no self-service fix.** A volunteer who loses
  it has to contact UCESCO. Imported legacy volunteers, whose emails are
  already on file, are refused at sign-up with "email already known" until
  `volunteer-password-reset-and-email` lets them claim their record.

## Consequences

- **Positive:**
  - The address a volunteer is given opens the portal, and the short,
    guessable paths are theirs.
  - One routing prefix and one guard test keep staff screens together; a
    new staff controller can't silently end up at the root.
  - Default-deny on both sides: a page nobody wrote a rule for is
    refused, whichever side it lands on.
  - Connected assistants keep working, with no change to the seeded OAuth
    clients.
- **Negative / trade-offs:**
  - Every staff bookmark and shortcut breaks, and the old `/` and `/login`
    now show volunteer pages to a staff member who types them from habit.
  - Older ADRs and docs name staff paths without `/admin`; a reader has to
    apply the prefix.
  - Access-log lines written before the move no longer describe the same
    screens: old staff paths match no route, and the old `/` and `/login`
    match the portal's. `/admin/usage` reads them that way (ADR 0021).
  - The portal is live with a draft privacy notice and no password reset.
- **Reversibility:** moderate. Moving the staff screens back to the root
  is one routing import and two firewall patterns, but every bookmark
  breaks a second time, the portal needs a prefix of its own, and the
  guard test has to be inverted.

## Alternatives considered

### 1. Keep the staff screens at the root and the portal under a prefix

**Rejected.** That gives the root and its short paths to the VM's few
staff and sends every volunteer to a prefixed address, the reverse of
what UCESCO wants: the site is to be the volunteers'.

### 2. Permanent redirects from the old staff paths to `/admin`

**Rejected.** Every redirect is a root path the portal can never use: a
future volunteer page at, say, `/activities` would collide with a
redirect kept for an old staff bookmark. The VM's handful of staff can
redo their bookmarks once, which is simpler than carrying a redirect
table.

### 3. Move the API and OAuth endpoints under `/admin` too

**Rejected.** Every connected assistant was set up against `/mcp` and
signs in through the OAuth endpoints, and ChatGPT's seeded connection
relies on them (ADR 0051). Moving them would disconnect every admin's
assistant, each to be set up again, for no gain: those paths already
have their own firewalls and access rule, and no person browses them.

### 4. Write `/admin` into each staff controller's `#[Route]`

**Rejected.** A literal on each controller is easy to forget on the next
one, and a forgotten prefix puts a staff screen at the root, under the
volunteers' firewall. The namespace plus one routing prefix makes the
location follow from where the file is, and the guard test enforces it.
