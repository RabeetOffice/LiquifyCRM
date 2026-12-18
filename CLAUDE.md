# LiquifyCRM — working notes for AI assistants

The architecture document in `docs/LiquifyCRM — MVP Architecture (Laravel).docx`
is the single source of truth. Read it before changing behaviour. Build happens
in the document's weekly phases; never skip a phase or silently change the design.

## Stack
- Laravel 13, PHP 8.4, MySQL/MariaDB, Livewire 4 + Laravel Fortify (Tailwind 4, Vite, Chart.js,
  blade-heroicons), Pest 5. Filament was removed on the user's decision (8 Oct 2026): never
  reintroduce it; every screen is a Livewire page on LiquifyCRM's own layout and design system.
- Only packages from the document's "Libraries and packages" table (plus the approved
  blade-ui-kit/blade-heroicons and chart.js). Ask before adding any other.
- Hostinger shared hosting: database queue drained by the scheduler (one cron), no Redis, no daemons.

## Local toolchain (Windows, XAMPP)
- PHP 8.4 lives in `C:\php84` (XAMPP ships 8.2, which is too old). Prepend it to PATH:
  `export PATH="/c/php84:$PATH"` in Git Bash. `composer` there is a wrapper for the global composer.phar.
- MariaDB from XAMPP: databases `liquifycrm` (dev) and `liquifycrm_test` (Pest, configured in phpunit.xml).
- Run the app with `php artisan serve` (http://localhost:8000). Build assets with `npm run build`.

## Layout
- `app/Modules/<Module>/` holds Models, Policies, Actions, Jobs, Http, Database/Migrations,
  `Livewire/Admin|App` (full-page screens) and `resources/views/livewire`. Each module has a
  `<Module>ServiceProvider` extending `App\Modules\Core\ModuleServiceProvider` and is registered
  in `bootstrap/providers.php`.
- Two areas routed in `routes/web.php`: `admin.*` under `/admin` (`global-admin` / `super-admin`
  middleware) and `brand.*` under `/b/{brand}` (the brand is bound in `BrandsServiceProvider`,
  `brand.member` middleware sets `CurrentBrand`; strangers get 404). Screens use
  `#[Layout('components.layouts.app')]`, the `x-ui.*` components and the traits in
  `App\Modules\Core\Livewire\Concerns` (WithToasts, WithConfirmation, WithTableState).
  `Menu::for()` builds the sidebar; `AppNotification` is the one bell + email notification.
  The switcher at the top of the sidebar moves between "All brands" (the admin area) and each brand; the
  account menu (profile, password, sign out) is the user card at the bottom. Modals, sheets and confirm
  dialogs teleport to `<body>` (`x-teleport`), because a blurred or animated parent would trap a fixed element.
- Brand isolation: `BelongsToBrand` trait (global scope from `CurrentBrand`), Policies, permission
  names in `App\Modules\Core\Enums\Permission`. Super Admin/Admin are `users.role`; Manager/Agent are
  brand memberships mirrored into spatie teams (team = brand_id).
- Roles (user decision, 9 Oct 2026): an Admin has the same control as a Super Admin (People, System, logs,
  every permission). The only difference is protection: nobody else can edit, suspend or remove a Super
  Admin, only a Super Admin can make another one, and the last one cannot be removed. Admins and Super
  Admins add Admins, Managers and Agents on `/admin/people` (`PeopleIndex`, `PersonForm`); people carry a
  `designation`.
- One person in several brands (user decision, 14 Oct 2026): only Admins share brands, on People › Edit (`PersonForm`
  `addBrand` / `changeBrandRole` / `changeBrandDepartment` / `removeBrand`, policy `UserPolicy::shareBrands`). Each brand
  has its own `brand_user` row, role and spatie team, so a person can be Manager in one brand and Agent in another;
  `ChangeBrandAccess` keeps their department seats in that brand in step with the role. Managers still add people to
  their own brand, but `BrandSharing::refusal()` stops them adding (or inviting) somebody who works in another brand or
  is already in theirs. Never let a Manager's action reach a person's other brands.
- A Manager over front sales and Upsell (user decision, 26 Oct 2026): no new role. An Admin seats a brand Manager as
  Manager in Front Sales and in every Upsell team (Departments › Edit › People › Add person, role Manager); everything
  reads `managedDepartmentIds()`, so they see and work both sides while a front-only Manager still sees no Upsell.
  A team made later needs them added by hand. Ask before building a brand-wide "Sales Head" role.
- Role audit (14 Oct 2026), rules that keep it clean: what a screen hides must also be refused on the server. A
  method behind a password dialog starts with `ensureConfirmed()` (`WithConfirmation::$confirm` is `#[Locked]`); a
  public property that unlocks something (`showRecoveryCodes`, `ClientShow::$revealed`) is `#[Locked]`. Every way of
  assigning a lead goes through `AssignableAgents::find()` / `for()` (never somebody who only works clients); leads are
  never sent to an Upsell department. A link to a record is shown only when `can('view')` would let it open. Outside a
  brand (profile) a Manager or Agent gets the menu and search of `Menu::homeBrand()`, never the admin menu. An
  invitation never signs in an existing account (it signs in first). On a client the viewer is not on, money and
  sales come from `Sale::visibleTo()`, as on the client page. Re-crawl every screen per role when screens change
  (Admin, preview Manager, preview Agent, Upsell agent login files in storage/app/private).
- Forgotten password (user request, 12 Oct 2026): besides Fortify's emailed link, `/forgot-password/authenticator`
  (`AuthenticatorResetController`, `ResetPasswordWithAuthenticator`) takes the email, the authenticator code and a new
  password. The code is the only proof there, so keep its guards: wrong tries counted per email and per address, one
  answer for every reason, an audit line and a notice to the person, and never sign anybody in from that screen.
- Public pages (user request, 12 Oct 2026): `/privacy` and `/data-deletion` (`resources/views/legal`, layout
  `x-layouts.legal`, linked under every guest card). No sign-in; the Meta app's settings point at both. The name and
  contact address come from `config('liquify.legal')`. They state what the app stores and for how long, so when
  that changes (a new source, a retention setting, a new outside service) change the pages and their `updated` date.
- Sign-in security (user request, 26 Oct 2026; `/admin/sign-in`, `SignInSecurity`): the rule for everybody (`SignInSettings`:
  `NetworkRule` anywhere | office, `PhoneRule` any | approved | none), a person's own rule (`users.sign_in_network` /
  `sign_in_phones`, null = everybody's, set on People › Edit), office and blocked addresses (`sign_in_addresses`, IP or
  CIDR) and phones (`sign_in_devices`, one row per browser cookie `lq_device` hash and person: seen, waiting, approved,
  blocked; blocking covers every person on that phone). `SignInGate::refusal()` decides; Fortify's `authenticateUsing`
  calls `enforce()` once the password is right, and `EnforceSignInRules` (web group) on every request, signing out with
  the reason kept in the session until the next sign-in. `Device::of()` reads the user agent plus the sign-in form's
  `device` field (touch points, screen) so a "desktop site" phone stays a phone; it can be faked, the office rule cannot.
  Rules are cached as one entry (`SignInRules::forget()` on every change, through `ChangeSignInRules` / `DecideDevice`).
  Never save a change that refuses the Admin making it (`refuseIfLockedOut`); `LIQUIFY_SIGN_IN_RULES=false` in .env
  switches everything off. Hostinger gives the visitor's real address in `REMOTE_ADDR` (checked on live logs 26 Oct):
  keep `TRUSTED_PROXIES` empty there, or a forwarded header could fake the office address. Behind `SignInRules::ready()`.
- IT and Website leads people (user request, 27 Oct 2026): two more `users.role` values (`GlobalRole::It`, `WebsiteLeads`),
  neither `isGlobalAdmin()`, neither ever in a brand (`BrandSharing::refusal`, `shareBrands` is Managers and Agents only),
  each landing on `User::homeUrl()`. IT passes `canManageSystem()` (middleware `system-staff`: People list, Two-step codes,
  Sign-in security, Logs, Updates, System), needs two-step like an Admin, and acts only on Managers, Agents and Website
  leads people (`UserPolicy::changePassword` / `manageTwoStep`; Admins: anybody but a Super Admin). `SetPersonPassword`
  signs the person out everywhere and tells them. `TwoStepPanel` (`/admin/two-step`) opens for 10 minutes after the
  viewer's password (session, not page state), shows each person's current code (`ManageTwoStep::currentCode`) and QR,
  and turns two-step on per person or for everyone; every person keeps a key of their own: the user first asked for one
  shared code for all accounts and chose this instead once told a leaked shared key opens every account. Do not add a
  shared key. A Website leads person reads `WebsiteLeadsBoard` (`/website-leads`, also in the Admins' menu) for the
  brands in `website_lead_brands` (`WebsiteLeads`, behind `ready()`): website leads only, read only, contact masked.
- Security audit (28 Oct 2026, Cloudflare security-audit skill; report in ~/security-audit-skill/LiquifyCRM/run-1):
  Livewire re-runs only its persistent middleware on a component's later requests, so `EnsureGlobalAdmin`,
  `EnsureSuperAdmin`, `EnsureSystemStaff` and `EnsureBrandMember` are registered with
  `Livewire::addPersistentMiddleware` (CoreServiceProvider). A new access middleware must be added there too, or a
  suspended person keeps working from an open screen. An SVG fetched from an outside website is kept only when
  `SafeSvg::isDrawing()` passes (parsed, allowlist of drawing elements), never a regex; public/.htaccess sends every
  .svg with a sandbox CSP. A changed `users.password` signs the person out everywhere in `User::booted` (rotates
  remember_token, deletes their database sessions except the browser that changed its own), so no password writer
  needs to do it. A search box over leads for a viewer who sees contacts masked matches email and phone only whole
  and escapes `%` / `_` (GlobalSearch, LeadsIndex, WebsiteLeadsBoard). `LeadPanel`'s timeline hides `sales.*`
  entries from viewers who cannot `update` the lead. A password change also deletes the person's push subscriptions
  (but this browser's), `DecideDevice::block` deletes those of everybody on the phone, and `SendWebPush` skips a
  suspended person. The Meta webhook limiter counts unsigned calls per IP, never per Page; ingest counts per site and
  IP. `InvitationController::refusal` and `User::canAccessBrand` refuse IT and Website leads people. Text written into
  CSV/Excel goes through `SpreadsheetText::safe()`. Undo of a take needs the `lead-taken:` cache mark set by
  `TakesLeads::takeLead` (or the assign right). Tests: tests/Feature/Core/SecurityAudit*Test.php.
- Live chat (user request, 3 Nov 2026; plan and decisions in `docs/LIVECHAT_PLAN.md`, built by phases, phase 1 = 1.44.0):
  a website visitor's chat is a `Conversation` with `channel = livechat` (`Conversation::CHANNEL_LIVECHAT`), module
  `app/Modules/Chat`, behind `LiveChat::ready()`. **A visitor is not a lead**: `lead_id` stays null until they give a valid
  email or phone number (user decision); such chats show only in the Inbox's Visitors view (`Conversation::anonymous()`,
  every other Inbox view needs a lead) and `ChatAccess` decides who sees them (Admins, the brand's Managers, Agents unless
  `chat_widgets.agents_see_visitors` is off). Never make a lead from a chat that has no email or phone. Ask `ChannelCapabilities`
  what a channel can do instead of testing for Messenger or Instagram. Free AI only (Groq, then Cloudflare Workers AI are the
  candidates; never Gemini's free tier for UK/EU visitors), contacts never sent to the AI. Hostinger Node apps cannot take
  inbound WebSockets (120 s request limit, no workers): real-time is polling, later Ably's free tier for pings only.
  Phase 2 (1.45.0, the chat box): `/chat/widget.js` (source `app/Modules/Chat/resources/widget/widget.js`), the iframe page
  `/chat/frame/{key}` and the calls under `/chat/api/*` are in `Chat/routes/public.php` with NO middleware (no session or cookie
  for another website's visitors, and not under `/api/*`, where the framework's CORS answers every website). A visitor is a
  browser token plus its HMAC (`VisitorToken`); headers `X-Chat-Key` / `X-Chat-Token` / `X-Chat-Sig`. `CaptureVisitorDetails` is
  the lead gate (through `CreateLead`, `LeadSource::LiveChat`), `SendVisitorMessage` the spam checks. The column is
  `messages.sender_type`, never `sender` (that is `Message::sender()`, the agent). Visitor text is shown with `textContent` only.
  Chat leads are not yet routed by widget (`lead_routes`): they land unassigned.
  Phase 3 (1.46.0, the team side): `ReplyToVisitor` / `ChangeChat` (answer, note, close, reopen, assign), `ChatNotifier` (bell),
  `ChatTyping`, `AgentPresence` (cache only; noted from `Live::read` through `Live::whenSeen`, so a brand page open in somebody's
  browser is "here"). Message `kind` is text, note or event: notes and events never go to the visitor. A visitor's chat with no
  lead is assigned on `conversations.chat_assigned_to`; one with a lead goes by the lead. New columns are behind
  `LiveChat::workReady()`.
  1.47.0: files and saved replies (tables behind `LiveChat::extrasReady()`). `ChatFiles` decides what a file is by its content
  (finfo), keeps it under a random name on the private disk, and `ChatFileController` is the only way to it (visitors: a signed
  link, no session; the team: a signed-in route that asks the chat's policy). Never serve a chat file by its public path.
  `chat:prune` (nightly) enforces `liquify.chat.file_days` (180) and `anonymous_days` (14); the privacy pages print those
  numbers. Whatever else a live chat keeps about a person must be wiped in `ChatErasure` / `DeleteLeadForever`. The saved reply
  picker (`savedReplies` in app.js) sits in every chat's message box, not only the website's. A route outside the web group
  (`Chat/routes/public.php`) has no route model binding: look the model up in the controller.
  1.48.0: `Realtime` sends Ably one "changed" signal per brand or visitor channel (never text) and signs one-channel subscribe
  tokens; off without `ABLY_API_KEY`, and a failure must never lose a message or show an error (polling is always still there).
  Never send a name, text or address to Ably, and never put the key's secret in a response or in JavaScript.
  1.49.0: every website chat is listed on Live chat › Chats (`LiveChats` extends the Inbox with `place() = 'livechat'`; the
  Inbox lists only Messenger and Instagram, its menu count leaves the website out, and a chat of the other screen redirects there);
  bell links go to `live-chat/chats?chat=`.
  1.49.0: everything of the website chat lives in ONE sidebar tab, "Live chat" (`Menu::liveChatTab()`; a menu item can have `children`):
  add a new chat screen as a child there, never as a top-level or Settings item. Live visitors come from `chat_sessions` (a browser
  pinging every 30 s, address kept without the query, the website's own localStorage holds its `vid`); `RecordPing` / `InviteVisitor`.
  A page address, title or referrer from a visitor is data: show it escaped, never link it blindly. A new thing the chat stores about
  a visitor is wiped in `ChatErasure` / `chat:prune` and named on the privacy page.
  1.50.1 (phase 8 hardening): every token-keyed chat limit also has a per-IP ceiling (`ChatServiceProvider`, a token is free
  from `init`); `init` without a valid token is capped per IP (`WidgetController::NEW_VISITORS_PER_MINUTE`), a ping that starts a
  new browser too (`NEW_SESSIONS_PER_MINUTE`, in `RecordPing`), and one `vid` pings at most 20 a minute. A website's origin goes
  through `ChatWidget::originFor()` (https only, http for localhost, no login part) and only that clean value is echoed (CORS
  header, the frame's `data-origin`). Upsell-only people (`CareTeams::onlyHome`) never see visitor chats (`ChatAccess`) and get
  no Chats item. Tests: `LiveChatHardeningTest` (with the role crawl). phpunit.xml blanks `ABLY_API_KEY`; run pest with `</dev/null`.
  1.51.0 (user request, 12 Nov 2026, "chat widget customizer, modern Apple style, colours from the website"): Chat boxes'
  Change / Add opens a full-page designer (`chat::partials.designer` inside `ChatWidgets`, `$tab`) with a live preview that
  reads `$wire` in the browser. Every look setting is a string in `chat_widgets.appearance` (no migration): `style`, `accent`,
  `theme`, `header`, `corners`, `size`, `offset_x/y`, `show_on`, `greet_after`, `sound`, `logo`, the button words. Choices live
  in `ChatWidget::CHOICES`; the launcher (config endpoint) and the frame get them only through `ChatWidget::design()`, which
  re-checks every value (hex, list, bounded number) because they become styles on another website's page: never send a raw
  `appearance` value there. An older widget keeps the round button (`style` default `bubble`). "Match colours" is
  `WebsiteLook` (theme-color, brand-named CSS variables, button/header backgrounds weigh most; greys dropped; libraries'
  sheets skipped; 10 minutes cached): main = heaviest dark colour, accent = a lively one apart from it. Tests: `ChatWidgetDesignTest`.
  1.52.0 (same day): seven launcher styles (`bubble pill card square outline bar tab`), `style_phone` (empty = same), `icon`,
  `effect` (keyframes injected once as `lqchat-*`, skipped for reduced motion), `teaser`, `away_mode` (`hide` needs `online` in
  the config answer). The designer's preview sits in `wire:ignore` and its shown/hidden pieces carry x-show on a `lq-pv-wrap`
  (display: contents) wrapper: an Alpine `:style` string on the same element wipes x-show's display:none. `lq-pv-card` is
  the light-card launcher class; the preview's forms are `lq-pv-form`. Where a visitor is: `VisitorLocation` (FreeIPAPI, free,
  no key, business use allowed, named on the privacy page; only the IP, private ones never, cached a week, 40 a minute,
  `liquify.chat.geo` = none switches it off) run after the answer by `LocateVisitor` from `RecordVisit` / `RecordPing`;
  columns `chat_visitors.region/isp/timezone/is_proxy` and `chat_sessions.ip/city/region/isp/timezone/is_proxy` behind
  `LiveChat::geoReady()`. Shown by `chat::partials.where` / `chat::partials.flag` (flagcdn.com picture, no lazy loading: it
  never loaded in the pane). Tests: `VisitorLocationTest`.
  Same release: a `glass` launcher style; the attention grabber (`grabber`, `grabber_art` from `CHOICES['grabber_art']` emoji,
  `grabber_text/yes/no`; it replaces the plain greeting, "just browsing" hides it a day in localStorage); thumbs up/down
  (`RateChat`, `POST /chat/api/rate`, `conversations.rating` / `rated_at` behind `LiveChat::ratingReady()`, only after a team
  answer, an event line for the team, shown on the Chats side panel). `$wire.effect` is Alpine's own: the motion setting's
  property is `motion` (stored as `effect`). A plain `.lq-pv-launcher` rule must never set padding (it overrode each style's).
  Tests: `ChatRatingAndGrabberTest`.
  Chat through the brand's website (user request, same day: hide luminocrm.online; brand domains are not on Hostinger, so
  no subdomains): `liquify-chat.php` (stub `Chat/resources/stubs/liquify-chat.php.stub`, `ChatWidget::proxyFile()`, download
  `brand.live-chat.proxy-file`, `ChatProxyFileController`, for whoever may `update` the box) sits in the site's root and passes
  only the chat's own paths (`widget.js`, `frame/…`, `api/…`, `files/…`) to LiquifyCRM, rebuilding uploads (PHP empties
  php://input for multipart) and reading Cloudflare's real address only from Cloudflare's ranges. It signs key|ip|base|time
  with `chat_widgets.proxy_secret` (encrypted, hidden, behind `LiveChat::proxyReady()`). `ChatProxy` believes only a valid
  signature (5 minutes, base on one of the widget's websites, a plain .php path): then `ChatProxy::ip()` is the visitor's
  address (every chat limiter and controller uses it, never `$request->ip()`) and `ChatProxy::url()` turns every chat
  address handed to the browser (frame, file links, the frame's `data-api`) into the website's file; the brand mark is
  inlined. widget.js goes through the file when its own src ends in .php. Keep the stub PHP 7.4-safe. Tests: `ChatProxyTest`.
  1.52.0: `AgentPresence::seen` renews its note every 20 s (it used to wait for the minute to run out, leaving gaps), every
  page asks `/api/live` also from a background tab (every 15 s) so a person working in another tab stays "here", and the
  chat box updates its online line from each poll. Beside a visitor chat with no lead, whoever may `reply` gets "Add their
  details" (`Inbox::saveVisitorDetails` through `CaptureVisitorDetails`, the lead gate) and "Ask in the chat"
  (`ReplyToVisitor::askForDetails`, a team message with `raw.ask = details`; the chat box shows its details form under it).
  1.54.0 (user decision, 12 Nov 2026): Chat boxes (`ChatWidgetPolicy`, the designer, liquify-chat.php) are for Admins only;
  Managers and Agents chat. The Live chat tab carries the Chats badge (`Menu::liveChatTab` badge, shown by the sidebar while
  the tab is closed; same URL key, so app.js refreshes both).
  1.55.0: the chat box header shows who looks after the chat (`AgentCard::agentOf`: `chat_assigned_to`, else the lead's
  owner, else whoever answered last) with `AgentCard::of` (users.chat_name / chat_title / chat_photo, behind
  `LiveChat::agentCardReady()`; empty = first name, designation, a 160 px copy of the profile photo). The photo travels as
  a data URI (no request to LiquifyCRM's address, so liquify-chat.php keeps working) and only when the chat box does not
  have it (`messages?agent=`). `chat_photo` is hidden on User. Set on Profile › In the website chat.
  1.56.0: real person or bot. widget.js notes the first pointerdown / keydown / touchstart / wheel / scroll or 60 px of
  mouse movement and pings at once with `human: true`; `RecordPing` keeps the first moment in `chat_sessions.interacted_at`
  (behind `LiveChat::humanReady()`). `VisitorKind::of()`: person (interacted, or wrote), bot (quiet 20 s and a VPN /
  data-centre address), else undecided. Partial `chat::partials.kind`.
  1.57.0: where a visit came from. widget.js sends only the landing page's `VisitSource::TAGS` (utm source / medium /
  campaign; ad click ids as "1", never their value); `RecordPing` works out `chat_sessions.source` / `campaign` when a visit
  starts (`VisitSource::from`: click id > utm > referrer host by name), behind `LiveChat::sourceReady()`.
  `ChatSession::cameFrom()` is the label (Live visitors, beside a chat); `CaptureVisitorDetails` puts came_from, campaign
  and page_url on the lead's `fields` (LeadEnquiry shows "Came from").
  1.58.0 (user request, 12-13 Nov 2026; `docs/CALLS_PLAN.md`): voice calls from the chat box, WebRTC, voice only, not recorded
  (user decisions; recording "later"). Only the visitor starts a call (`StartCall`, phone button in the frame's header while
  somebody is online); the team can invite them (`ReplyToVisitor::inviteToCall`, a message with `raw.ask = call`, "Invite to a
  call" in the thread's head). It rings for everybody who works the brand's website visitors, whoever the chat is given to
  (`ConversationPolicy::answerCall` = `ChatAccess::canSeeVisitors`; user decision), never Upsell-only people. `chat_calls`
  (`ChatCall`, behind `LiveChat::callsReady()`): ringing → connecting → active → ended / missed / failed. No trickle ICE: each
  browser sends one complete description, so a call is two messages (`POST /chat/api/call` with the offer, `AnswerCall::accept`
  claims it in one UPDATE and returns the offer, `answer` stores the answer; the chat box asks `GET /chat/api/call/{id}` every
  second while it rings). `offer` / `answer` hold IP addresses: hidden on the model, emptied by `EndCall`, never sent to Ably.
  `EndCall::settle()` works out time's endings whenever a call is read (rang 60 s, no answer in 40 s, a side silent 25 s; both
  sides' polls are the heartbeat), so nothing waits for the scheduler. The framework trims request strings and a browser
  refuses a description whose last line is not ended: store it through `StartCall::sdp()`. The team's addresses are `/calls/*`
  (`TeamCallController`, outside a brand so a call rings on any screen); the card is `callDesk` in app.js inside
  `@persist('call-desk')` in the layout (a call goes on across `wire:navigate`; the connection and microphone live in the
  closure, the `<audio>` is looked up in the page, an `x-ref` did not survive). app.js fires `lq-chat-moved` when a brand or
  chat stamp moves; the desk then asks `/calls/incoming`. Relay: `CallServers` from `CHAT_TURN_URL` / `_USERNAME` / `_PASSWORD`
  (ExpressTURN free plan, a fixed sign-in; handed to a browser only by `call/ice` or on accept, never in the frame or config;
  named on the privacy page while set). The frame's iframe has `allow="microphone"` (widget.js). `appearance.call` ('1' by
  default; a website whose .htaccess sends `Permissions-Policy: microphone=()` blocks it without a prompt, as most brand sites
  did on 13 Nov: the frame's `micAllowed()` then hides the button, the site needs `microphone=(self)`; property `voice` in the designer: `$wire.call` is Livewire's own). liquify-chat.php 1.1 passes the call paths; behind
  an older file the button is hidden (`X-Liquify-Proxy-Version`). Tests: `ChatCallsTest`; a real call in two headless pages
  with a fake microphone was run on 13 Nov (not yet tried on an iPhone or through liquify-chat.php on a live site).
  1.59.0 (user request, 13 Nov 2026: "force popup" on the first message, then bubbles): the frame tells the launcher the words
  of a team message that came while the chat was closed (`type: 'message'`, `announce()`); widget.js `teamWrote()` opens the
  chat for the first one of a visit (sessionStorage `lq_chat_popped_`, also sets `lq_chat_started_` so the next page listens)
  and shows the later ones as cards above the button (`bubble()`, at most three, text through `textContent`). An invitation
  from Live visitors goes through `invited()` → `teamWrote()`; the chat box's own greeting (`invite()`) stays a card. The
  frame keeps the last message shown with the chat open in localStorage `lq_v_{key}_seen`, so a page loaded later still
  announces what is unread. Live visitors' ping refuses headless and bot user agents: a browser test needs an ordinary one.
  1.60.0 (user request, 13 Nov 2026: chats were missed): `chatDesk` in app.js (inside the persisted `.lq-calls` element of the
  layout, behind `LiveChat::workReady()`) asks `GET /chats/waiting` (`TeamChatController`, outside a brand) when the bell or a
  chat stamp moves, every 5 s while a chat waits and every 30 s anyway. It draws a card per website chat with unread visitor
  words of the last 30 minutes and rings every 4 s (one tab, localStorage `lq_chat_rang`; 5 minutes at most per message)
  until the chat is opened, put aside ("Later", until a newer message) or read by somebody; and a card, one chime and a
  desktop alert for a visit that began in the last 90 s (`chat_sessions.visit_started_at`). A chat rings for its owner
  (`chat_assigned_to`, or the lead's), else for whoever may `reply`. `ChatNotifier::recipients` now includes Admins for a
  visitor chat nobody has (user's wish; before, members only). Sounds are the user's own files (13 Nov 2026), shrunk with ffmpeg
  to mono MP3 in `public/sounds` (77 KB together): `notification` (the bell, `chime()`), `chat-message`, `new-visitor`,
  `call-ring` (13 s, looped), played by `play()` in app.js with the Web Audio notes (`beep()`, `tone()`) as the fallback; a
  bell entry about a website chat or a call is not chimed on a page that has the chat desk (its own sound plays). Local `artisan serve` answers one request at a time: a browser
  test of this needs patience. Tests: `LiveChatVisitorsTest` (the chat desk case).
  1.61.0 (user decision, 16 Nov 2026): "Ask for details first" never blocks writing. The frame shows `prechatCard()` and the
  message box together; a visitor's first message or file takes the form away (`dropPrechat()`, which also stops the chat box's
  own "Want a reply by email or phone?" card) and the team asks with "Ask in the chat". The away form still stands alone.
  1.66.0 (user request, 7 Dec 2026: "see what the visitor is typing"): sneak peek. The frame sends its box's words with
  `POST /chat/api/typing` (`text`, at most once a second plus once after the last key) when `ChatWidget::peeks()`
  (`appearance.peek`, default on, designer switch "See what visitors type"; the server ignores `text` when off).
  `ChatTyping` keeps them in the cache only (`DRAFT_SECONDS` 20, `DRAFT_LIMIT` 1000), never in a table, and drops them on
  send or an emptied box. The thread's bubble (`visitorPeek` in app.js) asks `GET brand.conversations.peek` (policy `view`)
  every second only while the visitor types. A visitor with no chat yet (before their first message) is not peeked.
  The privacy page says so.
  1.67.0 (user request, 11 Dec 2026: double ticks and "Seen", team side only, user decision: the visitor never sees ticks):
  `MessageReceipts` (Meta/Support) is the only code that moves `messages.status` to delivered / read (forward only, then
  `Live::touchChat`, because a mass update fires no model event) and sets `messages.seen_at` (behind `ready()`; ticks work without
  it). Website chat: the chat box's `GET messages` carries `after` (it has them: delivered) and `seen` (shown while the chat is open
  and its tab in front: read); a query value, not a new address, so an older liquify-chat.php passes it. Messenger / Instagram: the
  webhook's `receipt()` runs `UpdateMessageReceipts` through RunSoon and again on the queue (a receipt can beat the reply's own
  "sent"). Drawn by `<x-meta::ticks>` (`lq-receipt`; `lq-ticks` is a list of check marks, do not reuse). Times inside a thread
  are the viewer's (`ViewerTime::local`). Tests: `MessageReceiptsTest`.
  1.60.1: `/chat/widget.js` is `Cache-Control: private, max-age=300`. Never `public`: a brand site's LiteSpeed page cache sits
  in front of liquify-chat.php and kept the old launcher after a deploy (the frame and the API are `no-store`).
- The assistant, free AI for the team (user request, 16 Nov 2026: "integrate Groq free AI"; user decision: team helpers
  first, the visitor-facing virtual assistant of the plan's Phase 5 is NOT built, ask before building it; 1.62.0).
  `App\Modules\Core\Support\Ai`: `Ai::enabled()` / `Ai::ask()` (8 questions a minute per person, `liquify.ai.daily_cap`
  800 a day, counters in the cache, no table), `AiProvider` with `GroqProvider` (plain Http, `GROQ_API_KEY`, the models
  of `GROQ_MODELS` tried in order: `openai/gpt-oss-120b`, `openai/gpt-oss-20b`, `qwen/qwen3.8-27b`, the chat models the
  user's account lists (16 Nov 2026; the Llama models answer 404 there, so read `/models` with the key before naming
  one). A 429 rests a model for Groq's `retry-after`, a 404 for an hour. GPT-OSS models get `reasoning_effort` low and
  `include_reasoning` false plus 600 tokens of room, Qwen `reasoning_effort` none. The account's free limits per model:
  30 requests a minute, 1,000 a day, 8,000 tokens a minute, 200,000 tokens a day, so tokens run out first: keep what
  is sent short. `AiUnavailable` (its message is for the person). Off without a key: every button is behind `Ai::enabled()` and the methods answer 404. Text leaves only
  through `ContactMask` (emails, phone-like numbers and the person's names become `[email1]` / `[phone1]` / `[name1]` and
  are put back in the answer): never send a contact, a team note of a chat, a file or money to the AI. `ChatHelper`
  (suggest, improve, translate, summary; `ConversationThread::assist` is `#[Renderless]`, `chatAi` in app.js puts the
  text in the box, never over words typed meanwhile, with Undo) and `LeadSummary` (`LeadPanel::summarise`: stage, what
  they asked for, notes, open follow-ups, chat). The AI never sends or saves anything by itself. The privacy page names
  Groq while a key is set; the Groq account needs Zero Data Retention switched on (the page says it does not keep or
  train). phpunit.xml blanks `GROQ_API_KEY`. Tests: `tests/Feature/Core/AiAssistantTest.php`.
  1.63.0 (user request, same day: "Hot lead tag, Note from a chat, Follow-up suggestion, Reason for Lost"): `LeadInsights`
  (columns `leads.heat` / `heat_reason` / `heat_at` / `lost_reason` / `lost_reason_note` / `lost_reason_by`, behind
  `LeadInsights::ready()`; `assisted()` = ready and a key). `AssistLead` (queued, one try, inside the lead's brand) rates a
  new lead from `CreateLead` (never a `silent` import, never an enquiry with no words) and reads why a lead was lost from
  `ChangeLeadStatus` (leaving Lost clears the reason). A reason a person chose (`lost_reason_by` set, `LeadPanel::setLostReason`,
  works without a key) is never replaced by the AI's. The tag is `leads::partials.heat` (lists show Hot and Warm only);
  the Dashboard's "Why leads were lost" counts lost leads by `last_activity_at` of 30 days (there is no lost_at). Follow-up
  offer: `addNote` asks the browser (`$this->js`) to call `suggestFollowUp` only when `LeadInsights::mentionsTime()` finds a
  word about time, so most notes never leave and saving never waits; the AI gets a calendar of the next two weeks and
  the server still snaps the date to the one weekday the note names (it answered Friday for "Thursday"); the offer only
  fills the usual follow-up form. Summaries are saved as a note only by a person ("written by AI" in its first line).
  The AI never changes a stage, an owner or a follow-up by itself: keep it so. Text in a Blade `@if` gets Livewire's
  comment markers around it, so build one string in PHP when a test must see the whole sentence. Tests:
  `tests/Feature/Leads/LeadInsightsTest.php`.
- Gmail for the team (user request, 15 Dec 2026; `docs/GMAIL_PLAN.md`, phase 1 = 1.68.0; module `app/Modules/Mail`): one
  Google Workspace with several domains (ukpublishinghouse.co.uk, irelandpublishinghouse.ie, …), one Internal OAuth app
  (`GOOGLE_CLIENT_ID` / `_SECRET`, `GOOGLE_WORKSPACE_DOMAINS` in `services.google`), project made by a non-admin of the same
  Workspace. Plain `Http`, no Google package. `Gmail::enabled()` = keys and `Gmail::ready()` (tables behind KnownSchema).
  Each person connects on Profile › Email (`GoogleConnectController`: state + PKCE in the session for 10 minutes,
  `ConnectMailbox` refuses an address not on `Gmail::domains()` (every brand's website and company email domain plus `GOOGLE_WORKSPACE_DOMAINS`; user request 16 Dec 2026: brands are added often) or on the person's own email domain, any account with no `hd`, a mailbox somebody else has, or no `gmail.send`); `mail_accounts` keeps the
  refresh and access keys encrypted and hidden; `GoogleOAuth::accessToken` refreshes, and `invalid_grant` sets status
  `reconnect`. `SendEmail` (Symfony Mime, the upload endpoint `uploadType=media`, 35 MB; our own Message-ID kept for replies)
  sends inside the request and keeps `email_threads` (per mailbox + Gmail thread, `lead_id` / `client_id`) and
  `email_messages` (body encrypted, attachments only named). `SendsEmails` trait on `LeadPanel` (action E, Emails tab) and
  `ClientShow` (Emails tab, contact fact): only whoever may `update` it, and on a lead only with the contact open to them
  (`ContactVisibility::canSeeFull`; a masked address would be in their Gmail's Sent). `EmailHistory::forClient`: the care
  team sees all, front sales its own mailbox and the leads it works. "Open in Gmail" only for the mailbox's owner. Merge
  moves threads, `DeleteLeadForever` deletes them (a client's stay). Integrations › Gmail is the Admins' set-up guide.
  Phases 2-4 (16 Dec 2026, 1.71.0; columns `mail_accounts.synced_at`, `email_threads.unread` / `last_inbound_at`,
  `email_messages.snippet`, table `email_templates`, behind `Gmail::syncReady()` / `templatesReady()`): no Pub/Sub, `mail:sync`
  every minute (`SyncMailbox`: history.list from `history_id`, the first time and after a lost history the last 30 / 7 days
  without a bell; a message is kept only in a known thread or with a lead's / client's address in a brand the owner works
  in, never a colleague's address; `GmailMessage` parses, `SafeEmailHtml` allowlists the HTML, shown in a sandboxed srcdoc
  frame; attachments stay in Gmail, `MailAttachmentController` fetches them for `EmailHistory::canSee`). `Gmail::reads()`
  skips a suspended person or a mailbox without `gmail.readonly`. Reply (`SendsEmails::replyEmail`, own mailbox only,
  multipart upload with `threadId`, In-Reply-To / References), kept files (`EmailFiles`, `viewFile`), templates (`TemplatesPage`,
  Admins and Managers; `EmailTemplates::fill`), "Then email it" on invoices, Emails screen (`EmailsInbox`, `EmailHistory::visibleTo`:
  own mailbox, `workedBy` leads, `inCareOf` clients), Gmail on People (tab, badge, Admin disconnect with a bell). Google
  Calendar is not built: ask first (its own scope). The module's views are `gmail::` (MailServiceProvider::viewNamespace):
  `mail::` is Laravel's email templates and rendering an email in a request takes that name over. A won lead's email from
  a mailbox that does not work the lead (Upsell) is filed on the client only (`SyncMailbox::about`). A busy mailbox is
  worked through 150 a minute, `history_id` moves only once all were looked at (cache `mail-sync-seen:`). The AI reads a
  lead's emails only for a reader who may `update` it with the contact open (`LeadSummary::material` $readBy). Tests: `tests/Feature/Mail/GmailTest.php`, `GmailReceiveTest.php`.
- Client summary (user request, 16 Dec 2026, 1.69.0): `ClientJourney::of()` builds the client page's Summary (steps with days, money of the
  sales the viewer sees, counts) and its Timeline tab from what the page already shows: `Lead::visibleTo()` enquiries, their `sales.*`
  lines only for whoever may `update` the enquiry or the care team, the client's own lines only for the care team, never
  `contact_viewed` / `secret_viewed`. `ClientSummary` (AI, `ClientShow::summarise`) sends the steps, counts, the enquiries'
  `LeadSummary::material` and timeline lines without `sales.*` / `clients.note*`: never money, contacts, names or saved text;
  answers cached 12 h per client, viewer and material. Partials `sales::partials.client-summary` / `client-timeline`.
  Tests: `tests/Feature/Sales/ClientSummaryTest.php`.
- Reach out (user request, 16 Dec 2026, 1.70.0): `ReachOut` (Leads/Support, no table) works out who should hear from us from what
  is recorded, Gmail or not: our last contact = latest message out (not notes/events) or a `TEAM_EVENTS` line caused by a person;
  theirs = latest message in. Leads (`workedBy`, open, unarchived, 180 days): unanswered after 2 h, never contacted after 2 h,
  follow-up overdue, quiet 3 days with nothing planned, gone quiet 30 days. Clients (`visibleTo`, not closed): no contact 14 days,
  money still to come with no payment in 30 days (only the viewer's sales). Screen `ReachOutList` (`brand.reach-out`, menu badge
  `ReachOut::count`, 2 minutes cached), the lead's "At a glance" (`LeadPanel::glance`). "Write with AI" (`SendsEmails::draftEmail`,
  `FollowUpDraft`) drafts into the sheet, never over typed words, masked as every AI helper; the person sends. Tests: `ReachOutTest`.
  Hidden since 16 Dec 2026 (user decision: calls are not recorded, so every lead a seller rang looked untouched): `ReachOut::enabled()`
  (`liquify.reach_out`, `LIQUIFY_REACH_OUT`, default off) hides the menu item, the screen (404), the lead's warning and the AI's
  "why we write now". Switch it on once Dialpad or 8x8 calls reach LiquifyCRM, and count those calls as contact in `ReachOut`.
- Pipeline stages (user request, 12 Nov 2026: "Connected" between Contacted and Qualified for Melbourne only): stages are
  `lead_statuses` rows per brand and every screen reads `LeadStatus::query()->ordered()`, so a new stage is everywhere at once.
  `PipelineStages` (`/b/{brand}/leads/stages`, Settings menu and the Pipeline's Stages button) for Admins and the brand's
  Managers (`LeadStatusPolicy`, same rights for both, user decision). Every change goes through `ChangePipelineStages`
  (add after an open stage, rename, colour from `LeadStatus::PALETTE`, move, remove); `resequence()` keeps New first and Won,
  Lost last. A stage with any lead, Bin included (`LeadStatus::leadCountsFor`), is never removed (`StageInUse`; the FK
  restricts it too); New, Won and Lost (`isFixed()`) are never removed or moved, only renamed. Code goes by `is_default` /
  `is_won` / `is_lost`, never by a stage's name or slug: keep it that way.
- Audit trail: always log through `App\Modules\Core\Support\Audit::log(...)`.
- Website leads (`app/Modules/Sites`): `POST /api/v1/ingest/site/{site_key}` only verifies and stores an
  `InboundEvent`; the `IngestLead` job normalises it and calls `CreateLead`. Pull mode and health checks
  reuse that pipeline (`PullSiteLeads`, `SiteHealthChecker`). Secrets use encrypted casts and never reach a view.
- One file per PHP website (user request, 16 Oct 2026; the LeadsHub "Hub Agent" was removed): `liquify.php`
  (`resources/stubs/liquify.php.stub`, `LiquifySnippet::file()`) goes in the website's ROOT folder. It reads
  written-out `define('DB_…', '…')` from `includes/config.php` with the tokenizer; a config that works them out when
  it runs (Purple Giraffe: `define('DB_NAME', pgp_setting(…))`) is included at the file's TOP level (its variables must
  be global), only after the signature check, output discarded. It finds the `leads` table and answers
  signed questions (`SiteConnector`: `ping`, `leads`, `diagnostics`; `X-Liquify-Timestamp` / `X-Liquify-Signature`,
  the site secret, 5 minutes) and nothing else. Such a site is `mode = pull`, `pull_config.driver = file`
  (`Site::readsThroughFile()`); `sites:pull` runs every minute (`PullSiteLeads` is unique per site) and its first run
  only notes `max_id`. The same file's `liquify_send()` (two optional lines after `$db = log_lead_to_db($lead)`; `$db`
  may be the row id or the row) sends at once with the row id as `external_id`, so push and pull dedupe. Keep the stub
  PHP 7.4-safe and self-contained. `driver = database` reads the database straight from LiquifyCRM. Pushes from the older
  `includes/liquify.php` are still accepted.
- Brand sites' settings (user request, 3 Nov 2026; checked against the 11 sites in `C:\xampp\htdocs\brands`): liquify.php
  2.1 (`LiquifySnippet::VERSION`, keep it equal to the stub's `LIQUIFY_VERSION`) reads written-out `define()` and top-level
  `const`, prefixed names count (`SBP_DB_NAME` → `DB_NAME`, `liquify_canonical`), and only then runs the config file:
  any config with a worked-out `DB_NAME` or a `$DB` list, so values merged from the admin panel's
  `admin/data/settings-overrides.json` (Viral Advice Media) are the ones used. After the run it reads DB_/SMTP_/MAIL_
  constants and global lists (`$DB`, `$SMTP`, `$config['db']`, `liquify_global_list`); `SMTP_ENABLED` off skips Email.
  The stub was tried on copies of all 11 sites (scratch harness, values masked); `WebsiteTypeTest` runs it per style.
- Website type (same request): `SitePlatform` Php ("Custom PHP website"), WordPress, Elementor (webhook), chosen on
  Websites › Settings and recorded in `sites.platform_chosen_at` (behind `PlatformChoice::ready()`); `SiteIdentity`
  never guesses over a chosen type or into/out of Elementor, and a `wp-content/uploads` picture alone is not WordPress.
  `UseLiquifyFile` (connection test, health check, choosing Custom PHP) moves a push Php site to `pull` / `file` once
  liquify.php reads its leads table; when the file answers but cannot, the Database check is amber and names an
  outdated copy (`SiteConnector` returns the file's `version`).
- Facebook (`app/Modules/Meta`): `/webhooks/meta` verifies `X-Hub-Signature-256` and stores `InboundEvent`s;
  `ProcessMetaEvent` turns them into leads (Lead Ads, via `MetaGraph`) or `Conversation` / `Message` rows (Messenger).
  One global connection (`MetaConnection`), Pages mapped to brands (`MetaSource`, not brand-scoped). Each channel
  registers its job with `InboundEvent::processWith()` so the event log can retry anything.
- Sales (`app/Modules/Sales`): a lead only becomes Won through `RecordSale` (amount required); it creates or updates the
  `Client`. `SalesReport` produces every dashboard number for a scope (one brand, narrowed by role); `Progress` is the
  achieved-versus-target maths; `DistributeLeads` moves leads in bulk. The exchange rates screen was removed on the
  user's decision (9 Oct 2026): the admin sales dashboard shows one brand at a time in its own currency, never a
  converted total. Do not bring cross-currency totals back without asking.
- Round robin: a department's `assignment_mode` is `manual` or `round_robin` (set on the Distribute screen by its
  Manager or an Admin). `AutoAssignLead` gives a lead that lands in a round-robin department to the next active
  Agent in turn; it is called from `SendLeadToDepartment`, `CreateLead` and `DistributeLeads`.
- After the first sale (user request, 12 Oct 2026). The user's flow: front sales works a lead until the first sale,
  then the client goes to the Upsell department (project managers and upsellers), who sell more to the same client
  until the client is closed. A department's `kind` is `sales` or `upsell`: read it with `Department::kind()` /
  `isUpsell()`, never the attribute. `HandOverClient` moves a client to an Upsell team (from the Mark as Won dialog or
  the won lead); `AssignClient` chooses who looks after it and who else works on it (`client_user`); `RecordUpsell`
  adds a sale with no lead (`sales.kind = upsell`) under the name of whoever sold it; `CloseClient` ends it. A client's
  stage (`ClientStage`) is worked out from its columns. `CareTeams` lists the Upsell teams and parses a choice
  ("12" a team, "12:34" a person in it).
- Front sales must not see what Upsell sells (the user's rule): every access check goes through `ClientPolicy` and
  `Client::visibleTo()` / `inCareOf()`. The seller keeps the lead, its sale and the contract they added; a front
  Manager sees a client only until it is handed over; scoped reports (`SalesReport::topClients`) count only what the
  viewer's team sold. Do not show `lifetime_value` or a client's sales to anyone who is not on the client.
- Client storage: `ClientFile` is a row of the `files` table the architecture document designs for Phase 2
  (`fileable` is the client, or the lead front sales added it from; `ClientFile::ofClient()` is the whole storage).
  Files live on the private disk under a random name and are served only by `ClientFileController`, which asks the
  policy; only PDFs and pictures open in the browser. `ClientNote` is text a client shared (the body has an encrypted
  cast and never goes into a log); a hidden one is shown by `reveal()`, which writes who looked. Choosing files again
  in a Livewire upload adds to the list, so every picker shows the chosen files with a way to take one out
  (`x-sales::picked-files`).
- Where new leads go: `lead_routes` holds, per website and per Facebook Page (its lead forms and its Messenger chats
  share one row), the department and optionally the person. `LeadRouting::resolve()` is applied in `CreateLead` unless
  the caller already chose or the import is `silent`; a person who left falls back to the department. Set by Admins on
  the Distribute screen.
- New tables and columns of that update are behind `ClientCare::ready()` (one `Schema::hasTable`, remembered): code is
  on the server before an Admin clicks "Update system", and it has to work as before until then. Keep new code that
  touches them behind it. Someone who works only on an Upsell team (`CareTeams::worksClientsOnly`) lands on Clients and
  has no lead screens in the menu.
- Logs are for Admins and Super Admins only (user decision, 12 Oct 2026): the Logs screen (admin area and inside
  a brand), its downloads and the brand dashboard's "Recent activity". Managers and Agents see none of it, and no
  brand role carries a logs permission; do not add one. A lead's own timeline is part of the lead and stays.
  "Update system" re-runs `RolesAndPermissionsSeeder`, so a change to `BrandRole::permissions()` reaches the server.
- Logs (`app/Modules/Activity`): `LogArchiver` writes daily archive files and is the only code that deletes from
  `activity_log`, apart from `DeleteLeadForever`; entries on a lead's timeline stay as long as the lead does and go only
  when it is deleted forever. Retention lives in `LogSettings` (spatie settings).
- Updates (`app/Modules/System`): the site deploys itself when `main` is pushed, so what is left for an Admin is to
  apply the new version. `resources/changelog.php` lists every release in plain words; its top entry is the code
  version. `SystemUpdater` says an update is ready when that version differs from the installed one (the last
  successful `DeploymentType::Update` row) or when migrations are pending; `/admin/updates` (`UpdatesPage`) shows
  what changed and the "Update system" button, which backs up, migrates, clears the caches and records the
  version inside the request (no queue, no scheduler). Admins see a bar on every screen until it is applied.
  **Every push that changes what a person sees adds its lines to `resources/changelog.php`** (new version on top:
  last number for fixes, middle number for features). Never cache config or routes on the server: a later
  deploy would run against the stale cache.
- Load audit (12 Nov 2026, 1.57.1; live database read through phpMyAdmin, 64 MiB, nothing wrong): a `ready()` check asks
  `KnownSchema::table()` / `column()`, never `Schema::hasTable` (15 information_schema questions a page before): a yes
  is kept for good in the cache entry `schema:known` (one read a request), a no is asked again, "Update system" clears
  it. `liquify:tidy` (01:05, `TidyDatabaseCommand`) deletes run-out rows of the database cache, bell entries read over 90
  days ago (unread stay) and shrinks heavy profile photos; `model:prune` also takes `HealthCheckResultHistoryItem` (it was
  the largest table). A profile photo is stored through `SmallPhoto::store()` (512 px WebP). A new table that grows by
  itself needs its clean-up in the schedule. Tests: `tests/Feature/System/TidyAndSpeedTest.php`.
- Dashboard numbers go through `DashboardCache` (60 seconds, flushed by the lead events). After changing lead queries run
  `php artisan liquify:speed-check`.
- Design system: `resources/css/app.css` (tokens from the document, plain-CSS `lq-*` components in
  `@layer components`) and `resources/views/components/ui`. Light and dark via the `.dark` class; the choice is
  kept in localStorage and the `lq_theme` cookie, which the layout reads so the mode survives `wire:navigate`.
  One corner scale: 16 px cards (`--lq-radius-card`), 12 px inner panes and menus (`--lq-radius-inner`), 10 px
  controls. Cards use `--lq-card` (translucent in dark mode); only the sidebar, top bar, menus and dialogs blur.
- LiquifyCRM's logo (user request, 20 Oct 2026): rising bars with an arrow. `<x-ui.logo>` shows `liquify-logo.webp` (dark
  lettering) or `liquify-logo-dark.webp` (white lettering) by mode; `liquify-mark.webp` is the bars alone (narrow sidebar).
  The browser tab is the orange tile (`favicon.ico`, `favicon-96.png`); the installed app, home screen and desktop alerts
  are the dark tile (`icon-180/192/512.png`, `icon-maskable-512.png`), all in `public/images/brand`. The offline page
  carries its icon inline (no server there). Show the logo through the component, not as text beside a mark.
- Working screens (12 Oct 2026): list screens put their views (`lq-views`), search (`lq-search`) and filters on the
  list card; filters in use are chips (`LeadsIndex::chips()`, `removeFilter()`). `LeadPanel` is the lead everywhere:
  slide-over on the list and the pipeline (`PreviewsLead` trait plus the `lead-sheet` partial) and two columns on its
  own page (`page: true`). Its pipeline path calls `moveTo()`; Won always goes through the sale sheet. Pipeline and
  Inbox are full width (`lq-wide` on the root). People outside the team get a coloured avatar (`<x-ui.avatar tone>`);
  due dates go through `<x-ui.due>`. In a table the name cell is `lq-td-person` (it takes the free width and cuts long
  text short) and nice-to-have columns are `lq-col-wide` (hidden below 1340 px): a table must fit its card at 1280 px.
- Record screens (12 Oct 2026): a list or a record starts with a row of small facts (`<x-ui.mini>` in `lq-minis`).
  A record's own page is a hero plus `lq-split` (the story on the left, a 22 rem rail of facts on the right).
  Targets are blocks per department (`lq-tgroup`, `target-row` partial); the logs are a feed by day (`lq-feed`)
  with the kind of event as views and the other filters as chips. A website's check tiles are `lq-probe`:
  `lq-check` is the checkbox label, so never reuse that name. A bar that Livewire shows with `wire:dirty` goes
  inside a wrapper (`lq-floatbar-hold`), because Livewire sets its own `display` on the element.
- Error pages live in `resources/views/errors` (one `page.blade.php`, a line per code) and use the sign-in look;
  they must work without the database or a signed-in person. Menus are solid, not see-through: a menu inside the
  blurred top bar cannot blur what is behind it. A pivot role is an enum (`DepartmentRole`), never compare it with
  a string.
- Live updates (12 Oct 2026), never websockets: the hosting has no daemons. `App\Modules\Core\Support\Live` keeps a
  stamp per brand and per person that moves on every change (`BelongsToBrand` models, `Message`, a new bell entry).
  `app.js` asks `GET /api/live` every 4 seconds with the signed token on `<main data-live>` (no session, one cache
  read) and, when a stamp moved, reloads the roots marked `data-live-refresh`, fires `lq-changed` (the board) and
  `lq-notified` (the bell). A new screen that shows shared data gets `data-live-refresh` on its root, never a short
  `wire:poll`; a form that people type into (Targets, lead form) does not. `wire:poll.60s` stays as a fallback.
  Chats have their own stamp (20 Oct 2026): `Message` and models with `const LIVE_CHAT` (Conversation) call
  `Live::touchChat()`, which reloads only roots marked `data-live-refresh="chat"` (Inbox, thread, lead panel, admin
  Overview), so receipts and messages do not reload every screen of the brand. The sidebar's counts are refreshed by
  app.js from `brand.menu-badges` / `menu-badges` (`MenuBadgesController`, keyed by item URL, `data-badge-for`) when a
  stamp moves and after the person's own actions. `RunSoon` adds its own `Live::flush()` after the job: the request's
  flush runs before after-response jobs, and a change made within the quiet second was otherwise never published.
- Tabs open over a deploy (26 Oct 2026): `/api/live` also returns `v` = `Live::build()` (changelog version + Vite
  manifest hash) and `<main data-live-build>` is the build a page was drawn with. When they differ, app.js shows the
  `data-new-version` bar, turns the next `wire:navigate` into a full load, reloads a background tab with no typed text,
  and reloads instead of Livewire's error dialog when a request fails. The error page's "Try again" goes to the
  Referer for anything but a GET: `url()->current()` inside a Livewire request is `/livewire-…/update` (a 405 as a page).
- Notes never lost, quiet background refreshes (user report, 27 Oct 2026: notes lost "since 5", an error screen "again and
  again"; the live log had no server error since 21 Oct). The lead's note box is `x-data="draft({ property, key })"` with
  `data-draft` on the textarea: app.js keeps what is typed in localStorage `lq_draft:note:{user}:{lead}` and puts it back
  when the box is drawn again, drops it once `$wire.note` is empty (saved), after 7 days, and all of them on a sign-out
  form. Never draft a client's saved text (it holds passwords). `typedSomething()` skips `data-draft` boxes. A request
  that only calls `$refresh` (live updates, wire:poll) and fails is silenced in `Livewire.interceptRequest` (the next round
  tries again); a person's own click still shows Livewire's error. When outdated, a failed click with typed words keeps
  the page and shows `data-new-version-failed` in the bar instead of reloading. Livewire 4 keeps keystrokes typed while a
  refresh is in flight (`mergeNewSnapshot` only patches what the server changed), so refreshing a screen with a box being
  typed in is safe.
- Profile names (user report, 27 Oct 2026: a form carries what the person typed; Messenger searches only profile names):
  `leads.profile_name` (behind `ProfileNames::ready()`) is the name on their Facebook profile (`@username` on Instagram
  when Meta gives no name), only ever from Meta: `SyncContactProfile` (also returns `profileName` for a chat that gets its
  lead afterwards), `LearnProfileName` (lead form via `inbox_url`, or the lead's chat; `due()` once in 12 hours per lead;
  run inline by `ProcessMetaEvent::leadAd`, RunSoon from `LeadPanel` render, and `meta:profile-names` every ten minutes for
  open leads of 60 days). `ProfileNames::shown()` is null when it equals the lead's name; shown under the lead's name, in
  the list's second line, on Pipeline cards, in the copy text and Ctrl K, and searched by LeadsIndex, Pipeline and
  GlobalSearch. `MetaGraph::contactProfile(withPicture: false)` skips the picture call.
- Client details (user request, 27 Oct 2026, "for agent as well"): `ClientPolicy::update` = whoever may `view` the client
  (owner, helpers, the Upsell team's Manager, a front Manager until the hand-over, Admins), Agents included.
  `UpdateClientDetails` changes only the client (name, phone, email); its lead and invoices keep theirs; the log names
  the fields, not the values. "Edit details" tile and the Contact card link on `ClientShow`.
- New leads by email (user request, 27 Oct 2026: an email a lead filled the inbox and hit Hostinger's sending limit,
  "451 hostinger_out_ratelimit"): `LeadNotifier` sends new and sent-to-team leads to the bell only (`mail: false`); the
  "assigned to you" email stays. `leads:digest` (cron `0 */3 * * *` in `liquify.default_timezone`) emails each person
  `LeadDigestMail` built by `LeadDigest`: Admins every brand, a Manager the teams they lead, a brand's
  `notification_emails` that brand; per brand the new leads (8 listed), the count, and how many wait for a person;
  nothing new, no email. The window runs from the cache key `LeadDigestCommand::LAST` (else 3 hours, at most a day)
  to the start of the minute. The body is `leads::mail.digest-body` (inline styles, tables) put into the markdown
  message on one line, so the markdown reader leaves it alone. Backup reports go to `BACKUP_NOTIFY_EMAIL` or
  backups@ the APP_URL host (spatie refuses an address without a dot at start-up, so local is `localhost.test`).
- Alerts and the installed app (user request, 14 Oct 2026): `NotificationBell::tick()` dispatches `lq-alert` with up to three
  new entries; `app.js` plays a chime made with Web Audio (no file) and asks `public/sw.js` for desktop notifications, which it
  shows only while no LiquifyCRM window is focused. Sound and desktop alerts are choices of the computer (localStorage
  `lq_sound` / `lq_desktop`, "On this computer" under the bell); one tab claims each entry (`lq_alerted`). While alerts are
  on, a hidden tab still asks `/api/live`, every 15 seconds. The service worker sends page opens straight to the server and
  keeps only `offline.html`: never cache app pages or build files there (a deploy must be used at once), and a failure to
  keep the offline page must never stop it installing. Its fetch handler is what lets Chrome offer "Install app" (account
  menu, bell).
- Web Push (user request, 14 Oct 2026; package `minishlink/web-push`, approved): desktop alerts also with LiquifyCRM closed.
  `push_subscriptions` (behind `WebPush::ready()`) holds each browser's endpoint and encrypted keys; `PushSettings` holds the
  VAPID pair, made on first use by `WebPush::keys()` (Windows PHP needs `OPENSSL_CONF` for that; on failure it waits an
  hour). Every new bell entry of someone with a subscription goes out through `SendWebPush` (RunSoon, one try, tag = the
  bell entry's id, so the page path and the push never show twice); 404/410/403 forget the browser. The page subscribes on
  every load while desktop alerts are on and posts to `/push/subscription`, which accepts only the browser makers' push
  hosts (the server posts there: never loosen that list). Signing out deletes this browser's row (session `push_endpoint`).
  `sw.js` shows a push unless a LiquifyCRM window is focused, and keeps the sound choice for closed-app pushes in Cache
  Storage. Tests swap `PushTransport` for a fake and use a fixed key pair.
- Sign-in pages (user request, 14 Oct 2026): `x-layouts.guest` is a split screen (form side `lq-auth-side`, artwork
  `lq-auth-art` with decorative floating cards from 1024 px). Pages that wrap their form in `.lq-glass` lose the card
  inside `.lq-auth-panel`. Error pages keep their own markup (`lq-guest-*`).
- Nothing a person waits for depends on the scheduler's minute: `AppNotification` writes the bell entry at once
  (`viaConnections`, only the email is queued), and `RunSoon::dispatch()` runs a job right after the response
  (incoming website and Meta events, Messenger replies). Only for jobs that keep their own failure on the record.
- The lead slide-over (`lead-sheet` partial) is always in the page and shown with `x-show="$wire.open !== null"`:
  a click sets `$wire.open` in the browser first, so it opens at once with a skeleton. Dialogs and slide-overs are
  solid (`--lq-panel`) and only the backdrop's dim fades: a blurred panel inside a blurred, fading backdrop flickers.
- Speed (measured on the live site, 12 Oct 2026): the server answers in 25 to 160 ms, but one round trip from the
  user's network costs about 270 ms, so what counts is fewer round trips and showing something before the answer
  comes. Sidebar links are `wire:navigate.hover` (the page is fetched on hover; only for screens whose GET changes
  nothing, never a chat link, which marks the chat read). Chart.js is a separate chunk, imported by the `chart`
  Alpine component on first use. Keep the page-enter animation short (280 ms).
- Editing a note (user request, 4 Nov 2026: agents write wrong notes): `EditLeadNote` changes the body and sets
  `lead_notes.edited_at` / `edited_by` (behind `NoteEdits::ready()`), logging `leads.note_edited` with the new excerpt
  and the old one (`before`, for the Admins' Logs). `LeadPolicy::editNote`: the author while they may `update` the lead,
  or whoever may `assign` it (Admins, the team's Manager); an Agent never edits a colleague's note. The pencil on each
  note opens an Alpine box (`LeadPanel::saveNote`, false keeps it open); the timeline's "Note added" quotes an edited
  note's current words. No delete of notes was asked for.
- A lead's details (name, phone, email, company, address, service) are changed through `UpdateLeadDetails`; the
  dialog is the `EditsLeadDetails` trait plus the `lead-details` partial, on `LeadPanel` and in the Inbox. Someone
  who sees email and phone masked never gets them shown there. The Inbox assigns with `AssignLead` from its side
  pane (a select) or, below 1440 px where that pane is hidden, from the two buttons in the thread's head.
- A Messenger contact's name and picture come from `SyncContactProfile` (`MetaGraph::contactProfile()` asks the
  profile, then the Page's own chats for the name, then the picture alone; again once a day, the picture's address
  expires). Meta shares them only for people the app may see, and never a profile link.
- Chat (12 Oct 2026): a reply is sent inside the request (`SendMessengerReply::dispatchSync`) and its bubble is
  drawn by Alpine before the answer (`sending` on the thread root, inside `wire:ignore`). A reply written on
  Facebook itself arrives as an echo (`message_echoes` is in `MetaSource::FIELDS` and must be ticked in the Meta
  app's webhook) and is stored as an outgoing message with no sender; the echo of our own app is skipped by
  `app_id`. Attachments are shown from Facebook's address out of `messages.raw` (`Message::attachments()`), never
  copied: the privacy policy says so.
- A brand with a logo is a light tile ringed in its colour (`lq-avatar-logo`), the logo `contain`ed with padding.
  `Brand::primaryColor()` skips a colour that says nothing (near white or black) and falls back to the second one.
  A chart inside `wire:ignore` carries a `wire:key` built from its data so it redraws when the numbers change.
  The Chart instance lives in a closure, never on Alpine's reactive `this` (a proxied Chart recurses on update).
  A row that joins a `lq-live` list is lit by `app.js` (`lq-arrived`), never by a CSS rule on every row.
- Add brand (user request, 13 Oct 2026): `BrandWizard` is four steps (basics, look, teams, check) and its first
  screen asks for the website alone. `BrandWebsite::details()` reads the site (schema.org data first, then links and
  tags, then its contact page; a page is kept five minutes) and fills the name, link, currency and time zone
  (`Countries`, from the country) and the company details. What somebody typed (`$typed`) is never replaced.
- Company details (phone, email, address, registered name, company number, tax number) live in
  `brands.settings.company`, on purpose not in columns: no screen waits for "Update system". Read them with
  `Brand::company()` / `legalName()`; the brand's invoices and contracts will. Every writer of `settings` merges.
- A brand's colours (the user's rule, 13 Oct 2026): the website's colour is `colors.secondary`, and `colors.primary`
  is white, the tile behind the mark (`Brand::tileColor()`, passed as `:tile` to `<x-ui.avatar>`, `--brand-tile`). A
  logo on a tile of its own colour disappears. `primaryColor()` is still the brand's own colour for chips and charts,
  so older brands (colour in `primary`) look as before. `BrandIdentity::fetch()` also stores the main logo
  (`brands/logos/fetched-{id}`; WebP and AVIF as PNG for documents). It leaves out a white logo on a see-through
  background, refuses an SVG with a script, and never replaces a picture somebody uploaded (only `fetched-` files).
- `StarterTeams` / `CreateStarterTeams`: Front Sales (kind `sales`), Upsell and Project Management (both kind
  `upsell`) in one click, in the wizard and on the Departments screen while a brand has none. A long list is a
  `<x-ui.picker model options pinned>` (search in the browser; time zones come from `Timezones::options()`), not a
  `<select>` of four hundred.
- A lead's screen (user request, 13 Oct 2026): what the person asked for is always in view. `LeadEnquiry` splits
  `leads.fields` into the answers (shown under "What they asked for", written as sentences) and the source facts
  (their own block); there is no Message tab. `LeadPanel`'s blocks are in two groups (`lq-lead-col-main` /
  `lq-lead-col-side`): `display: contents` plus `order` on one column (the slide-over), two columns on a wide page.
  Tabs are Notes (default, with the note box), Follow-ups, Messenger, Timeline. `lq-composer` is the chat's box,
  the note box is `lq-notebox`.
- Assigning from where you are: `<x-leads::assign-menu>` inside an `x-data="assignMenu({...})"` (the list's root,
  the panel's root), opened with `openFor($el, {lead, dept, owner})`; `quickAssign` / `quickSend` on `LeadsIndex` and
  `LeadPanel`. `AssignableAgents::people()` leaves out people who only work clients, and `find()` is the server's
  check. The menu is teleported and `position: fixed` (a table's scroll box or the slide-over would cut it).
  Unassign (user request, 26 Oct 2026): the menu's `unassign` callback (`LeadPanel::unassign`, `LeadsIndex::quickUnassign`,
  bulk Assign › "Nobody" = `bulkAssignTo` 0) calls `AssignLead` with null, for whoever may `assign` the lead (Admins, its
  Manager); the lead keeps its department and waits in the queue, its open follow-ups wait with no owner and go to the
  next one. The Inbox's assign select already had "Unassigned".
- Front sales sees its team (user request, 19 Oct 2026): `Lead::scopeVisibleTo` adds, for anyone on a front (non-Upsell)
  team (`User::frontDepartmentIds()`), that team's leads and the leads with no department. `scopeWorkedBy` is the old
  rule (own leads, a Manager's departments) and is what `LeadPolicy::update` / `reveal` / `recordSale`, `Task::visibleTo`,
  an Agent's dashboard numbers and the Pipeline's draggable cards use: a colleague's lead is read-only (contact masked,
  its money only through `Sale::visibleTo()`, its chat not marked read, only its owner replies). A free lead is taken
  with `TakeLead` (row lock, `LeadAlreadyTaken` names who was first) through `TakesLeads::takeLead()` on the list,
  panel, dashboard and Inbox (`inbox-take`): it logs "Taken by", opens the contact as a reveal and offers Undo (`take`).
  Take is the one way to get a lead that skips `AssignableAgents`; `LeadPolicy::take` guards it. `AssignableAgents`
  offers Managers too (the asker first, "(you)"); round robin stays Agents only. `LeadNotifier` gives a free lead's
  front people a bell (sound, desktop, push) without email.
- Taken by (user request, 27 Nov 2026, 1.64.0): Leads › Filters › "Taken by" / "Taken when" (`LeadsIndex::$takenBy` /
  `$takenIn`, URL `taken` / `taken_in`) for Admins and Managers, never Agents, and only a person of
  `AssignableAgents::for()`. `LeadTakes::leadIds()` reads the timeline: a take is a `leads.assigned` line caused by the
  person it went to (no new column, older takes count); one given back by the same person within `UNDO_MINUTES` with
  nobody in between is not a take. The summary counts archived ones too. The user found the filter too hidden (same day): the
  main place is Team › Performance › Leads taken (the Performance tab is `Menu::performanceTab()`, user request same day: add every
  new performance screen there as a child, never top-level; `LeadsTaken`, `brand.leads.taken`, `LeadTakes::perPerson`: today, this month, last month,
  all, still theirs, won; numbers link to the filtered list), also a button on Leads. Tests: `tests/Feature/Leads/TakenByFilterTest.php`.
  1.65.0 (user: "add all in performance"): Leaderboard (`SalesReport::agentRows`, money received), Response speed, Activity,
  Conversion, Lost reasons (`app/Modules/Leads/Livewire/App/Performance/*`, routes `brand.performance.*`). Numbers come from
  `TeamPerformance` (one month of the viewer's calendar, per person, no table of its own: first contact = the lead left New,
  replies = `messages` out by `sent_by` but not notes/events, overdue = due in the month, passed, not done; lost = lost leads
  by `last_activity_at`, as on the Dashboard). Each screen uses `PerformancePage` (access, month picker, the viewer's people
  from `AssignableAgents::people`, `screens()` = the tab's children and the links row in `leads::partials.performance-head`).
  A new performance screen: add it to `screens()`, its icon in `Menu::performanceTab`, a route. Tests: `PerformanceTest.php`.
- Archived leads (user request, 19 Oct 2026): `leads.archived_at` / `archived_by`, behind `LeadArchive::ready()`.
  `ArchiveLead` (handle, `bringBack`) for whoever may `assign` the lead (`LeadPolicy::archive`; `archiveAny` for the
  Archived view and the bulk buttons); Agents do not archive. An archived lead stays visible and openable but is out
  of every working list: `unassigned()` / `queue()` leave it out by themselves, and the list's views, Pipeline,
  Inbox list, `Task::visibleTo`, an Agent's counts and the menu badges use `unarchived()`. Arrival numbers (charts,
  Overview, reports) still count it. Whatever means the person got in touch again calls `Lead::heardFrom()` instead
  of `touchActivity()` (repeat enquiry unless `silent`, `MergeLeads::join`, an inbound message, a tapped ad), which
  brings the lead back with a timeline line. A new working list of leads must use `unarchived()`.
- When a lead arrived (user request, 19 Oct 2026): `<x-ui.received :at>` (`inline` for one line) shows "6h ago" over
  the day and time for three days, then the date over the day and time, in the viewer's time zone. Most other times in
  the app are still shown in UTC.
- The viewer's time zone (user request, 20 Oct 2026): `ViewerTime::zone()` is the Profile's (empty = "Automatic"), else
  the computer's (`lq_tz` cookie set by app.js on every page, excluded from cookie encryption), else
  `liquify.default_timezone`. `<x-ui.due>`, `<x-ui.received>`, the greeting and follow-ups use it. A date or time a person
  types is read with `ViewerTime::parse()` (stored UTC) and shown back with `ViewerTime::field()`; "today" in a query is
  `ViewerTime::startOfToday()` / `endOfToday()` (UTC moments), never `now()->startOfDay()`. A Carbon in another zone must
  be turned to UTC before it goes into a query. The top bar's clocks (`clocks` in app.js, `BrandClocks::choices()`) show
  the computer's time, the brand's and up to three brand zones kept in localStorage `lq_clocks`.
- Leads list and Pipeline are newest first by default (`LeadsIndex::ORDERS` / `Pipeline::ORDERS`, the Sort choice); a
  column heading still takes over on the list. Add a lead takes "When they got in touch" (`receivedAt`, viewer's zone):
  an older enquiry is created with that `created_at` and its timeline says so.
- A sale in another currency (user request, 20 Oct 2026; rates of the ECB from api.frankfurter.dev, named on the privacy
  page): `sales.amount` / `amount_paid` stay in the brand's currency, so targets and reports never convert;
  `charged_currency`, `charged_amount`, `charged_paid`, `exchange_rate` and `sale_payments.charged_amount` (behind
  `ExchangeRates::ready()`) keep what the client was charged. `ExchangeRates::deal()` converts at the close date's rate in
  `RecordSale` / `RecordUpsell`; payments are typed in the charged currency and converted at the sale's own rate (the last
  one settles exactly); `CorrectSale` keeps the rate; invoices use `dealAmount()` / `dealCurrency()`. Show a sale with
  `Sale::label()` ("£1,000 (€1,187.60)"). The sheets use `ChoosesSaleCurrency` and `sales::partials.deal-amount`.
- Targets: headings over the groups say what the fields are; a department or the brand without its own target is shown
  against what its people's (teams') targets add up to (`TargetsPage::withImpliedTargets`, `Progress::summary()`).
- Follow-ups (user request, 20 Oct 2026) open on a week calendar (Month and List beside it) in the viewer's zone, with the
  lead slide-over and drag to move (`ScheduleFollowUp::reschedule`). `followups:remind` (every minute, in the background)
  sends the owner a bell entry, no email, 10, 5 and 1 minutes before (`RemindFollowUpsCommand::STEPS`), once per follow-up
  and time (cache key), catching up a missed minute.
- Won stays Won (user request, 19 Oct 2026): `ChangeLeadStatus` throws `LeadIsWon` when a lead with a sale
  (`Lead::hasSale()`) would leave Won; every caller catches it (panel, pipeline, bulk status, undo) and the path and
  pipeline card stand still. A wrong Won is undone only by `CorrectSale::delete` (Admins), which frees the lead.
- Part payments (user request, 19 Oct 2026): `sales.amount`
  is the deal, `sales.amount_paid` what is in, each payment a `sale_payments` row (behind `SalePayments::ready()`; the
  update gives every older sale one payment of its full amount). `RecordPayment` (`handle` never takes more than is
  owed; `opening` for "Paid now" in `RecordSale` / `RecordUpsell`), `SalePolicy::recordPayment` (seller, their
  Manager, the client's care team, Admins), the `RecordsPayments` trait with `sales::partials.payment-sheet` and
  `<x-sales::sale-payments>`. A payment is never a new sale: the count of sales, lifetime value and lead value read `amount`.
- What counts as achieved (user decision, 26 Oct 2026, replacing "the whole deal counts" of 19 Oct): revenue on the
  dashboards, targets, the leaderboard, the Targets screen and the admin Overview is the money received in the month,
  whenever the sale was closed (`SalePayments::received()`; a sale with no `amount_paid` counts in full on its day).
  The rest of a deal is "Still to collect" (`SalesReport::totals()` `due` / `owing`) and counts in the month it is paid.
- Resources (user request, 19 Oct 2026; module `app/Modules/Resources`): `BrandResource` (table `resources`, behind
  `BrandResources::ready()`) is a brand's template or material, a file (a `files` row, fileable the resource, saved by
  `SaveResource`, served only by `ResourceFileController`) or a link. Everyone in the brand sees and downloads; Admins
  and Managers manage (`BrandResourcePolicy`). In every brand menu.
- Invoices (user request, 19 Oct 2026; `spatie/laravel-pdf` with its DOMPDF driver, from the architecture document's
  package table, called with `->driver('dompdf')` so no config is needed): `CreateInvoice` numbers per brand and year
  (`invoices`, behind `Invoices::ready()`, a snapshot of who, what, total and paid), renders it with `InvoicePdf`
  (`sales::invoices.pdf`: tables and DejaVu Sans only, DOMPDF has no flex or grid; the mark from `InvoiceLogo`, which
  passes raster logos, turns WebP/AVIF into PNG, keeps an SVG only when plain, else a 96 px+ favicon, else initials) and keeps the PDF as a client file (category invoice, on
  the lead for a front sale). `SalePolicy::invoice` = the people of `recordPayment`; the `CreatesInvoices` trait with
  `sales::partials.invoice-sheet` never fills in a contact the person sees masked. Number prefix, bank details, due
  days and note are `brands.settings.invoice` (`Brand::invoiceSettings()`), edited on the Admin brand form.
- Copy a lead (user request, 19 Oct 2026): `LeadEnquiry::copyText()` (name, phone, email, source, message and
  answers, contact masked as the viewer sees it) behind the copy button in the lead's hero.
- One person, one lead: a Facebook lead form carries `inbox_url`, whose number is the person's Messenger id on that
  Page (`LeadMatcher::messengerId()`). `ProcessMetaEvent` joins a form to the chat's open lead (`MergeLeads::join`)
  and a chat to the form's open lead (`LeadMatcher::byMessenger`). `LeadMatcher::twins()` finds existing pairs for
  the panel's hint; `MergeLeads::handle()` merges two open leads (whoever may `merge` both: `LeadPolicy::merge` is
  assign, update or take, so since 26 Oct 2026 front sales merges its own and free leads; a colleague's twin is only
  named, for its Manager to merge). Never merge on a name
  alone: a name is only a hint. A lead's timeline moves with it (`activity_log.subject_id`), nothing is deleted.
  The one exception (user decision, 4 Nov 2026; seen on live that only 2 forms in 14 carry `inbox_url` and the person
  writes on Messenger 3-4 minutes after the form): a Facebook form and a Messenger chat of the same Page
  (`source_id`) under exactly the same full name of two words or more, within `LeadMatcher::SAME_NAME_MINUTES` (60),
  are joined by `ProcessMetaEvent` (`LeadMatcher::sameNameOnPage`), never when their email or phone differ or either
  names another chat. A close name (Rob Alexander, Robert James Alexander: `closeName`) is never joined: the new chat
  goes to the form's owner and team (`keeperOf`) and `twins()` offers the pair ("a similar name, 3 minutes apart").
  Instagram chats are not part of it. `ProcessMetaEvent` handles one Page's events at a time (`Cache::lock`
  `meta-page-leads:{page}`, 20 s wait, then goes ahead), because two events of the same moment each started a lead.
  Contact from the chat (user request, same day): `TakeContactFromChat` puts the first email and real phone number
  (`ChatContacts`, `PhoneNormalizer::strict`: libphonenumber `isValid`, never an ISBN, never the brand's own email,
  website domain or company phone) of an incoming Messenger or Instagram message on the lead when it has none, never
  replacing what is there and never from the team's replies (echoes); the timeline line `leads.contact_from_chat` names
  what was taken, never the value. `twins()` then offers the other lead by "the same email / phone number" (sure, not
  joined by itself). `leads:chat-contacts` (03:30 nightly) catches up older chats of open chat leads of 60 days.
  The privacy page says so.
  "What they asked for" is in parts by origin (user report, same day: a merged lead's Messenger message looked like the
  form): `LeadEnquiry::parts()` gives a form part (answers, and the lead's message unless it was written in the chat)
  and a chat part (the message as a bubble, `lq-ask-bubble`, "Open the … chat"), oldest first. `LeadPanel::chatSaid()`
  reads the person's first message and whether `leads.message` is one of theirs; `formArrivedAt()` takes the lead's
  `created_at`, or for a chat's lead the `leads.form_joined` / form `leads.created` line of the loaded timeline.
- Instagram direct messages (user request, 14 Oct 2026) use Meta's Instagram API with Facebook Login: the same app,
  webhook and Page token as Messenger. `meta_sources.instagram_id` / `instagram_username` is the professional account
  linked to a Page (read by `ConnectFacebook::syncPages`), so the account follows its Page's brand and `lead_routes` row.
  An `object: instagram` webhook entry is the account and the sender an IGSID; the event is `ProcessMetaEvent::INSTAGRAM`,
  the chat `channel = instagram` (the @username in `contact_handle`), the lead `LeadSource::Instagram`. Echoes come in
  `messages` with `is_echo`; a deleted message (`is_deleted`) is stored as `mid:deleted` and wipes the words; a
  `referral` alone (a returning person tapped an ad) puts the ad on the open lead (`leads.ad_tapped`). Replies
  carry no `messaging_type` and fit `Conversation::replyTooLong()` (1,000 bytes). The new columns are behind
  `Instagram::ready()`. Code that shows a chat asks `isInstagram()` / `channelLabel()` instead of saying "Messenger".
- Connect Facebook must stay quick (live 503 on 14 Oct 2026: Hostinger cuts a long request): `MetaGraph::pages()` brings
  the Pages, their tokens and Instagram accounts in one call, and `SubscribePages` (via `RunSoon`, after the answer)
  subscribes only Pages that need it (`force` on Refresh Pages). Never add a Graph call per Page inside a request.
  A refused reply is shown through `MetaException::forPeople()` (368 is Meta blocking the account, not us).
- Global search (user request, 18 Dec 2026, 1.75.0): Ctrl K (`GlobalSearch`, view `core::livewire.global-search`, rows
  `core::livewire.partials.found`) searches every brand of `accessibleBrands()` (an Admin in one query without `BrandScope`,
  others brand by brand inside `CurrentBrand::within`, the open brand first) through `SearchTerms`: every word of a name in any
  order; a number by its digits (`digitsOf()` in SQL, the last nine decide), so spaces, +44 or a leading 0 do not matter.
  Someone who sees contacts masked still matches an email or number only whole and sees it masked. People: Admins every account,
  IT the People list, a Manager (`UsersManage`) their brand's Members. Screens come from `Menu::for()` (the person's own menu),
  never a list of our own. Eager loads of brand-scoped relations across brands need `withoutGlobalScope(BrandScope::class)`.
  Tests: `tests/Feature/Core/GlobalSearchTest.php`.
- Speed (18 Dec 2026, 1.74.0): the lead slide-over is its own component, `LeadSheet` (the `lead-sheet` partial is its
  view), placed in Leads, Pipeline, Follow-ups and Reach out with `@livewire(LeadSheet::class, [...], key('lead-sheet'))`. A
  screen opens it with the browser event `lq-open-lead` ({ id, name?, sub? }; from PHP `$this->dispatch('lq-open-lead', id: …)`),
  never with a method of its own: opening a lead must not redraw the screen behind it. The open row is lit through
  `$store.leadSheet.open`. On Leads, ticking rows and the Filters toggle stay in the browser (`wire:model`, `$wire.selected`).
  Admins get a `Server-Timing` header (`AddServerTiming`) to measure the live site in the Network tab.
  Pipeline drag (user request, same day, "like Trello"): `kanban` in app.js, pointer events (mouse and pen; touch taps open),
  `Pipeline::move($lead, $status, $before)` and `$placed` keep a dropped card where it landed while the board is open (no saved
  position, no reordering inside a column). While a card is in the air a `morph.updating` hook skips the board, and every way
  out (release outside the window, Esc, blur, error) ends the drag: the user saw cards get stuck. Tests: `PipelineDragTest`.
- A click on a lead in the list or the pipeline opens the slide-over, always; the row carries no link to the full
  page (it stole clicks). "Open full page" in the slide-over builds its address from `$wire.open` in the browser.
- The bin (user request, 16 Oct 2026): `LeadsBin` at `/b/{brand}/leads/bin` (Admins only, `LeadPolicy::restoreAny`; Settings
  menu and a Bin button on Leads). `Lead::inBin()` is a deleted lead with a `leads.deleted` line on its timeline, so every
  way of deleting a lead must log that line. A merged lead has none (its history moved) and is never in the bin: restoring
  it would make an empty twin. `RestoreLead` brings a lead back and sends it to the queue if its team or owner is gone.
- Delete forever (user decisions, 16 Oct 2026): every Admin (`LeadPolicy::forceDelete`), password asked again.
  `DeleteLeadForever` removes the lead, its notes, follow-ups, chat (conversation and messages), inbound events, bell
  entries linking to it, its timeline and the leads merged into it, and writes one `leads.deleted_forever` line with no
  personal details. A sale stays (its `lead_id` becomes null) and so does the client; files added on the lead move to the
  client (deleted from disk when there is none). `leads:empty-bin` (nightly, 00:50) does it after `KEEP_DAYS` (30). The
  privacy pages promise those 30 days: change them with it. A new table that keeps a lead's data must be wiped there too.

## Conventions
- Form Requests for validation, Policies for access, Actions/Services for business logic,
  queued Jobs for slow work. `declare(strict_types=1)` everywhere. Pint (laravel preset) and
  Larastan level 6 must pass: `composer lint`, `composer analyse`, `composer test`.
- Heroicons only, plus the service marks in `x-ui.brand-icon` (Facebook, Messenger). One primary (orange)
  button per screen. Plain words on user screens.
- When a helper script rewrites a file, never write the result of a failed `preg_replace` (it returns null and
  blanks the file): use `str_replace`, and check the length before writing.
- Commit after each meaningful step. Never commit `.env` or secrets.
