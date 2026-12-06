---
title: Volunteers reset a forgotten password by email, and claim an imported record
created: 2026-12-05
source: ronan
status: needs-decision
size: L
priority: now
labels: [security, ux, ops]
epic: production-readiness
---

## Why

The volunteer portal ([ADR 0052](../../adr/0052-let-volunteers-register-and-update-their-own-profile-through-a-separate-portal-firewall.md))
lets a volunteer sign up at `/join` and come back to `/profile` with
their email and password. Nothing helps someone who forgot that password,
and a volunteer typically signs up, then returns weeks later just before
travelling. Without a reset, each forgotten password is a profile only the
Volunteer Manager can rescue.

It also blocks every volunteer imported from the legacy workbook: their
email is already on a record, so `/join` refuses it ("already known"), and
they have no password to log in with. A reset email is the proof of
ownership that lets them claim that record safely. Linking by email alone
would hand the record to anyone who typed the address.

**The portal is already open** ([ADR 0053](../../adr/0053-serve-the-staff-screens-under-admin-and-the-volunteer-portal-at-the-root.md)),
so until this is done every forgotten password, and every imported
volunteer who tries to sign up, lands on the Volunteer Manager.

## Done when

- A decision (ADR) on how a volunteer proves they own their email:
  - a reset link, or a one-time code typed into a form;
  - whether a code (or link) should *replace* the password altogether
    (passwordless, as NN/g describes it), now that email is needed anyway;
  - whether "Sign in with Google / Apple" is worth adding, and what it costs
    (an OAuth client per vendor, and each vendor learns who uses the portal).
- A transactional email provider that lands in Gmail and iCloud inboxes:
  SPF, DKIM and DMARC records on the sending domain, which needs the
  hostname and DNS work
  ([production-hostname-dns](production-hostname-dns.md)). Its data
  processing terms are checked against ADR 0034 rule 8, since it receives
  volunteers' emails.
- "Forgot your password?" on `/login` and in `/join`'s "already known"
  message becomes a working link, rate-limited like `/join`.
- A legacy volunteer can claim their imported record through the same
  email, without creating a duplicate.
- A volunteer can change their login email, with the new address verified.
- Decide whether portal sign-ins join `login_attempt`
  ([ADR 0028](../../adr/0028-record-login-attempts-with-identifier-and-ip-for-90-days-admin-only.md));
  today `LoginAttemptRecorder` records the staff firewall only.

## Notes & links

- Narrative and the UX review behind the portal:
  [brainstorm 19](../../brainstorm/19-volunteer-self-registration-portal.md).
- Symfony has `symfonycasts/reset-password-bundle` for the link flow, and
  Symfony's login-link authenticator for passwordless links. Neither is
  installed; `allow-contrib: false` means wiring one by hand.
- The VM's contact details on the portal come from `PORTAL_CONTACT_*` env
  vars; the reset email's sender and reply-to should come from env too.
