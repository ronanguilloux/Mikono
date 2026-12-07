# 0037. Record a volunteer's gender for accommodation pairing

Date: 2026-12-07

## Status

Proposed

## Context

UCESCO houses some of its volunteers in shared accommodation, and the
Volunteer Manager pairs them into rooms. To do that she needs to know each
volunteer's gender. Without a field she guesses from a first name or a
photo, or keeps the answer in `notes`.

Sex is sensitive personal data under Kenya's Data Protection Act 2019
(s.2;
[ADR 0034](0034-comply-with-kenyas-data-protection-act-2019.md), rule 2).
Production is to be hosted in Kenya
([ADR 0035](0035-host-production-on-a-compute-engine-e2-small-in-johannesburg.md)),
where the server needs no s.49(1) consent. Until then it runs in France
([ADR 0017](0017-host-production-on-gandicloud-vps-in-france.md)),
and any processing of a sensitive field outside Kenya, that server
included, does (ADR 0034, rule 3).

## Decision

**A volunteer has an optional gender, drawn from a fixed four-value enum
and recorded to pair volunteers for shared accommodation. Admins can also
read it through the API.**

- **Shape.** `Volunteer::$gender` is a nullable `App\Enum\Gender` (`female`,
  `male`, `other`, `prefer_not_to_say`), stored as a plain string column
  like the app's other enums. The volunteer form offers it as an optional
  select whose help text reads "Used to pair volunteers for shared
  accommodation. Admins can also read it through Claude."
- **Null is not "Prefer not to say".** Null means nobody asked or nobody
  recorded the answer; `prefer_not_to_say` means the volunteer was asked
  and declined. Don't collapse them.
- **"Other" and "Prefer not to say" exist so the VM never has to guess.**
  Every answer a volunteer can give has a value.
- **A fixed enum, not an entity.** Unlike `Skill` and `Branch`, the list
  never changes, so it has no table and no CRUD screen.
- **Purpose: accommodation pairing, and answering an admin's questions
  about volunteers through Claude**
  ([ADR 0050](0050-expose-a-read-only-api-and-mcp-server-to-claude-behind-oauth.md)).
- **Ground.** The obligations limb of s.45(c): UCESCO's obligations
  towards the volunteers it places and houses. Not vital interests, which
  a room allocation does not engage, and not s.45(a), which ADR 0034
  rejects for UCESCO.
- **Consent.** If the field is processed outside Kenya, UCESCO records
  each volunteer's s.49(1) consent the same way it does for emergency
  contacts: at onboarding, alongside the privacy notice (ADR 0034, rules 3
  and 4). A withdrawal empties the field.
- **Retention.** The same as the volunteer row (ADR 0034, rule 6): it goes
  when the volunteer is anonymised.
- **Where it appears.** The volunteer profile page (`[data-profile]`), the
  edit form, the admin-only whole-database zip
  ([ADR 0039](0039-export-the-whole-database-as-an-admin-only-zip-of-per-table-csvs.md))
  and the admin-only API and MCP tools, which send it to Anthropic outside
  Kenya.
  The volunteer list, its CSV and `.xlsx` exports
  ([ADR 0029](0029-export-every-list-view-to-csv-or-xlsx-with-openspout-open-to-all-signed-in-staff.md))
  and `/reports/volunteers` may carry it too, with no change to this ADR.
- **Kept out of** the dev fixtures (`VolunteerFactory` leaves it null)
  and `Volunteer::isProfileIncomplete()`, so a missing gender never nudges
  staff to ask for it.

## Consequences

- **Positive:**
  - The VM pairs rooms from a recorded answer instead of a guess.
  - The field is filterable in code if a pairing screen or a list ever
    needs it, which free text would not be.
- **Negative / trade-offs:**
  - The privacy notice must mention the field, and if it is processed
    outside Kenya, UCESCO staff gather and keep proof of one more s.49(1)
    consent at onboarding.
- **Reversibility:** cheap. Dropping the column and the enum removes it;
  data already collected is removed with them.

## Alternatives considered

### 1. A free-text field

**Rejected.** "F", "female" and "woman" can't be filtered or paired.

### 2. Female and Male only

**Rejected.** A volunteer who is neither, or who declines to say, would
force the VM to guess or leave the field empty, and an empty field would
no longer tell "not asked" from "declined".

### 3. A CRUD-managed entity, like `Skill`

**Rejected.** The list never changes, so a table, a seeding migration and
an admin screen would cost code for nothing.
