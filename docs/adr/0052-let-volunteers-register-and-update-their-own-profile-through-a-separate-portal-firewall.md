# 0052. Let volunteers register and update their own profile through a separate portal firewall

Date: 2026-12-06

## Status

Accepted

## Context

The Volunteer Manager (VM) types every volunteer's profile herself, from
an intro form, WhatsApp messages and the legacy workbook. Most of those
fields are things only the volunteer knows: date of birth, nationality,
emergency contacts, skills, motivation, passport details. UCESCO wants
volunteers to fill in most of their own `Volunteer` record from a phone,
in short steps they can leave and come back to. This account is also the
first step toward a volunteer-facing platform. The narrative, the UX
review and its sources are in
[`docs/brainstorm/19`](../brainstorm/19-volunteer-self-registration-portal.md).

The forces:

- **Only staff log in today**, as `ROLE_USER` or `ROLE_ADMIN`, and
  everything signed-in staff can see they can export
  ([ADR 0029](0029-export-every-list-view-to-csv-or-xlsx-with-openspout-open-to-all-signed-in-staff.md)).
  A volunteer who logs in must reach their own record and nothing else.
- **`volunteer.email` is a contact field.** It is optional and not unique,
  and imported legacy rows may share one. Staff edit it. A login
  identifier must be unique and must not move when staff edit a contact.
- **The `Volunteer` entity is what `/api`, `/mcp` and every export serve**
  ([ADR 0050](0050-expose-a-read-only-api-and-mcp-server-to-claude-behind-oauth.md),
  [ADR 0039](0039-export-the-whole-database-as-an-admin-only-zip-of-per-table-csvs.md)).
  Exposure there is default-deny by serializer group, and the database
  export takes every column unless it is on a drop list.
- **Kenya's Data Protection Act 2019 applies**
  ([ADR 0034](0034-comply-with-kenyas-data-protection-act-2019.md)).
  Collecting from the volunteer directly needs the s.29 notice before
  collection. Gender and emergency contacts are sensitive personal data
  that the API sends outside Kenya, which needs s.49(1) consent, and a
  volunteer may withdraw consent at any time (s.32(2)).
- **A volunteer with no stay has no branch**, no status and can't be
  matched or logged
  ([ADR 0026](0026-attach-volunteers-to-branches-through-dated-stays-and-derive-active-from-them.md)).
  A new volunteer usually knows where and when they are coming before the
  VM records it.
- **Password reset needs outgoing email**, which UCESCO Volunteers doesn't send. That
  work, with the provider choice it needs, is its own card
  ([`volunteer-password-reset-and-email`](../project/backlog/volunteer-password-reset-and-email.md)).
- **The repository is public**, so the VM's personal contact details can't
  be committed.

## Decision

**Volunteers sign up at `/join` and edit their own profile at
`/profile`, logging in at `/login` with an email and password held on a
separate `VolunteerAccount`, behind a `portal` firewall whose
`ROLE_VOLUNTEER` reaches nothing on the staff side.**

### 1. Routes

The portal owns the site's root; the staff screens are under `/admin`
([ADR 0053](0053-serve-the-staff-screens-under-admin-and-the-volunteer-portal-at-the-root.md)).

- `/`: redirects a signed-in volunteer to `/profile`, anyone else to
  `/join`.
- `/join`: the sign-up page (first name, email, password, privacy
  acknowledgement). `/privacy`: the full privacy notice, public.
- `/login` and `/logout`.
- `/profile`: the overview, with a completeness meter, each section's
  state, the stay read-only and a change-password block.
  `/profile/{step}`: one section page. `/password`: the change-password
  form.
- Route names start with `portal_`, never `volunteer_`, which is the
  staff area's prefix.
- The volunteer is always taken from the security token, never from the
  URL. No portal route carries a volunteer id.

### 2. Credentials live on `VolunteerAccount`

The `volunteer_account` table holds:

- `email`: unique, stored lower-cased, the login identifier;
- `password`: the hash;
- `volunteer`: an owning, required, unique OneToOne to `Volunteer`;
- `createdAt`, `profileUpdatedAt` (the volunteer's last save) and
  `reviewedAt` (nullable, set when staff first open the volunteer).

Its roles are `['ROLE_VOLUNTEER']` only. It is not an API resource and
carries no serializer group. Credentials are kept off `Volunteer` and off
staff `User` because:

- the login must be unique, while `volunteer.email` is optional and not
  unique;
- a staff edit of the contact email must never change someone's login;
- the hash stays out of the entity that `/api`, `/mcp` and the exports
  serve;
- reset tokens, email verification and third-party sign-in identities
  will grow on the account, not on the profile;
- erasing a volunteer's access means deleting one row.

`Volunteer.email` stays the contact field. It is copied from the account
email at sign-up, and staff may change it afterwards without touching the
login. The login email is read-only to the volunteer.

Deleting a volunteer deletes their account through the ORM, not the
schema: SQLite runs without foreign keys here. `Volunteer` has no inverse
`account` side, because Doctrine loads an inverse one-to-one eagerly and
every volunteer on every list would cost a query; a `preRemove` listener,
`App\Portal\VolunteerAccountRemover`, removes the account instead, and
`VolunteerAccountRepository` looks accounts up.

`volunteer_account.password` is on `App\Export\DatabaseExport`'s drop
list, beside `user.password`.

### 3. A separate `portal` firewall

`config/packages/security.yaml` has a `portal` firewall, declared last:

- **no pattern**, so it is the catch-all for every path the `dev`,
  `oauth_public`, `api` and `main` firewalls don't claim, the site's root
  included (ADR 0053);
- its own provider (`VolunteerAccount` by `email`), its own `form_login`
  and `logout`, and login throttling at 5 attempts per 15 minutes, as on
  `main`;
- its own security context, so a staff session and a volunteer session
  never see each other: a volunteer sent to `/admin/volunteers` meets the
  staff login, and staff sent to `/profile` meet the portal login.

`access_control` makes `/`, `/join`, `/privacy` and `/login` public and
requires `ROLE_VOLUNTEER` on every other path outside `/admin` and the
API and OAuth endpoints, so a portal page added later is volunteer-only
unless listed as public (ADR 0053).

**`ROLE_VOLUNTEER` never sits under `ROLE_USER` in `role_hierarchy`**:
no entry ever gives a volunteer `ROLE_USER`, directly or through another
role. That would hand every volunteer every list and its export, since
staff screens check `ROLE_USER` and export follows the list. This is what
keeps ADR 0029's export rule safe.

The base layout draws the staff navigation on
`is_granted('ROLE_USER')`, not on `app.user`, which a volunteer session
also sets. Portal pages get a minimal header.

### 4. What a volunteer may edit

**Volunteers may edit every profile field but UCESCO's own**, including
gender, emergency contacts and the photo. The photo is re-encoded as on the
staff side
([ADR 0032](0032-store-volunteer-profile-fields-as-optional-and-photos-as-re-encoded-jpeg-blobs-in-sqlite.md))
and goes through the same writer as the staff form, so there is one write
path.

**UCESCO-only:** `notes`, `supervisor`, `driveFolderUrl`, `legacyRecord`,
the passport number and expiry, `favouriteFood`, activities and
achievements. UCESCO asked on 2026-12-07 that passport details and
favourite food stay on the record but not be asked on the application;
staff enter them on the volunteer form.

The `App\Portal\PortalStep` backed enum is the allowlist of section
pages, in order: `about`, `contact`, `stay`, `background`, `social`,
`photo`. An unknown step is a 404. The portal form type adds only the
current step's fields and never adds a UCESCO-only field, so a forged POST
carrying one fails with "extra fields". It keeps the staff form's
constraints and `empty_data` conventions, the under-18 refusal included
(ADR 0034 rule 10).

### 5. A volunteer may declare their first stay

A volunteer with **no stay at all** may create one real `Stay` (branch,
start, end) on the `stay` step, under the stay's own constraints. With no
other stay and no activity yet, the staff form's overlap and activity checks
can't fail, so the portal doesn't run them. It counts everywhere at once:
status, the batch activity form, `/matches`, branch capacity.

- **From the moment it exists, it is read-only to the volunteer.** A
  forged stay POST when one already exists is refused. Every later stay,
  and every change, is the VM's.
- **`Stay::$confirmedAt` is null** on a self-declared stay, shown to staff
  and to the volunteer as **Self-declared**. Any staff save of the stay
  (new or edit) sets it, which shows **Confirmed by UCESCO**. Stays that
  existed before the portal are confirmed, backfilled with their
  `createdAt`.

### 6. A known email is refused at sign-up

Sign-up with an email already on a `volunteer_account` or on any
`volunteer.email`, compared case-insensitively, is refused. The message
points to logging in, to the password reset to come, and to
volunteer@ucesco.org. It never links an account to an existing volunteer
record by email.

This reveals which emails are on file, an accepted trade-off: the
alternative leaves an imported volunteer with a second, empty record. To
limit enumeration, the `/join` POST is rate-limited per IP (a sliding
window of about 5 per hour), inert in tests like the login throttle.

### 7. Privacy notice and sensitive-data consent

- **A layered notice** sits at the top of `/join`, linking to the full
  notice at `/privacy`, which covers s.29(a) to (h). Its
  acknowledgement is required and is stored as
  `Volunteer::$privacyNoticeAcknowledgedAt`.
- **One s.49(1) consent** covers gender and emergency contacts, the two
  sensitive answers the API sends outside Kenya. It is stored as
  `Volunteer::$sensitiveDataConsentAt`. Without it both fields are
  disabled, in the browser and on the server. Withdrawing it clears both
  fields (s.32(2)).
- Both dates are in `volunteer:read`, so staff see them.
- **The texts are drafts** until UCESCO agrees them. Facts not yet settled
  (the data-protection contact, the hosting location, the processors'
  safeguards, retention) appear in visible brackets, so nothing false is
  claimed.

### 8. Password

- One field with a Show/Hide toggle and no confirm field.
- At least 15 characters, the NIST SP 800-63B rev. 4 minimum for a
  password used as a single factor, with a live character counter.
- No composition rules. Paste is allowed.
- `NotCompromisedPassword` refuses breached passwords on the server.
- No custom generator: correct `autocomplete` attributes let the browser
  suggest and save one.

### 9. Attribution and sign-ins

- **`App\Security\AuthorStamper` stamps null** `createdBy` and `updatedBy`
  for a volunteer's own writes, the first stay included, since those
  columns reference staff `User`
  ([ADR 0043](0043-record-who-added-and-last-edited-volunteers-stays-achievements-activities-projects-and-programs.md)).
  A portal save still calls `touch()`, and sets
  `VolunteerAccount::$profileUpdatedAt`, which dates the volunteer's own
  saves.
- **`App\Security\LoginAttemptRecorder` skips the `portal` firewall**, so
  `login_attempt`
  ([ADR 0028](0028-record-login-attempts-with-identifier-and-ip-for-90-days-admin-only.md))
  holds staff sign-ins only. Recording portal sign-ins belongs to the
  reset-and-email card.

### 10. Open in production, and contact details

- **The portal is open in production**, with no flag or gate in front of
  it (ADR 0053). Two consequences hold until their cards are done:
  - the privacy notice volunteers see is the draft of §7, until UCESCO
    agrees the text (DPA s.29,
    [`volunteer-privacy-notice-and-consent`](../project/backlog/volunteer-privacy-notice-and-consent.md));
  - a forgotten password has no self-service fix, and imported legacy
    volunteers are refused at sign-up because their email is already
    known (§6), until
    [`volunteer-password-reset-and-email`](../project/backlog/volunteer-password-reset-and-email.md)
    is done.
- **The VM's contact box** shows on every portal page to logged-in
  volunteers only, never logged out. It reads `PORTAL_CONTACT_NAME`,
  `PORTAL_CONTACT_WHATSAPP` and `PORTAL_CONTACT_EMAIL` from the
  environment: placeholders in the committed `.env`, real values in the
  production environment and the local `.env.dev.local`. **No personal
  number is ever committed**, and a change of VM needs no deploy. The
  logged-out pages show only volunteer@ucesco.org.

### 11. Staff see what came in

The volunteer page says when the volunteer signed up online, when they
last updated their profile, and when they acknowledged the notice and
gave the sensitive-data consent. The volunteer index tags accounts with an
`Online` badge and filters new sign-ups (no `reviewedAt`) in
`listQueryBuilder()`, so the export follows. The navigation counts them.

## Consequences

- **Positive:**
  - Volunteers enter what only they know, from a phone, in steps they can
    leave and resume, and the VM reviews instead of typing.
  - A first stay arrives with the sign-up, so a new volunteer has a status
    and can be matched and logged without waiting for the VM.
  - The staff side is untouched by a volunteer session: separate firewall,
    context and role, and no route that takes a volunteer id.
  - The notice acknowledgement and the sensitive-data consent are dated on
    the record, so UCESCO can prove them (s.32(1)) for self-registered
    volunteers, and a withdrawal clears the fields at once.
  - The account is the place reset, verification and third-party sign-in
    will grow.
- **Negative / trade-offs:**
  - A second login surface to defend: its own throttling, rate limit and
    password policy, and a public page that reveals whether an email is on
    file.
  - A self-declared stay counts before anyone checks it. A wrong branch or
    dates show in status, matches and capacity until the VM corrects it.
  - Two emails per self-registered volunteer, the login and the contact,
    which can drift apart once staff edit the contact.
  - Volunteer writes carry no `updatedBy`, so the staff "last edited by"
    line can't name them; `profileUpdatedAt` is the only trace.
  - Portal sign-ins are not in `login_attempt`, so a credential-stuffing
    run against `/login` shows only in the access log.
  - The portal is live while its privacy notice is a draft and before
    outgoing email exists, so a volunteer who forgets their password has
    to contact UCESCO.
  - Imported legacy volunteers can't claim their record yet: their email
    is refused at sign-up until reset exists.
- **Reversibility:** moderate. There is no switch: hiding the portal
  takes a deploy that denies its paths, with no data change. Removing it
  means dropping `volunteer_account`,
  the two consent dates and `Stay::$confirmedAt`, the firewall and the
  portal pages. Data volunteers entered stays on their records, and
  consent dates already given remain proof UCESCO needs to keep.

## Alternatives considered

### 1. Staff `User` with a `ROLE_VOLUNTEER` role

**Rejected.** Volunteers would sit in the same firewall, provider and
context as staff, one `role_hierarchy` line or one missing
`IsGranted` away from every list and export. `User` is also what
`createdBy`, `updatedBy`, `api_access` and the OAuth tables point at, so
volunteers would appear in staff audits, the users list and its export,
and could request an OAuth token.

### 2. Credentials on `Volunteer`

**Rejected.** The login would have to be `volunteer.email`, which is
optional, not unique and shared by some legacy rows, and which staff edit:
a contact correction would change someone's login. The hash would sit on
the entity `/api`, `/mcp` and every export serve, one serializer group or
drop-list entry away from leaking.

### 3. Link a sign-up to an existing volunteer record by email

**Rejected.** Anyone who knows a volunteer's email could take over their
record, emergency contacts and passport details included, without proving
they own that address. UCESCO Volunteers sends no email to prove it. Claiming a
legacy record through a reset email belongs to the reset-and-email card.

### 4. One long profile form

**Rejected.** On a phone it is a long scroll with one save at the end, so
a dropped connection or a closed tab loses everything. Six short pages,
each saved on Continue, let a volunteer stop and resume, and keep each
consent next to the fields it governs.

### 5. A stay request for UCESCO to approve, instead of a real stay

**Rejected.** A request would need its own table, screens and workflow,
and until approved the volunteer would still have no status, branch or
match. A real stay tagged Self-declared counts at once, the VM corrects it
with the edit screen she already uses, and her first save confirms it.
Limiting it to the first stay, read-only once created, keeps every later
stay the VM's.
