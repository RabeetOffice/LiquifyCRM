# Gmail for the team: plan

User request, 15 Dec 2026: every person connects their Gmail, sends email from LiquifyCRM through it, sees new
client email here or opens it in their Gmail tab, so every client's emails and proposals are tracked in one place.
The user's agents are on **Google Workspace** (company addresses), decided 15 Dec 2026.
Status: **phase 1 built on 15 Dec 2026 (1.68.0)**, live with the real keys since 16 Dec. **Phases 2 to 4 built on 16 Dec 2026 (1.71.0, local, not pushed)**: receiving by an every-minute read (`mail:sync`, no Pub/Sub: decided while the user was away, the plan named it as the simpler way; Pub/Sub can be added later for seconds instead of a minute), Emails screen, Reply in the same conversation, files opened through LiquifyCRM, templates, kept files and invoices attached, AI drafts that read their last email, emails in Reach out, the AI summaries and Team › Activity, Gmail status and Admin disconnect on People. **Not built: Google Calendar** (it needs its own permission from every person: ask the user first).

## What the user gets

- Profile › Email: "Connect Gmail" (Google's own sign-in page), then "Connected as sara@brand.com", Disconnect.
- On a lead, a client and in the Inbox: "Email" next to the note box. To, subject, words, attachments, a saved reply.
  It goes out from the person's own Gmail and sits in their Gmail "Sent"; the client's reply comes back to Gmail
  as always, and also into LiquifyCRM.
- An Emails tab on the lead panel and the client page: every thread with that person, newest first, each with
  "Open in Gmail" (`https://mail.google.com/mail/u/?authuser={address}#all/{threadId}`).
- A new email from a lead or client rings the bell (sound, desktop, push) for the person whose mailbox it came to,
  and puts the lead's "last heard from" forward (`Lead::heardFrom()`, brings an archived lead back).
- Emails count in Team › Performance (replies, response speed), like chat replies.

## Why Workspace makes this simple

The Google Cloud project is made inside the company's Workspace and its sign-in screen set to **Internal**: only
people of that Workspace can connect, and Google asks for no app review, no yearly security assessment (CASA), has
no 100-person cap and no 7-day sign-in expiry. The Workspace admin may need to allow the app under
Admin console › Security › API controls.

## How it works

**Connecting.** OAuth 2.0 with plain `Http` (no Google package, no Socialite): `/mail/google/connect` → Google →
`/mail/google/callback` (state checked, PKCE). Scopes: `openid email`, `gmail.send`, `gmail.readonly` (and
`gmail.modify` only if we mark mail read in Gmail; not in v1). The callback refuses an address outside the
allowed Workspace domains (`hd` claim and the address). The refresh token is kept encrypted in `mail_accounts`
(`user_id`, `address`, `token` encrypted and hidden, `history_id`, `watch_expires_at`, `status`), never in a view
or a log. Disconnect revokes it at Google and deletes the row. A suspended person's mailbox is not read.

**Sending.** `SendEmail` (Action) builds the MIME message (UTF-8, HTML and text, attachments from the client's
storage or the invoice PDF), sends it with `users.messages.send` inside the request (like Messenger replies) and
stores the sent message. A reply in a thread keeps `threadId`, `In-Reply-To` and `References`, so Gmail keeps it
one conversation. Gmail's own limit (about 2,000 a day per Workspace person) applies, not Hostinger's.

**Receiving.** Gmail `users.watch` → a Google Pub/Sub topic → a push subscription to `POST /webhooks/gmail`.
The webhook checks Google's signed token (OIDC JWT, RS256, audience = our address; `web-token/jwt-library` is
already installed with web-push, no new package), stores an `InboundEvent` and answers at once; `SyncMailbox`
(RunSoon, unique per mailbox) asks `users.history.list` from the stored `history_id`. `mail:sync` every minute
catches anything a push missed, and renews each `watch` a day before it runs out (it lasts 7 days).
Pub/Sub's free tier (10 GB a month) is far more than enough. If Pub/Sub is not wanted, the every-minute poll alone
also works (new mail then shows up within a minute).

**What is kept.** A message is stored only when one of its other addresses (From, To, Cc) is a lead's or client's
email in a brand the mailbox owner works in. Everything else in the person's mailbox is never copied. Kept:
subject, sender, recipients, date, a cleaned text body and a sanitised HTML body (allowlist, no scripts, no
remote pictures until clicked), Gmail's message and thread ids, attachment names and ids. Attachments are not
copied: opened through LiquifyCRM, which fetches them from Gmail for whoever may `view` the lead.

## Tables (behind `GmailSync::ready()`, through `KnownSchema`)

- `mail_accounts`: one per person (above).
- `email_threads`: `brand_id`, `mail_account_id`, `gmail_thread_id`, `lead_id` / `client_id`, `subject`,
  `last_message_at`, `unread`.
- `email_messages`: `email_thread_id`, `gmail_message_id` (unique per mailbox), `direction` in/out, `from`, `to`,
  `cc`, `body_text`, `body_html` (both encrypted), `attachments` (json), `sent_at`, `sent_by`.

My recommendation is own tables, not `Conversation` / `Message`: email has subjects, many threads per lead, Cc,
HTML and a mailbox owner, which chats do not. The Inbox gets an Email view in phase 2 that lists threads beside
the chats; the lead panel, bell, `Live::touchChat()` and `ChatHelper` are reused.

## Who sees what (the existing rules apply)

- A thread belongs to the lead or client; whoever may `view` it sees its emails, as with its chat.
  Front sales never sees an Upsell team's emails with a client (`ClientPolicy`, `Client::visibleTo()`).
- A viewer who sees contacts masked sees the addresses in an email masked too.
- Only the mailbox owner sends from their Gmail. A colleague's lead is read-only (only its owner replies).
- Never send a person's email to the AI raw: through `ContactMask`, and named on the privacy page.
- `DeleteLeadForever` deletes the lead's stored emails. Privacy pages name Google (Gmail), what is kept and how
  long (`liquify.mail.keep_days`, proposed: as long as the lead or client). Changed with their `updated` date.
- Audit: `mail.connected`, `mail.disconnected`, `mail.sent` (no body in the log).

## Phases

1. **Connect and send** (1.68.0): Google Cloud set-up guide, `mail_accounts`, Profile › Email, send from a lead,
   client and Inbox, sent emails on the lead and client, "Open in Gmail". Privacy page.
2. **Receive**: Pub/Sub webhook, `SyncMailbox`, `mail:sync`, Emails tab, Inbox Email view, bell and live updates,
   replying in a thread, attachments opened through LiquifyCRM.
3. **Proposals and templates**: attach an invoice or a client file, saved replies with `{name}` / `{service}`,
   send an invoice by email from the invoice sheet.
4. **Extras**: "no reply in N days" follow-up offer, AI summary / draft reply (through `ContactMask`), email in
   Performance numbers, Google Calendar for follow-ups and meetings (needs its own scope: ask first).

## What the user sets up (once, about 20 minutes, phase 1 gives a step-by-step page)

1. console.cloud.google.com: a project "LiquifyCRM". Made by rabeet@luminodigital.co (same Workspace as the
   brand domains, not an admin; decided 15 Dec 2026). Add a second Owner under IAM. The admin is needed only if
   project creation is switched off or API controls block the app (then mark it Trusted).
2. Enable Gmail API (and Pub/Sub API for phase 2).
3. OAuth consent screen: Internal, the app name and logo, scopes above.
4. Credentials: an OAuth client of type Web, redirect `https://{live address}/mail/google/callback`.
5. `.env` on Hostinger: `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_WORKSPACE_DOMAINS`.
6. Phase 2: a Pub/Sub topic, publisher role for `gmail-api-push@system.gserviceaccount.com`, a push subscription
   to `https://{live address}/webhooks/gmail` with authentication on.

## Open questions for the user

1. Answered 15 Dec 2026: **one** Workspace organisation with several domains (irelandpublishinghouse.ie,
   ukpublishinghouse.co.uk, …). One Internal app covers every person of the organisation whatever their domain;
   `GOOGLE_WORKSPACE_DOMAINS` lists them all. A brand on a separate Workspace later would need its own app.
2. Who connects: everybody in a brand (Agents, Managers, Admins), or only some roles?
3. An email from an address that is not a lead yet: ignore it (proposed for v1), or make a lead?
4. Should a Manager see the emails of their team's leads (proposed: yes, read only, like chats)?
