# Brainstorm — Country-first sign-up and phone country code

**Date:** 2026-12-07
**Author:** <ronan.guilloux@gmail.com>
**Related:** [`CLAUDE.md`](../../CLAUDE.md),
[brainstorm 19](19-volunteer-self-registration-portal.md),
[ADR 0023](../adr/0023-degrade-malformed-query-input-to-a-default.md),
[ADR 0052](../adr/0052-let-volunteers-register-and-update-their-own-profile-through-a-separate-portal-firewall.md),
[ADR 0053](../adr/0053-serve-the-staff-screens-under-admin-and-the-volunteer-portal-at-the-root.md),
[`../adr/`](../adr/)

---

## Primary audience

The people who use it are applicants on `/join`: international volunteers,
who go on to the full form, and people living in Kenya or Uganda, who are
sent elsewhere. Also UCESCO staff, who stop chasing applicants for a
missing country code.

The people who read this file are whoever writes the ADR for this change,
or later touches the join flow or the phone field, and needs to know why
the country comes first and why it's the country of residence.

## Desired impact

UCESCO's CEO sent two requests about the portal. The first, verbatim:

> One small but important suggestion: When filling in the contact details,
> could you please include an option for users to select their country
> code first, followed by entering their phone number? Many people forget
> to include their international dialing code, which makes it difficult
> for us to identify their country of origin unless we already know where
> they are coming from. This often leads to unnecessary delays as we have
> to follow up or figure out the correct country code. Having a
> country-code selection option before the phone number field would make
> the process much easier, faster and more efficient for everyone.

The second:

> Make country selection the very first step before an applicant can
> proceed with the rest of the application form.
>
> - Applicants from Kenya and Uganda: once they select either, the system
>   should display a message informing them that they do not need to
>   complete the online application form (UCESCO wants to prevent this from
>   happening at all). Instead, they should either visit UCESCO offices
>   physically with their CV and relevant supporting documents, or send
>   their CV and application letter to <info@ucesco.org>.
> - Applicants from other countries proceed with the full online
>   application (personal details, contact information, travel details...).
>
> Objective: simplify the application, avoid collecting unnecessary travel
> information from local applicants, make recruitment more efficient.

It has worked if all of this holds:

- `/join` asks for a country before anything else. Kenya or Uganda shows
  the in-person or email notice and no form; there is no way to an account
  from there.
- Any other country leads to the sign-up form, and the new record has that
  country as `countryOfResidence`.
- Every phone number, entered on the portal or on the staff volunteer
  form, is stored in one international format, `+254 712 345678`. A local
  `0712 345678` with Kenya picked comes out the same.
- Staff no longer follow up an applicant to learn their dialling code.

## The "Options Not Taken"

- **Gate on nationality.** It would turn away a Kenyan living abroad, who
  needs the full application and its travel details, and let a foreigner
  living in Nairobi fill in travel details they don't need. The CEO's own
  words, "local applicants" and "travel information", are about where
  someone lives, so the gate reads the country of residence.
- **A hand-written country-to-code map.** About 245 lines to keep up by
  hand, and no validation: a number missing a digit or typed with its
  local `0` would go in unchecked. `giggsey/libphonenumber-for-php-lite`
  carries the codes, checks the number is possible and normalises it. The
  country names come from Symfony Intl, already installed.
- **The country-code field on the portal only.** Staff would keep typing
  free-form numbers, so the same volunteer's phone would be stored two
  ways depending on who entered it. The field is on both forms.
- **Office addresses on the Kenya and Uganda notice.** They live in
  `Branch` data, and putting them on a public, logged-out page publishes
  that data. The notice names `info@ucesco.org` and "a UCESCO office"
  until UCESCO confirms which addresses to show.

## Constraints

- **Imported phone numbers don't all parse.** Legacy records hold numbers
  as typed. A stored value that doesn't parse is shown as is and kept
  while nobody edits it, so it never blocks an unrelated save.
- **Emergency contacts stay free text.** They are out of this change.
- **The country is a query parameter.** A code that isn't a country is
  refused with a 400, not degraded
  ([ADR 0023](../adr/0023-degrade-malformed-query-input-to-a-default.md)).
- **A new runtime dependency.** The phone library is a plain package, not
  a bundle, so nothing needs wiring under `allow-contrib: false`.
