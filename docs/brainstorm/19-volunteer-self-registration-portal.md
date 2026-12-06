# Brainstorm — Volunteer self-registration portal

**Date:** 2026-12-05
**Author:** <ronan.guilloux@gmail.com>
**Related:** [`CLAUDE.md`](../../CLAUDE.md),
[privacy notice and consent card](../project/backlog/volunteer-privacy-notice-and-consent.md),
[personal data retention card](../project/backlog/personal-data-retention.md),
[Kenyan production host card](../project/backlog/choose-kenyan-production-host.md),
[ADR 0026](../adr/0026-attach-volunteers-to-branches-through-dated-stays-and-derive-active-from-them.md),
[ADR 0028](../adr/0028-record-login-attempts-with-identifier-and-ip-for-90-days-admin-only.md),
[ADR 0029](../adr/0029-export-every-list-view-to-csv-or-xlsx-with-openspout-open-to-all-signed-in-staff.md),
[ADR 0033](../adr/0033-encrypt-passport-numbers-at-rest-with-a-runtime-sodium-key.md),
[ADR 0034](../adr/0034-comply-with-kenyas-data-protection-act-2019.md),
[ADR 0037](../adr/0037-record-a-volunteers-gender-for-accommodation-pairing.md),
[ADR 0038](../adr/0038-record-achievements-on-a-volunteers-stay.md),
[ADR 0043](../adr/0043-record-who-added-and-last-edited-volunteers-stays-achievements-activities-projects-and-programs.md),
[ADR 0050](../adr/0050-expose-a-read-only-api-and-mcp-server-to-claude-behind-oauth.md),
[`../adr/`](../adr/)

---

## Primary audience

The people who use it are volunteers, international and Kenyan, mostly on
a phone and often on a slow connection. On the other side is the
Volunteer Manager (Edna), who today types every profile herself and will
read what volunteers enter. Source: Ronan, 2026-12-05.

The people who read this file are whoever builds the portal, reviews it,
or writes the ADR that locks it in, and who needs to know why the account
sits apart from the profile and why the form is shaped the way it is.

## Desired impact

Ronan's request, made in French on 2026-12-05: a public form, with no
login needed to start, where volunteers sign up and give the VM their
personal data. The minimum needed to save includes a password, with the
email as login, so that a volunteer can come back later and carry on. This
volunteer account is the first brick of a future volunteer-facing
platform. A forgotten-password flow, email codes, Google or Apple sign-in
and an email provider that passes SPF, DKIM and DMARC are explicitly
**later**.

The milestone has worked if all of this holds:

- A volunteer on a phone creates an account at `/join` with four inputs
  (first name, email, password, the privacy notice tick) and lands on the
  first section page, already logged in.
- Six short section pages follow, each saved on Continue. A volunteer who
  drops out halfway, or loses the connection, loses at most the page they
  were on, and finds the rest after logging back in at `/my/login`.
- A volunteer with no stay declares their first one. It counts at once in
  their status, the batch form, `/matches` and capacity, and carries a
  **Self-declared** badge until UCESCO saves it once.
- Edna sees who signed up online: a "New sign-ups" count in the nav, an
  `Online` badge and a filter on the volunteer list, and the sign-up and
  last-update dates on the volunteer page. She stops retyping profiles.
- A volunteer session reaches no staff page, no export and no `/api`, and
  a forged POST carrying an internal field (`notes`, `supervisor`) is
  refused.
- Gender and emergency contacts can't be saved without the sensitive-data
  consent, and withdrawing it clears them.
- In production the portal answers 404 until UCESCO has agreed the privacy
  text and the password-reset and email card is done. Launching before
  both would be a failure, whatever the code does.
- The VM's personal phone number appears nowhere in the repo.

### What was decided, and why

- **A separate `VolunteerAccount` behind its own `portal` firewall.** The
  login identifier must be unique, but `volunteer.email` is optional,
  non-unique, and legacy data may share one. A staff edit of the contact
  email must never change someone's login. The password hash stays out of
  the entity that `/api`, `/mcp` and every export serve. Reset tokens,
  verification and OAuth identities will grow on the account, not on the
  profile. Removing a volunteer's access means deleting one row. The
  firewall has its own context, so a staff session and a volunteer session
  never see each other, and `ROLE_VOLUNTEER` never sits under `ROLE_USER`.
- **An email already on file is refused.** The check covers every account
  and every `volunteer.email`, case-insensitive. The message sends the
  visitor to log in, mentions the coming password reset, and gives the
  organisation's address, never the VM's own details. This reveals which
  emails UCESCO holds; the trade-off was accepted and the join page is
  rate-limited instead.
- **What volunteers can edit, and what stays UCESCO's.** Volunteers edit
  every profile field, emergency contacts, gender, passport number and
  expiry and the photo included. `notes`, `supervisor`, `driveFolderUrl`,
  `legacyRecord`, activities and achievements stay with UCESCO, and the
  portal form never adds those fields.
- **An account step, then six section pages:** about you, contacts, stay,
  background, social, passport and photo. A progress indicator says
  "Step n of 6", with "Save and continue" and "Save and finish later".
- **Password handling.** One field with a Show/Hide toggle and no confirm
  field. At least 15 characters, with a live "n / 15 characters" counter.
  No composition rules, paste allowed, breached passwords refused on the
  server. No home-made generator: the right `autocomplete` attributes let
  the browser suggest and save one.
- **A layered privacy notice and one s.49 consent.** A short notice tops
  `/join`, with a full notice page, both marked as drafts to be agreed with
  UCESCO; unsettled facts stay in visible brackets, so nothing false is
  claimed. One consent covers the two sensitive answers that reach
  processors outside Kenya through the API: gender and emergency contacts
  ([ADR 0034](../adr/0034-comply-with-kenyas-data-protection-act-2019.md)
  rules 2–3,
  [ADR 0050](../adr/0050-expose-a-read-only-api-and-mcp-server-to-claude-behind-oauth.md)).
  Without it both fields are disabled, and withdrawing it clears them
  (s.32(2)).
- **The first stay is self-declared and then read-only.** A volunteer with
  no stay at all may create one real stay: branch, start, end. From that
  moment they can only read it, and every later stay is the VM's to add.
  Any save by UCESCO confirms it and removes the badge.
- **The VM's contact box, logged-in only.** Every `/my/*` page shows the
  VM's name, WhatsApp link and email; no logged-out page does. The values
  come from environment variables set in production, with placeholders in
  the committed `.env`, so a change of VM needs no deploy.
- **Production gated by an environment flag** until the privacy text is
  agreed and the reset and email card, moved to **Now**, is done.

This overturns three standing decisions, which is why it needs an ADR:
"volunteers never log in" in
[ADR 0034](../adr/0034-comply-with-kenyas-data-protection-act-2019.md),
the caveat in
[ADR 0029](../adr/0029-export-every-list-view-to-csv-or-xlsx-with-openspout-open-to-all-signed-in-staff.md)
that holds only while every signed-in user is staff, and the rule in
[ADR 0026](../adr/0026-attach-volunteers-to-branches-through-dated-stays-and-derive-active-from-them.md)
that only UCESCO creates stays.

## The "Options Not Taken"

### The UX review that reshaped the first draft

The first draft was one long form with a confirm-password field and a
composition rule. A review against published evidence changed it:

- **Forced account creation.** Baymard finds that 18% of shoppers abandon
  a checkout because it makes them create an account
  ([Baymard, cart abandonment](https://baymard.com/learn/reduce-cart-abandonment)).
  That's e-commerce, not volunteering, so the number doesn't transfer as
  such. The account still stays, because coming back later needs one, but
  it shrank to four inputs and is followed at once by saved progress.
- **One thing per page.** GOV.UK splits long forms into short pages, each
  asking one thing or a small group
  ([form structure](https://www.gov.uk/service-manual/design/form-structure),
  [one thing per page](https://designnotes.blog.gov.uk/2015/07/03/one-thing-per-page/)).
  Six section pages are a compromise between that and the number of taps
  on a phone.
- **Show password instead of confirm.** GOV.UK replaced confirm fields with
  a show-password toggle
  ([GOV.UK technology blog](https://technology.blog.gov.uk/2021/04/19/simple-things-are-complicated-making-a-show-password-)).
  The evidence here is thin: the figure usually quoted for removing the
  confirm field comes from a vendor case study, not independent research.
- **Password rules.** NIST SP 800-63B rev. 4 asks for at least 15
  characters for a single-factor password, no composition rules, a check
  against breached-password lists, and paste allowed
  ([NIST SP 800-63B rev. 4](https://pages.nist.gov/800-63-4/sp800-63b/passwords)).
- **Composition rules.** Komanduri et al., "Of passwords and people"
  (CHI 2011), found that composition rules push people toward predictable
  patterns rather than stronger passwords.
- **Strength meters.** Ur et al., "How does your password measure up?"
  (USENIX Security 2012), found that meters change behaviour only when they
  are stringent and realistic. A plain length counter plus a server-side
  breach check covers the same ground here.
- **Passwordless accounts.** NN/g describes email links and codes as a way
  to drop passwords altogether
  ([NN/g, passwordless accounts](https://www.nngroup.com/articles/passwordless-accounts/)).
  That needs a working email provider, which is exactly what this milestone
  doesn't have, so the question goes to the reset and email card.

### Alternatives rejected

- **Reuse `User` with a volunteer role.** Every staff boundary in the app
  assumes a signed-in `User` is staff: the export rule of
  [ADR 0029](../adr/0029-export-every-list-view-to-csv-or-xlsx-with-openspout-open-to-all-signed-in-staff.md),
  the staff nav drawn on `app.user`, authorship stamping
  ([ADR 0043](../adr/0043-record-who-added-and-last-edited-volunteers-stays-achievements-activities-projects-and-programs.md)),
  the Users screen, and sign-in records
  ([ADR 0028](../adr/0028-record-login-attempts-with-identifier-and-ip-for-90-days-admin-only.md)).
  One role check missed anywhere would let a volunteer export every other
  volunteer's data. A separate entity and firewall make that boundary
  structural instead of a matter of remembering.
- **Credentials on `Volunteer`.** `volunteer.email` is optional and not
  unique, the imported legacy rows may share an address, and staff edit it
  freely, which would silently change a login. The hash would also sit on
  the entity the API, MCP and database export all serve.
- **Linking a sign-up to an existing volunteer by email.** Without email
  verification, anyone typing a legacy volunteer's address would take over
  an imported record, passport number and emergency contacts included.
  Claiming a legacy record waits for the reset email, which proves the
  person holds the address.
- **One long page.** The profile runs to about forty fields. On a phone
  with a weak signal, one failed submit would lose all of them, and the
  page would be a wall to scroll. Short pages each save what they hold.
- **A confirm-password field.** The Show/Hide toggle catches the same
  typos with one field fewer on a small keyboard, for the reasons above.
- **Imposed special characters.** NIST advises against them, Komanduri et
  al. show they produce predictable passwords, and on a phone keyboard
  each symbol means switching layouts. Length and the breach check do the
  work instead.
- **A zxcvbn strength meter.** The library weighs several hundred
  kilobytes, a real cost on the slow mobile connections this audience
  uses, and Ur et al. show a meter helps only when it is stringent. The
  length counter is a few lines of Stimulus.
- **A home-made password generator.** Browsers and their password managers
  already suggest a strong password when the field says `new-password`. A
  generated password that isn't saved anywhere means lockout, since v1 has
  no reset, and a locked-out volunteer who tries `/join` again is refused
  as "email already known".
- **A stay request instead of a real stay.** A request would need its own
  state, an approval screen for Edna, and would count nowhere until
  approved. A real stay with a `confirmedAt` date counts at once in status,
  the batch form and `/matches`, since status is derived from stays
  ([ADR 0026](../adr/0026-attach-volunteers-to-branches-through-dated-stays-and-derive-active-from-them.md)),
  and the badge tells Edna it hasn't been checked. Making it read-only to
  the volunteer stops dates moving after she has planned around them.

## Constraints

- **No email provider yet.** Without one that passes Gmail's and iCloud's
  SPF, DKIM and DMARC checks there is no password reset, no email
  verification and no way to claim a legacy record. That gap is why the
  reset and email card moves to **Now** and gates the launch, and why
  linking by email was rejected.
- **The privacy text isn't agreed.** The notice and consent wording are
  placeholders until UCESCO signs them off, hence the production flag. The
  [privacy notice card](../project/backlog/volunteer-privacy-notice-and-consent.md)
  assumed volunteers never log in, so it needs rewriting alongside.
- **Data leaves Kenya through the API.** Staff read volunteer records
  through Claude and ChatGPT
  ([ADR 0050](../adr/0050-expose-a-read-only-api-and-mcp-server-to-claude-behind-oauth.md)),
  so gender and emergency contacts need s.49 consent before a volunteer
  enters them, and UCESCO carries the burden of proving it.
- **The repo is public.** The VM's phone number and email live in
  production environment variables only. Tests assert the logged-out
  message shows the organisation's address and never the VM's number.
- **The breach check is an outbound call.** Symfony's
  `NotCompromisedPassword` queries the Have I Been Pwned range API with a
  prefix of the password's hash. It adds an external dependency to every
  sign-up and password change, and what happens when that API is
  unreachable still needs choosing in the build.
- **SQLite runs without foreign keys.** Deleting a volunteer must remove
  their account through an ORM cascade, as for achievements
  ([ADR 0038](../adr/0038-record-achievements-on-a-volunteers-stay.md)).
- **Existing write paths hold checks inside controllers.** Passport
  encryption
  ([ADR 0033](../adr/0033-encrypt-passport-numbers-at-rest-with-a-runtime-sodium-key.md)),
  photo handling and the stay fit check have to be extracted so the portal
  goes through the same code as the staff screens, not a copy of it.

### Still open

- **The privacy text** itself, to agree with UCESCO, including the
  data-protection contact and the safeguards named for Anthropic and
  OpenAI.
- **The hosting location** the full notice names, which waits on the
  [Kenyan production host card](../project/backlog/choose-kenyan-production-host.md).
- **Retention:** how long a portal account and its profile are kept, which
  waits on the
  [personal data retention card](../project/backlog/personal-data-retention.md).
- **Legacy volunteers can't sign up yet.** Their imported email is on
  file, so `/join` refuses them as "email already known" until the reset
  email exists and lets them claim their record.
