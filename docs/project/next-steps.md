# Next steps

**Last updated:** 2026-12-07

An **index**, not a list of items. Every open item is a card in
[`backlog/`](backlog/); this file holds only links to them, ordered, in
three buckets. If you find yourself writing a sentence *about* an item
here, it belongs in the card instead — two mutable lists describing the
same work is how this file reached 449 lines once.

Finished work leaves the backlog entirely: an architectural decision
becomes an ADR in [`../adr/`](../adr/), anything else a dated entry in
[`done.md`](done.md). See [`README.md`](README.md) for that rule and
[`backlog/README.md`](backlog/README.md) for the card format. Conventions
and commands are in [`AGENTS.md`](../../AGENTS.md), not here.

Status flags below: **D** needs a decision · **G** needs a design pass ·
**B** blocked on someone · **Z** deferred behind a trigger. No flag means
ready to open and work.

## Now

Production runs on the Gandi box in France for now, at
`volunteers.ucesco.org`; these move it to Kenya and settle UCESCO's side
of the DPA.

1. [Choose a Kenyan production host that commits to the DPA 2019, and stand production up on it](backlog/choose-kenyan-production-host.md)
2. [An encrypted off-site copy of the backups](backlog/off-site-encrypted-backups.md)
3. [Meet Nickson about the production hostname and DNS](backlog/nickson-meeting-dns-and-hosting.md)
4. [UCESCO's data-protection paperwork under the Kenya DPA](backlog/dpa-governance-for-ucesco.md) — **B**
5. [A privacy notice and a consent record for volunteers](backlog/volunteer-privacy-notice-and-consent.md) — **G**
6. [Volunteers reset a forgotten password by email, and claim an imported record](backlog/volunteer-password-reset-and-email.md) — **D**
7. [File UCESCO's authority and Anthropic's terms for the Claude connection](backlog/claude-connection-paperwork.md) — **B**
8. [File UCESCO's authority and OpenAI's terms for the ChatGPT connection](backlog/chatgpt-connection-paperwork.md) — **B**

## Next

1. [Open questions for Edna about the fixture data and the imported rosters](backlog/roster-archive-open-questions.md) — **B**
2. [Attach documents to volunteers](backlog/volunteer-document-attachments.md) — **D**
3. [Requirements from the UCESCO meeting, raw](backlog/ucesco-meeting-requirements-raw.md) — **D**
4. [Record minor volunteers with a guardian's consent](backlog/minor-volunteers-with-guardian-consent.md) — **D**
5. [Answer a volunteer's access, correction and erasure requests](backlog/volunteer-data-subject-requests.md) — **G**
6. [A time limit on every copy of personal data](backlog/personal-data-retention.md) — **D**
7. [Decommission UAT on Gandi and destroy every copy of its test data](backlog/decommission-uat-on-gandi.md) — **B**
8. [ODPC compliance review of the imported legacy data](backlog/odpc-compliance-review-of-imported-data.md) — **D**
9. [Remove production's old mikono volumes and container](backlog/remove-old-mikono-volumes.md) — **Z**

## Later

Simplification, from
[the ponytail audit](../brainstorm/07-ponytail-audit.md) — independent of
each other, take them in any order or none:

- [Cut symfony/ux-live-component](backlog/cut-ux-live-component.md) — **D**
- [Review adopting LiveComponent across the app](backlog/review-live-component-at-scale.md) — **D**
- [/reports/volunteers walks every activity four times](backlog/reports-triple-walk-performance.md) — **G**
- [Reconsider knplabs/knp-paginator-bundle](backlog/reconsider-knp-paginator.md) — **D**

Features not yet decided:

- [First charts on the reports, from today's schema](backlog/dataviz-first-charts.md) — **D**
- [Geolocate usage with GeoIP](backlog/geoip-usage-location.md) — **D**
- [A searchable photo library with metadata](backlog/photo-library-with-metadata.md) — **D**
- [Offline field capture and sync](backlog/offline-field-capture.md) — **D**
- [An "Ask UCESCO Africa" AI assistant](backlog/ask-ucesco-ai-assistant.md) — **D**
- [Write access through the API and MCP](backlog/api-write-access.md) — **D**
- [Connect Gemini](backlog/connect-other-ai-vendors.md) — **D**
- [Automated outbound reminders](backlog/automated-outbound-reminders.md) — **D**

Deferred behind a trigger — each card names the event that wakes it:

- [SQLite journal mode (WAL)](backlog/sqlite-wal-journal-mode.md) — **Z**
- [Task/assignment hand-offs](backlog/task-assignment-handoffs.md) — **Z**
- [Scheduled donor digest emails](backlog/scheduled-donor-digest-emails.md) — **Z**
- [WhatsApp Business API / roster sending](backlog/whatsapp-roster-sending.md) — **Z**
