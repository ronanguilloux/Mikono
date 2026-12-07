# 0054. Store phone numbers in international format from a country code and a number

Date: 2026-12-07

## Status

Accepted

## Context

A volunteer's `phone` was a free-text field, on the staff volunteer form
and on the portal's About page
([ADR 0052](0052-let-volunteers-register-and-update-their-own-profile-through-a-separate-portal-firewall.md)).
Applicants typed their local number without the dialling code, so UCESCO
couldn't tell where they were from. UCESCO's CEO
raised it in December 2026. The narrative is in
[`docs/brainstorm/20`](../brainstorm/20-country-first-sign-up-and-phone-country-code.md).

The forces:

- **One column, many readers.** `phone` is a single string that `/api`,
  `/mcp`, the list exports and the database export already serve
  ([ADR 0050](0050-expose-a-read-only-api-and-mcp-server-to-claude-behind-oauth.md),
  [ADR 0029](0029-export-every-list-view-to-csv-or-xlsx-with-openspout-open-to-all-signed-in-staff.md),
  [ADR 0039](0039-export-the-whole-database-as-an-admin-only-zip-of-per-table-csvs.md)).
- **Imported legacy records** hold whatever was typed in the workbook,
  including values that are not phone numbers at all ("ask Edna"). UCESCO
  directed that legacy data be kept
  ([ADR 0034](0034-comply-with-kenyas-data-protection-act-2019.md)).
- **Dialling codes and number lengths change** country by country; a
  hand-kept table would drift.
- **Contrib recipes are wired by hand** (`allow-contrib: false`,
  [ADR 0003](0003-adopt-docker-frankenphp-symfony-sqlite-tailwind-for-volunteer-manager.md)).

## Decision

**A volunteer's phone is entered as a country code picked from a list,
then the number, and stored in the existing `phone` column in
libphonenumber's international format, "+254 712 345678".**

### 1. One form type, on both forms

`App\Form\PhoneNumberType` is a compound type with two children:

- `region`: a `ChoiceType` labelled "Kenya (+254)", one entry per region
  libphonenumber supports that has a Symfony Intl country name, sorted by
  name, with the placeholder "Code";
- `number`: a `TelType`.

It backs `phone` in both `PortalSectionFormType` (the About page) and the
staff `VolunteerFormType`, so staff and volunteers write the same format.
Its `default_region` option preselects the code from the volunteer's
`countryOfResidence`. On the portal, `preferred_regions` puts the same
countries on top as the portal's country lists (ADR 0052, §12); the staff
form passes none and stays alphabetical. The `phone_number_widget` block in
`templates/form/tailwind_theme.html.twig` draws the two side by side.

### 2. Parsing and storage

- The number is parsed against the picked region: a local "0712 345678"
  with Kenya picked becomes "+254 712 345678". A number that starts with
  `+` carries its own code, and the picked one is ignored.
- A number that doesn't parse, or that `isPossibleNumber` rejects, is a
  form error, "Pick the country code, then the number, for example 712
  345678.", and the page answers 422.
- **Storage is unchanged:** one `phone` string, no migration, nothing new
  in the API, the exports or the data maps.

### 3. Legacy values survive an unrelated save

A stored value that doesn't parse is shown as typed in the number field,
with no code picked. Submitted untouched, it is kept as it is. **This
escape hatch must stay**: without it, an imported "ask Edna" would refuse
every save of that volunteer, whatever was being edited. Existing values
are not migrated; each is normalised the next time someone edits it.

### 4. The dependency

The parsing and the region list come from
`giggsey/libphonenumber-for-php-lite` (^9.0), a port of Google's
libphonenumber metadata. It is a plain library with no bundle or recipe,
so `allow-contrib` stays false.

### 5. Out of scope

Emergency contacts stay free text: a name, a relationship and a number in
one field, which this type doesn't fit.

## Consequences

- **Positive:**
  - Every phone saved from now on carries its country code, so UCESCO can
    see where the volunteer is from.
  - One format across the portal, the staff form, `/api`, `/mcp` and every
    export.
  - Numbering rules come from maintained metadata, not a table kept here.
- **Negative / trade-offs:**
  - Until each is edited, legacy values stay in their old shape, so the
    column holds two formats and a reader of an export can't assume `+`.
  - A new runtime dependency, whose metadata has to be kept current with
    `composer update`.
  - `isPossibleNumber` checks length only: a number of the right length
    that isn't assigned is accepted.
  - A long country list to scroll on a phone, mitigated by the
    preselection from the country of residence.
- **Reversibility:** cheap. The column never changed, so going back to a
  text field is a form change; numbers already normalised stay valid
  text.

## Alternatives considered

### 1. A hand-written country-to-code map

**Rejected.** It gives the code but validates nothing, so a wrong-length
number would still be stored, and the map would need upkeep whenever a
dialling plan changes. libphonenumber carries both, maintained upstream.

### 2. Keep free text, with help text asking for the country code

**Rejected.** That is what applicants already ignored: the field had no
code in exactly the cases UCESCO complained about.

### 3. Apply it on the portal only

**Rejected.** Staff entering a number would keep writing the old shape,
and the column would never converge on one format. The owner chose both
forms so the stored value means the same thing whoever typed it.

### 4. Normalise every existing value in a migration

**Rejected.** Many imported values don't parse, and guessing their
country would write wrong codes into records UCESCO directed be kept as
they are. Normalising on the next edit puts a person in front of each one.
