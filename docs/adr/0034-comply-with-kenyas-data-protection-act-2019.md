# 0034. Comply with Kenya's Data Protection Act 2019 across every personal-data field, store and processor

Date: 2026-12-07

## Status

Proposed

## Context

UCESCO Volunteers holds personal data about people in Kenya: UCESCO's volunteers,
the staff who log in, and the relatives a volunteer names as emergency
contacts. The Data Protection Act 2019 (No. 24 of 2019) applies, because
UCESCO is established in Kenya and processes the data there (s.4(b)(i)).
Production is to be hosted in Kenya
([ADR 0035](0035-host-production-on-a-compute-engine-e2-small-in-johannesburg.md))
and runs in France until then
([ADR 0017](0017-host-production-on-gandicloud-vps-in-france.md)).
This ADR covers only the Kenyan Act. It does not decide whether another
law also applies to this processing, such as the GDPR (the maintainer
works from France, and production is hosted there until it moves to
Kenya).

These facts drive the decision:

- **The Act's duties were spread across feature ADRs.** ADR 0035 sets
  where the data is hosted, ADR 0028 bounds sign-ins to 90 days, ADR
  0032 strips photo metadata. No record said which rules every field and
  store must meet, so a duty that sits across features could go unseen.
  One did: s.49(1) requires the data subject's consent before sensitive
  personal data is processed out of Kenya, and emergency contacts are
  sensitive personal data.
- **What UCESCO Volunteers holds.** A volunteer has a first name, an optional last
  name, email, phone, free-text notes, nationality, country of residence,
  date of birth, profession, skills, interests, free-text emergency
  contacts (usually the names of relatives), a photo, an accommodation
  preference, a pickup airport, social media handles, a supervisor, and a
  passport number and expiry
  ([ADR 0032](0032-store-volunteer-profile-fields-as-optional-and-photos-as-re-encoded-jpeg-blobs-in-sqlite.md),
  [ADR 0033](0033-encrypt-passport-numbers-at-rest-with-a-runtime-sodium-key.md)).
  Stays and activities record where a volunteer was and when. Staff
  accounts hold an email, a full name, roles and a password hash. A
  volunteer who registers themselves has an account holding a login
  email and a password hash.
  Sign-ins, API reads, the Caddy access log, the error log, sessions,
  backups and exports each hold copies of some of it.
- **Volunteers log in to their own record only.** Staff log in as
  `ROLE_USER` or `ROLE_ADMIN`. A volunteer may register and update their
  own profile through a separate portal, as `ROLE_VOLUNTEER`, which
  reaches no list, no other record and no export
  ([ADR 0052](0052-let-volunteers-register-and-update-their-own-profile-through-a-separate-portal-firewall.md)).
  Volunteers who register there are told and asked in the app; those
  UCESCO enters itself are told and asked at onboarding.
- **Where the data sits.** Production runs on a GandiCloud VPS in France,
  in the maintainer's personal Gandi account, at `volunteers.ucesco.org`,
  whose DNS UCESCO controls. It holds the real volunteer data, the legacy
  import included (ADR 0017). It is to move to a VPS in Kenya, from a
  provider that commits in writing to the Act and to keeping the data in
  Kenya, under an account UCESCO holds (ADR 0035); the Gandi box is then
  destroyed with every copy of its data. The off-site backup is planned
  to be encrypted with `age`
  ([`docs/brainstorm/08`](../brainstorm/08-off-site-encrypted-backups.md)),
  and its destination is preferably in Kenya.
- **Claude reads the data.** An admin can connect Claude to a read-only
  API and MCP server
  ([ADR 0050](0050-expose-a-read-only-api-and-mcp-server-to-claude-behind-oauth.md)), and
  what it reads reaches Anthropic, outside Kenya, sensitive data included.
- **The repository is public**, and the raw WhatsApp exports that name
  sponsored children and donors stay out of it
  ([ADR 0012](0012-seed-fixtures-from-the-real-whatsapp-roster-archive.md)).
- **Some duties are UCESCO's, not the code's.** Registration, the privacy
  notice, consent and breach notification are acts of the data controller.
  The code can only make them possible.

## Decision

**UCESCO Volunteers is built and operated so that UCESCO, as data controller, can
meet Kenya's Data Protection Act 2019 under the rules below.**

**Legacy data is imported whole.** On 2026-10-17 UCESCO's top management
directed that UCESCO Volunteers import and keep every personal-data value held in
UCESCO's legacy volunteer workbook: the intro-form answers (social media
accounts, hobbies, motivation, employer, education, favourite food,
accommodation address, experience with children, and the rest), the
rosters from 2023 to 2026, and ACK clinic attendance. A new
personal-data field needs no ADR of its own. The review of the imported
data against the Act and the ODPC's guidance follows the import
([card](../project/backlog/odpc-compliance-review-of-imported-data.md)).

**Roles.** UCESCO determines the purpose and means of the processing, so
it is the **data controller** (s.2). The maintainer, who operates the app,
the provider that hosts production, and Anthropic, which receives
what Claude reads (rule 8), process personal data on UCESCO's behalf, so
they are **data processors**. Each needs a written contract with UCESCO
under which it acts only on UCESCO's instructions and is bound by UCESCO's
obligations (s.42(2)(b)). A processor that processes
personal data other than as instructed becomes a data controller for that
processing (s.42(3)). The provider's contract carries its written
commitment to the Act and to keeping the data in Kenya (ADR 0035). Gandi,
which hosts production in France until then, has no contract with UCESCO:
the VPS is in the maintainer's personal account, so the chain is UCESCO →
maintainer → Gandi until production moves (ADR 0017).

### 1. The personal-data stores

The existing personal-data stores, and the ADR that bounds each one:

| Store | Personal data | Bounded by |
| --- | --- | --- |
| `volunteer` | Identity, contact, profile, notes, emergency contacts, gender | [0014](0014-make-a-volunteers-last-name-optional.md), [0032](0032-store-volunteer-profile-fields-as-optional-and-photos-as-re-encoded-jpeg-blobs-in-sqlite.md), [0037](0037-record-a-volunteers-gender-for-accommodation-pairing.md), this ADR |
| Passport number | Encrypted at rest | [0033](0033-encrypt-passport-numbers-at-rest-with-a-runtime-sodium-key.md) |
| `volunteer_photo` | Re-encoded JPEG, no metadata | [0032](0032-store-volunteer-profile-fields-as-optional-and-photos-as-re-encoded-jpeg-blobs-in-sqlite.md) |
| `volunteer_source` | The recruitment channels a volunteer came through | [0041](0041-record-where-each-volunteer-came-from-as-a-seeded-list-of-recruitment-sources.md) |
| `stay` | Where a volunteer is attached, and when | [0026](0026-attach-volunteers-to-branches-through-dated-stays-and-derive-active-from-them.md) |
| `achievement` | What a volunteer achieved in a stay; free-text description | [0038](0038-record-achievements-on-a-volunteers-stay.md) |
| `activity`, `escort` | What a volunteer did, when, with whom | [0013](0013-record-every-escort-on-an-activity.md), [0030](0030-insert-programs-between-projects-and-activities.md) |
| `volunteer_account` | A volunteer's login email and password hash; when they signed up and last updated their profile | [0052](0052-let-volunteers-register-and-update-their-own-profile-through-a-separate-portal-firewall.md) |
| `user` | Staff email, full name, roles, password hash; their id as `createdBy`/`updatedBy` on volunteers, stays, achievements, activities, projects and programs | This ADR, rule 7, [0043](0043-record-who-added-and-last-edited-volunteers-stays-achievements-activities-projects-and-programs.md) |
| `login_attempt` | Email-or-null and IP, 90 days | [0028](0028-record-login-attempts-with-identifier-and-ip-for-90-days-admin-only.md) |
| `api_access` | Who read what through the API: staff email, path (which can carry a record id), whether through MCP; 90 days | [0050](0050-expose-a-read-only-api-and-mcp-server-to-claude-behind-oauth.md) |
| `oauth2_*` tables | OAuth tokens: staff email as owner, scopes, expiry (access 1 hour, refresh 30 days) | [0050](0050-expose-a-read-only-api-and-mcp-server-to-claude-behind-oauth.md), rule 6 |
| `usage_event` | None, by design | [0021](0021-read-usage-from-an-in-app-usage-screen-over-the-caddy-access-log.md) |
| Caddy access log | IP, user agent, full URI including search terms | [0021](0021-read-usage-from-an-in-app-usage-screen-over-the-caddy-access-log.md), rule 6 |
| Error log | Exception messages, which can carry bound SQL values | [0031](0031-show-production-errors-on-an-in-app-admin-screen-over-a-rotating-json-error-log.md) |
| Session files | Staff and volunteer security tokens, 8 hours idle | [0020](0020-keep-sessions-on-the-database-volume-in-files.md) |
| Local and off-site backups | The whole database | [0035](0035-host-production-on-a-compute-engine-e2-small-in-johannesburg.md), rules 3, 6 and 7 |
| Exported files | Volunteer and staff names, emails, phones | [0029](0029-export-every-list-view-to-csv-or-xlsx-with-openspout-open-to-all-signed-in-staff.md) |
| Repository and fixtures | Volunteer first names as the rosters give them | [0012](0012-seed-fixtures-from-the-real-whatsapp-roster-archive.md) |

A query parameter is part of the full URI, so **personal data sent in a
GET parameter lands in the access log** and inherits its retention. The
volunteer search's `?q=` already does, and so does `/api/volunteers?search=`
called directly. An MCP tool's search travels in the `POST` body and doesn't.

### 2. Sensitive personal data is named and ruled on

The Act's definition (s.2) is broader than the GDPR's:

> "sensitive personal data" means data revealing the natural person's
> race, health status, ethnic social origin, conscience, belief, genetic
> data, biometric data, property details, marital status, family details
> including names of the person's children, parents, spouse or spouses,
> sex or the sexual orientation of the data subject

Sensitive personal data is processed only where the s.25 principles apply
(s.44) and on one of the grounds in s.45.

- **`emergencyContacts` is sensitive.** It usually names a volunteer's
  parents or spouse, which are "family details". Its ground is s.45(c):
  the vital interests of the volunteer in an emergency, and UCESCO's
  obligations towards the people it places. Family details are collected
  only with a valid explanation (s.25(e)), which the privacy notice gives
  (rule 4). The API sends it outside Kenya (rule 8), so it also needs each
  volunteer's consent under s.49(1) (rule 3).
- **UCESCO Volunteers holds no health data.** Health data may be processed only by
  or under the responsibility of a health care provider, or by a person
  under a legal obligation of professional secrecy (s.46(1)). UCESCO's
  staff are neither in this role.
- **The photo is not biometric data** while nothing processes it
  technically to characterise the person (s.2, "biometric data"). Face
  matching or recognition on it would make it biometric, and sensitive.
  The API hands the photo to a vision model, so neither may be asked of
  it.
- **`gender` is sensitive** ("sex"), recorded for accommodation pairing
  under
  [ADR 0037](0037-record-a-volunteers-gender-for-accommodation-pairing.md).
  The API sends it outside Kenya (rule 8), so rule 3 applies to it too.

### 3. Transfer outside Kenya is proven and, for sensitive data, consented

Personal data leaves Kenya only with proof of adequate safeguards or the
data subject's consent (s.25(h)). A transfer needs proof given to the
Data Commissioner of appropriate safeguards (s.48(a)), which may rest on
the destination having commensurate data protection law (s.48(b)), or a
necessity listed in s.48(c). **Sensitive personal data is processed out
of Kenya only with the data subject's consent and confirmed safeguards**
(s.49(1)).

**The production server is a transfer while it runs in France** (ADR
0017). It stops being one when it moves to Kenya under ADR 0035, with a
provider that commits in writing to keeping the data there. A later move
abroad would bring it back under this rule.

Whatever personal data still leaves Kenya may do so only while both are
true:

- **UCESCO keeps the proof of safeguards** it can give the Data
  Commissioner: the measures in rule 7, the recipient's processor terms,
  and any commensurate-law argument under s.48(b). This ADR does not
  claim that any destination's law meets s.48(b), or that the Data
  Commissioner accepts it. UCESCO's transfer file must establish that.
  The Data Commissioner may ask for this proof to be demonstrated, and may
  prohibit, suspend or condition the transfer (s.49(2), (3)).
- **UCESCO holds each volunteer's consent** before their emergency
  contacts, or any other sensitive personal data, are processed out of
  Kenya. UCESCO bears the burden of proving that consent (s.32(1)). A
  volunteer may withdraw it at any time (s.32(2)); the data is then
  removed from that processing.

What this covers:

- **Production in France, until it moves to Kenya.** It holds the real
  volunteer data, sensitive data included, and is destroyed with every
  copy when production runs in Kenya (ADR 0017).
- **The off-site backup, if its destination is abroad.** A destination in
  Kenya is preferred. Abroad, an `age`-encrypted file whose key the
  destination does not hold is the safeguard, and the destination's
  country is named in the ADR that chooses it.
- **Anthropic**, which receives personal data, sensitive data included,
  through the API (rule 8).
- **Any other third-party service** that receives personal data (rule 8).

The Cabinet Secretary may require some processing to run on a server in
Kenya (s.50). No such rule is known to cover this processing; hosting in
Kenya under ADR 0035 already meets one if it is prescribed.

### 4. Volunteers are told before their data is collected

Personal data is collected directly from the data subject (s.28(1)).
Before collecting it, UCESCO tells the volunteer, in so far as
practicable (s.29):

- (a) their rights under s.26;
- (b) that personal data is being collected;
- (c) the purpose;
- (d) the third parties it has been or will be transferred to, and the
  safeguards;
- (e) UCESCO's contact details, and whether any other entity may receive
  the data;
- (f) the technical and organisational security measures;
- (g) whether the collection is required by law, and whether it is
  voluntary or mandatory;
- (h) the consequences of not providing some or all of it.

**This is a written privacy notice, given in two ways.**

- **A volunteer who registers through the portal** (ADR 0052) reads a
  layered notice on the sign-up page, with the full notice one link away,
  and must acknowledge it before an account is created. The date is
  stored as `Volunteer::$privacyNoticeAcknowledgedAt`. The same portal
  asks the s.49(1) consent rule 3 requires for gender and emergency
  contacts, stored as `Volunteer::$sensitiveDataConsentAt`. Without it
  those fields can't be filled in, and withdrawing it clears them. The
  portal stays off in production until UCESCO agrees the texts.
- **A volunteer UCESCO enters itself** is given the notice at onboarding,
  and that conversation is where UCESCO gathers and records any consent
  the processing needs, including s.49(1) consent where rule 3 requires
  it.

The notice describes the data UCESCO Volunteers actually holds, so a new field
updates the notice, in the app and on paper alike.

Emergency contacts are data about the relatives, collected through the
volunteer rather than from the relatives themselves. That indirect
collection rests on s.28(2)(f)(iii): the protection of the interests of
the data subject or another person.

### 5. Staff can carry out every data-subject right from the app

A volunteer has the rights to be informed, to access their data, to
object, and to have false or misleading data corrected or deleted
(s.26). For a minor, or a person with a disability, a parent, guardian or
administrator exercises them; otherwise any person the data subject
authorises may (s.27). Staff must be able to:

- **Export one volunteer's data** in a structured, commonly used and
  machine-readable format (s.38(1)), within 30 days of the request
  (s.38(6)). Other people's data, such as a fellow volunteer on the same
  activity, stays out of it where it would affect their rights
  (s.38(5)(b)).
- **Correct any field** without undue delay (s.40(1)(a)).
- **Erase or anonymise a volunteer**, including one with activities,
  without undue delay (s.40(1)(b)). Anonymisation keeps the activity rows
  so reports still count them, and removes every identifier so the
  volunteer can no longer be identified (s.2, "anonymisation"). The
  delete-guard that refuses to delete a volunteer with activities is not
  a reason to keep their identity.
- **Restrict a volunteer's processing** (s.34): while accuracy is
  contested, when the data is no longer needed but a legal claim needs
  it, when the volunteer asks for restriction instead of erasure, or while
  an objection (s.36) is being assessed. Restricted data is only stored,
  or used with consent or for a legal claim (s.34(2)(a)), and UCESCO tells
  the volunteer before lifting the restriction (s.34(2)(b)). Where data
  that would otherwise be erased is needed as evidence, it is restricted
  instead (s.40(3)).
- **Pass a correction or erasure on** to any processor or third party that
  holds the data (s.40(2)).

The General Regulations 2021, as the Securiti summary reports them, set
shorter deadlines: 7 days for access and 14 days for rectification. They
must be confirmed against the gazetted Regulations.

### 6. Every store has a time bound, enforced in code or in the runbook

Personal data is kept only as long as reasonably necessary for its
purpose (s.39(1)), then deleted, erased, anonymised or pseudonymised
(s.39(2)). UCESCO needs mechanisms that make the time limits hold
(s.34(3)). So **every store in rule 1's table has a time bound, and the
code or the deployment runbook enforces it.** This includes:

- **OAuth token rows.** Expiry stops a token working but leaves its row,
  with the staff email, in the table. `app:oauth:prune` removes the row once
  it has expired and no refresh token needs it, so at most 30 days past its
  last refresh, and the runbook must schedule that command (ADR 0050).
- **A volunteer's record after their last stay.** UCESCO sets the period;
  at its end the volunteer is anonymised as in rule 5.
- **The access log.** A rotation by size alone is not a time bound: at
  low traffic, 10 MiB × 3 can hold years.
- **Local and off-site backups.** An expired volunteer who is still in a
  backup is still retained. "Keep everything" is not allowed on any copy,
  the off-site one included; its retention is stated in the ADR that
  chooses the destination.

Reports may keep anonymised activity counts indefinitely. Retention for
statistical purposes is allowed (s.39(1)(d)), provided nothing is
published in a form that identifies anyone (s.53(1)).

### 7. Security measures are rules a change must keep

UCESCO and its processors implement technical and organisational measures
that apply the principles by design and by default, both when the means
are chosen and during the processing (s.41(1), (2)), with regard to the
state of technology, cost, risk and the nature of the data (s.42(1)). The
measures s.41(4) lists are in place, and a change must keep them:

- **Every page is behind a login**, except the portal's sign-up,
  privacy notice and login pages (ADR 0052), and admin screens
  (`/usage`, users, sign-ins, errors) are behind `ROLE_ADMIN`.
- **A volunteer reaches only their own record**, through a separate
  firewall, and `ROLE_VOLUNTEER` never inherits `ROLE_USER` (ADR 0052).
- **Passwords are stored only as hashes**, and logins are throttled.
- **Traffic is TLS only.**
- **Uploaded photos are re-encoded**, which strips EXIF and GPS
  (ADR 0032).
- **Passport numbers are encrypted at rest** with a runtime key that never
  travels with the database or the image (ADR 0033; s.41(4)(c)).
- **The repository, fixtures and backlog cards hold no personal data**
  beyond what ADR 0012 admits: first names as the rosters give them, no
  contact details, no children, no donors.
- **The off-site backup is encrypted** so that the destination cannot
  read it.
- **The restore drill is run** (s.41(4)(d)): restoring availability and
  access after an incident is a duty, not a habit.
- **Everyone acting for UCESCO or a processor follows these measures**
  (s.42(4)). That includes an AI coding agent with access to a production
  copy.
- **The API and MCP server are read-only and admin-only**, behind OAuth
  tokens that a demotion or deactivation ends at once, and reads are
  recorded in `api_access`. The passport number never reaches them
  (ADR 0050).

[ADR 0029](0029-export-every-list-view-to-csv-or-xlsx-with-openspout-open-to-all-signed-in-staff.md)'s
rule that anyone who can view a list may export it holds because only
staff see a list. Any other role given access to a list reopens it.

### 8. No new processor or third party without an ADR

A new service that receives personal data (analytics, error reporting,
mail, an AI assistant, a CDN, a backup destination) needs an ADR naming
the service, its contract terms under s.42(2), and its transfer basis
under rule 3. This is the same line
[ADR 0021](0021-read-usage-from-an-in-app-usage-screen-over-the-caddy-access-log.md)
and
[ADR 0031](0031-show-production-errors-on-an-in-app-admin-screen-over-a-rotating-json-error-log.md)
drew for analytics and error SaaS. A controller that discloses personal
data incompatibly with its purpose, or a processor that discloses it
without the controller's prior authority, commits an offence (s.72(1),
(2)).

**Anthropic is such a processor.** Through the API and MCP server of
ADR 0050, Anthropic receives, outside Kenya, what each read returns:
volunteers' identity, contact and profile data, photos, stays and
activities, staff names and emails, and sensitive personal data including
emergency contacts and gender. Free text such as notes and the legacy
record can carry more of it. The passport number stays out.

**OpenAI is also such a processor**, through the ChatGPT connection of
[ADR 0051](0051-connect-chatgpt-through-a-seeded-public-oauth-client.md),
which records an accepted, open exception to this rule.

More than one admin may connect, each through their own Claude account, so
the terms that apply can differ by account.

The maintainer states that UCESCO has authorised this processing and holds
the required consents. This ADR records that statement and nothing beyond
it: it names no contract, and it makes no finding that the transfer meets
s.48 or s.49. The rules stand. UCESCO keeps the proof of safeguards (s.48),
bears the burden of proving consent (s.32(1)), and its transfer file must
establish Anthropic's terms under s.42(2) and the transfer basis under
rule 3.

The other rules apply to this processing like any other:

- **Withdrawal.** A volunteer who registered through the portal withdraws
  their sensitive-data consent there, which clears gender and emergency
  contacts. For anyone else UCESCO handles a withdrawal under s.32(2) by
  hand: staff clear the withdrawn fields on the volunteer's record. Either
  way the next read no longer returns them. The API excludes no one by
  itself: any admin token reads whatever is on the record.
- **Notice.** The privacy notice names Anthropic and its safeguards
  (rule 4, s.29(d)).
- **Correction and erasure.** A correction or erasure is passed on to
  Anthropic where it holds the data (rule 5, s.40(2)).
- **Impact assessment.** UCESCO's screening covers this processing
  (rule 11, s.31).

### 9. A breach is notified on the Act's clock

Where personal data has been accessed or acquired by an unauthorised
person and there is a real risk of harm (s.43(1)):

- **The processor tells the controller** without delay and, where
  reasonably practicable, within 48 hours of becoming aware (s.43(3)).
  In practice, the maintainer or the hosting provider tells UCESCO.
- **UCESCO tells the Data Commissioner** without delay, within 72 hours
  of becoming aware (s.43(1)(a)). A later notification gives the reasons
  for the delay (s.43(2)).
- **UCESCO tells the affected volunteers in writing** within a reasonably
  practicable period (s.43(1)(b)), unless appropriate safeguards such as
  encryption protect the affected data (s.43(6)).
- **The notification covers** the nature of the breach, the measures
  taken or intended, what the data subject can do to limit the harm, the
  unauthorised person's identity where known, and a contact point
  (s.43(5)). It may be given in phases (s.43(7)).
- **UCESCO records** the facts, the effects and the remedial action
  (s.43(8)).

The procedure lives in the deployment runbook
([`deployment-plan.md`](../project/deployment-plan.md) §11), where
whoever finds a breach will look.

### 10. UCESCO Volunteers does not record children as volunteers

Personal data about a child is processed only with a parent's or
guardian's consent, in a way that protects the child's best interests,
and with mechanisms for age verification and consent (s.33(1), (2)).
UCESCO Volunteers has neither, so **it does not record minors as volunteers**: a
date of birth under 18 is refused. Children named in UCESCO's source
material, such as sponsored children in the WhatsApp exports, never enter
git or the database (ADR 0012).

### 11. Governance stays with UCESCO

These duties belong to UCESCO as data controller. The code cannot perform
them:

- **Registration.** No one may act as a data controller or processor
  unless registered with the Data Commissioner (s.18(1)), subject to the
  thresholds the Commissioner prescribes (s.18(2)), which are in the
  Registration Regulations 2021. UCESCO assesses whether it must
  register, and a controller that must and does not commits an offence
  (s.19(7)). A registered controller notifies changes to its particulars
  (s.19(5)).
- **A contact point.** A data protection officer is optional (s.24(1)),
  but the privacy notice needs UCESCO's contact details (s.29(e)) and a
  breach notification needs a contact point (s.43(5)(e)). UCESCO
  publishes one.
- **Impact assessment.** Processing likely to result in high risk needs
  a data protection impact assessment beforehand (s.31(1)), submitted 60
  days before the processing (s.31(5)). UCESCO screens UCESCO Volunteers' processing
  against that test and keeps the result.
- **Transfer proof and consents** (rule 3).
- **Ownership of the domain and DNS**, which are UCESCO's
  (`volunteers.ucesco.org`), **and of the production hosting account**,
  which is the maintainer's personal Gandi account while production runs
  in France (ADR 0017), and UCESCO's, with the Kenyan provider, never the
  maintainer's, once it moves (ADR 0035).

**Automated decisions and commercial use.** UCESCO Volunteers takes no decision based
solely on automated processing (s.35) and makes no commercial use of
personal data (s.37). Claude, read through ADR 0050, answers an admin who
decides, and it can change nothing in the app. An AI assistant that ranks,
scores or selects volunteers, Claude used that way included, reopens this
ADR.

## Consequences

- **Positive:**
  - The Act's duties sit in one checklist with section numbers, instead
    of being rediscovered feature by feature.
  - The rules the app already follows (login-only, sign-ins bounded to 90
    days, EXIF stripping, passport encryption, no analytics SaaS) are
    tied to the sections that require them, so a change that undoes one
    shows what it breaks.
  - UCESCO can see which duties are its own and which the code supports.
- **Negative / trade-offs:**
  - **Notice and consent fall on UCESCO staff** for every volunteer they
    enter themselves, at onboarding, on paper or equivalent, and they must
    keep the proof. The portal records both, dated, for volunteers who
    register there.
  - **Sensitive data abroad depends on a signed consent.** Under s.49(1),
    without it emergency contacts or gender may not be processed outside
    Kenya: not on a server, backup destination or service abroad. The
    Claude connection is such a service.
  - **A withdrawal clears the field from the whole app**, not just this
    processing, so a withdrawn emergency contact is gone from the screens
    too. It doesn't reach what Claude has already read. Only the portal
    records consent per volunteer; for anyone else a withdrawal under
    s.32(2) rests on UCESCO's staff clearing the field by hand.
  - **Anonymisation, restriction, per-volunteer export and time-bound
    retention cost code** that no screen needed before.
  - **The exposure is real.** An administrative fine of up to KES 5
    million or 1% of the preceding year's annual turnover, whichever is
    lower (s.63). Compensation to a data subject for damage, including
    distress (s.65). For an offence with no specific penalty, a fine of up
    to KES 3 million, up to 10 years' imprisonment, or both (s.73).
    Failing to register when required is an offence (s.19(7)).
- **Reversibility:** the rules are cheap to change, since each is a
  paragraph here and a check in code. Data already transferred, exported
  or disclosed cannot be recalled.

## Alternatives considered

### 1. Keep compliance scattered across feature ADRs

**Rejected.** No record held the Act's duties in one place, and that is
how the s.49(1) consent requirement for emergency
contacts processed outside Kenya went unnoticed across the hosting ADR and
ADR 0032.

### 2. Host production abroad and carry the transfer under rule 3

**Rejected as the lasting arrangement.** A server in South Africa or
France is a transfer for as long as it runs: UCESCO would keep s.48 proof
of safeguards and gather s.49(1) consent for every sensitive field,
indefinitely, with no data protection officer to own the file. ADR 0035
moves production to Kenya instead; the server in France (ADR 0017) carries
that burden only until then. Rule 3 stays the general rule for whatever
else leaves Kenya, and rules 6 and 7 apply wherever the data sits.

### 3. Rely on the s.45(a) not-for-profit ground for sensitive data

**Rejected.** s.45(a) covers a foundation, association or other
not-for-profit body only where it has a political, philosophical,
religious or trade union aim. UCESCO's aim is community development.

### 4. Gather notice and consent in the app only

**Rejected.** Only volunteers who register through the portal ever see
the app. The many UCESCO enters itself, from the legacy workbook or at
onboarding, never log in, so for them consent is gathered and recorded by
UCESCO at onboarding; as
[`docs/brainstorm/06`](../brainstorm/06-usage-analytics-cockpit.md) put
it, consent here is a conversation, not a banner.

## Sources

- Data Protection Act No. 24 of 2019 (text):
  <https://www.kentrade.go.ke/wp-content/uploads/2022/09/Data-Protection-Act-1.pdf>
- ODPC, Data protection laws of Kenya (Act + General, Registration, and
  Complaints Handling and Enforcement Regulations 2021):
  <https://www.odpc.go.ke/data-protection-laws-kenya/>
- Securiti, Kenya DPA overview:
  <https://securiti.ai/kenya-data-protection-act-dpa/>
- Dimeri, Data Protection Act Kenya guide:
  <https://www.dimeri.ai/blog/guides/data-protection-act-kenya>

This is not legal advice. The Regulations' deadlines and registration
thresholds must be confirmed against the gazetted Regulations or with the
ODPC.
