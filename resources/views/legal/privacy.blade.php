@php
    $name = config('liquify.legal.name');
    $email = config('liquify.legal.email');
@endphp
<x-layouts.legal title="Privacy policy" :intro="'What '.$name.' collects, why, who sees it and how to have it removed.'">
    <div class="lq-legal-short">
        <p class="lq-legal-short-title">In short</p>
        <ul>
            <li>{{ $name }} keeps the enquiries a business receives, from its website, its Facebook and Instagram lead forms, its Facebook Page inbox and its Instagram direct messages, in one place so its team can answer them.</li>
            <li>We use that information only to provide this service. We do not sell it and we do not use it for advertising.</li>
            <li>You can ask for your information to be deleted at any time: see <a href="{{ route('legal.data-deletion') }}">Delete your data</a>.</li>
        </ul>
    </div>

    <h2>1. Who we are</h2>
    <p>{{ $name }} is a customer relationship tool. Businesses use it to collect their sales enquiries and to follow them up. In this policy "we" means {{ $name }}, and "the business" means the company whose website, lead form, Facebook Page or Instagram account you contacted.</p>
    <p>Questions about this policy go to <a href="mailto:{{ $email }}">{{ $email }}</a>.</p>

    <h2>2. Whose information we hold</h2>
    <ul>
        <li><strong>People who make an enquiry.</strong> You filled in a form on a business's website, filled in one of its lead forms on Facebook or Instagram, sent a message to its Facebook Page, or sent a direct message to its Instagram account.</li>
        <li><strong>People who connect Facebook.</strong> You signed in with Facebook to connect your Pages to {{ $name }}.</li>
        <li><strong>Team members.</strong> You have a {{ $name }} account and sign in to work.</li>
    </ul>

    <h2>3. What we collect</h2>

    <h3>When you make an enquiry</h3>
    <ul>
        <li><strong>From a website form:</strong> what you typed (usually your name, email address, phone number and message), the page you were on, and the campaign tags in the link you followed. The website may also send your IP address and browser type; those stay only in a temporary record that is deleted within 30 days, not with your enquiry.</li>
        <li><strong>From a Facebook or Instagram lead form:</strong> the answers you gave in the form, the names of the Page, the form, the ad and the campaign it came from, and the name on your Facebook profile if Facebook shares it, so the business can find your chat with its Page.</li>
        <li><strong>From Messenger:</strong> the messages you send to the business's Page and the replies you get, your name and profile picture if Facebook shares them, and the ID Facebook gives you for that Page. We do not download attachments; we keep only the reference Facebook sends with the message.</li>
        <li><strong>From an Instagram direct message:</strong> the messages you send to the business's Instagram account and the replies you get, your name, Instagram username and profile picture if Instagram shares them, the ID Instagram gives you for that account and, if you wrote after tapping an ad, the name of that ad. As with Messenger, we do not download photos, videos or shared posts; we keep only the reference Instagram sends with the message. If you delete a message, we remove its words too.</li>
        <li><strong>Your email address and phone number from a chat:</strong> if you write them in a Messenger or Instagram message, they are added to your enquiry when it has none yet, so the team can reach you and see that your chat and your form are from the same person.</li>
        <li><strong>Who is on a business's website:</strong> where the business has switched it on, the chat button tells {{ $name }}, every half minute while a page is open, which page it is (the address without anything after a question mark, and the page's title), where your visit came from (the website that sent you, and for a link from an advert or a campaign which ad network and the campaign's name, never the advert's own click code), the website you came from, your browser, device, your IP address and the place it belongs to (country, region and city, the network, the time zone, and whether it is a VPN or proxy), the time zone your computer is set to, whether you scrolled, tapped or typed on the page (not what you typed), and a random code kept in your browser's storage for that website. The team sees who is on the website now and the pages they read, and may invite you to chat. This is not linked to you by name unless you chat and give your details.</li>
        <li><strong>From the chat box on a business's website:</strong> the messages you write and the replies you get, whether and when a reply reached your browser and was shown to you in the open chat, the files you send (pictures, PDF, Word and text files), the name, email address and phone number you give, whether the team was here when you wrote, your browser, device, IP address and the place it belongs to (country, region and city, the network and the time zone), how often you visited, the thumb up or down you gave the chat if you did, and a small random code kept in your browser so the chat can go on from page to page. We do not use cookies for this. Where the business has switched it on, the team can read what you type in the chat box while you write it, before you press Send; those words are kept only for a few seconds to show them and are never saved, unless you send them. The email address and phone number are stored encrypted. Until you give an email address or a phone number you are only a visitor in the business's chat list and no enquiry is made for you; once you give one of them, an enquiry is made, or your chat is added to the one the business already has for you.</li>
        <li><strong>A voice call from the chat box:</strong> where the business has switched it on, you can press the phone button to talk to its team through your browser's microphone. The sound goes from your browser to the team member's browser and is not recorded or stored by {{ $name }}. We keep that you called, when, who answered and how long the call lasted, as a line in your chat. To connect the call the two browsers exchange their IP addresses through {{ $name }}; these are deleted when the call ends. When the two browsers can reach each other directly, each can see the other's IP address.</li>
        @if (\App\Modules\Mail\Support\Gmail::enabled())
            <li><strong>Emails with the team:</strong> when a team member emails you from {{ $name }}, it is sent from their own work Gmail and a copy is kept with your enquiry. When you email a team member who connected their Gmail, your email is read from their mailbox within a minute and a copy is kept the same way. Kept: who sent it, to whom, when, the subject, the words (as text, and the layout cleaned of scripts and pictures) and the names and sizes of attached files. The files themselves stay in Gmail and are fetched only when a team member opens one. The words are stored encrypted. {{ $name }} keeps only emails to or from the address of an enquiry or a client, never anything else of the team member's mailbox. An email's words may go to the AI helper (named below) to summarise your enquiry or draft an answer, with your name, email and phone number hidden first.</li>
        @endif
        <li><strong>What the team adds</strong> while working on your enquiry: notes, follow-up tasks, its status and, if you buy, the amount and date of each sale.</li>
        <li><strong>If you become a client:</strong> the files of your order that the team keeps for you (such as a contract, an invoice or the material you send), and any text you share with them for the work, such as a login to a service of yours.</li>
    </ul>

    <h3>When you connect Facebook</h3>
    <ul>
        <li>Your Facebook name and user ID.</li>
        <li>The names and IDs of the Pages you manage, and the username and ID of the Instagram account linked to each.</li>
        <li>Access tokens that let {{ $name }} receive the leads and messages of those Pages and their Instagram accounts, and send replies. They are stored encrypted.</li>
    </ul>
    <p>We ask Facebook only for the permissions this needs. {{ $name }} does not post on your Page, your Instagram account or your profile, and it never sees your Facebook or Instagram password.</p>

    <h3>When you have a {{ $name }} account</h3>
    <ul>
        <li>Your name and email address, and your phone number and job title if you add them.</li>
        <li>Your password, stored as a one-way hash that nobody can read, and the key of your authenticator app, stored encrypted.</li>
        <li>When, and from which IP address, you last signed in.</li>
        <li>A record of what you do in {{ $name }}, such as changing the status of an enquiry, with the time, your IP address and your browser type.</li>
        <li>If you connect your work Gmail: its address and the keys Google gives so {{ $name }} can send the emails you write in it (stored encrypted, never shown). {{ $name }} never sees your Google password. Disconnecting gives the keys back to Google and deletes them here.</li>
        <li>If you turn on desktop alerts: for each browser where you did, the address its push service gave it and the keys that encrypt alerts for it (stored encrypted).</li>
        <li>If you sign in, or try to, on a phone or tablet: a description of it (for example "iPhone · Safari"), its browser type, the IP addresses it came from and when it was last used, so an Admin can approve or block that phone. Refused sign-ins are recorded with the reason, the time, the IP address and the browser type.</li>
    </ul>

    <h3>Cookies</h3>
    <p>{{ $name }} uses only the cookies it needs to work: one for your session, one that protects forms against forgery, one that keeps you signed in if you tick "Keep me signed in", one that remembers light or dark mode, and one random code that lets {{ $name }} recognise the same browser again, so an Admin can approve or block a phone (only a scrambled copy of it is stored). There are no advertising or analytics cookies. For team members, the browser also keeps a few choices of that computer (light or dark mode, the notification sound, desktop alerts), a note they are writing on an enquiry until it is saved (for at most a week, and removed when they sign out) and a copy of the "You are offline" page; these stay on the computer and are not sent to us.</p>

    <h2>4. What we use it for</h2>
    <ul>
        <li>To show each enquiry to the team of the business it was sent to, so they can answer it, follow it up and record the result.</li>
        <li>To send the replies the team writes in Messenger or Instagram and, if the business has switched it on, an email saying your website enquiry arrived.</li>
        <li>To tell team members about new and assigned enquiries, in the app, on their computer's screen and by email.</li>
        <li>To show the business its own reports: how many enquiries arrived, from where, and how many became sales.</li>
        <li>To keep accounts safe and to keep a record of who did what.</li>
    </ul>
    <p>We do not sell personal information and we do not use it for advertising. Information received from Facebook and Instagram is used only to provide this service to the business that connected its Page.</p>

    <h2>5. Who can see it</h2>
    <ul>
        <li><strong>The business you contacted:</strong> its team members, each limited by their role. An enquiry sent to one business is never shown to another.</li>
        <li><strong>The administrators</strong> who run {{ $name }}.</li>
        <li><strong>Companies that work for us:</strong> the hosting company whose servers store the data (Hostinger), and the email service each business uses to send its emails.</li>
        <li><strong>Meta,</strong> when a reply is sent in Messenger or Instagram: it travels through Facebook or Instagram, as every message there does.</li>
        @if (\App\Modules\Core\Support\Ai\Ai::enabled())
            <li><strong>Groq,</strong> an AI service, when a team member asks the assistant to suggest a reply, to correct or translate what they wrote, or to summarise a chat or an enquiry, and by itself when a new enquiry arrives (to mark how soon the team should answer it), when a team member writes a note that names a day (to offer them a reminder) and when an enquiry is closed without a sale (to note why): it receives the words of that chat, enquiry or note with every name, email address and phone number replaced by a placeholder first, so it does not learn who you are or how to reach you. It never answers you by itself: a person reads what it wrote before anything is sent. It is set not to keep what it receives and not to train on it.</li>
        @endif
        @if (config('liquify.chat.geo', 'freeipapi') === 'freeipapi' && \App\Modules\Chat\Support\LiveChat::geoReady())
            <li><strong>FreeIPAPI,</strong> an address lookup service, when somebody opens a page with the chat box on a business's website: it receives only that browser's IP address and answers with the country, region, city, network and time zone it belongs to, so the team can see roughly where a visitor is. Nothing else is sent, and each address is asked about at most once a week.</li>
        @endif
        @if (\App\Modules\Chat\Support\Realtime::enabled())
            <li><strong>Ably,</strong> a live notification service, when the website chat is used: it carries only a signal that something changed in a chat, so the chat box and the team's screens can ask for it at once. It never receives a message, a name, an email address, a phone number or a file; the signal travels on a channel with a random-looking name.</li>
        @endif
        @if (\App\Modules\Chat\Support\CallServers::hasRelay())
            <li><strong>ExpressTURN,</strong> a call relay service, when a voice call from the chat box cannot connect directly between the two browsers (about one call in five): the call's sound, encrypted between the two browsers, passes through its server, which sees both IP addresses. It cannot listen to the call and nothing is stored.</li>
        @endif
        @if (\App\Modules\Mail\Support\Gmail::enabled())
            <li><strong>Google,</strong> when a team member emails you from {{ $name }} or you email them: the email is sent and received through their own Gmail (Google Workspace), as every email they send there. {{ $name }} uses what it receives from Gmail only to show those emails to the team, as Google's user data policy requires, never for advertising and never to train AI.</li>
        @endif
        <li><strong>The push service of a team member's browser</strong> (Google for Chrome, Microsoft for Edge, Mozilla for Firefox, Apple for Safari), when that team member has turned on desktop alerts: it carries each alert, such as the name of a new enquiry, to their computer. The alert is encrypted on our server, so that service cannot read it.</li>
        <li><strong>Nobody at the exchange rate service:</strong> when a sale is made in another currency, {{ $name }} reads that day's rate of the European Central Bank from the free Frankfurter service. Only the two currencies and the date are sent, nothing about you.</li>
        <li><strong>Authorities,</strong> when the law requires it.</li>
    </ul>

    <h2>6. How long we keep it</h2>
    <ul>
        <li><strong>Enquiries, their notes, Messenger and Instagram chats and sales, and a client's files and shared text:</strong> for as long as the business uses {{ $name }}, or until you or the business ask for them to be deleted.</li>
        <li><strong>An enquiry the business deletes:</strong> it waits 30 days in a bin, where the business can still bring it back, and is then deleted for good with its notes, follow-ups, chat and history. The record of a sale stays with the client.</li>
        <li><strong>A website chat of somebody who never gave an email address or a phone number:</strong> {{ (int) config('liquify.chat.anonymous_days', 14) }} days after the last message, together with what we noted about the visitor. A website chat of somebody who did becomes part of their enquiry (above).</li>
        <li><strong>The pages a browser read on a website:</strong> {{ (int) config('liquify.chat.page_view_days', 30) }} days after the browser was last there. Deleted with the chat when an enquiry is deleted for good.</li>
        <li><strong>Files sent in a website chat:</strong> {{ (int) config('liquify.chat.file_days', 180) }} days after they were sent, then they are deleted from the server. They are kept in a private place and opened only by the people who see that chat.</li>
        <li><strong>The raw copy of an incoming form, Facebook or Instagram event:</strong> 14 days after it has been handled, and never longer than 30 days.</li>
        <li><strong>Activity records:</strong> between 7 and 90 days in the live system, then in archive files for up to one year. The history shown on an enquiry stays with that enquiry.</li>
        <li><strong>Emails with the team:</strong> for as long as the enquiry or the client they belong to; they are deleted with an enquiry that is deleted for good, unless they belong to the client too.</li>
        <li><strong>The keys of a connected Gmail:</strong> until the team member disconnects it or their account is deleted.</li>
        <li><strong>Facebook access tokens:</strong> until Facebook is disconnected in {{ $name }}; they are removed at that moment.</li>
        <li><strong>A browser's address for desktop alerts:</strong> until desktop alerts are turned off there, the person signs out there, or the browser stops taking them; an alert the browser has not received within four hours is dropped by its push service.</li>
        <li><strong>A phone or tablet you signed in on:</strong> until an Admin removes it from the list or your account is deleted. Refused sign-ins are activity records (above).</li>
        <li><strong>Backups:</strong> made daily and removed automatically as they age. The oldest backup we keep can be up to two years old.</li>
    </ul>

    <h2>7. How we protect it</h2>
    <ul>
        <li>The connection to {{ $name }} is encrypted (https).</li>
        <li>Passwords are stored as one-way hashes; Facebook tokens, authenticator keys and email passwords are stored encrypted.</li>
        <li>Text a client shares for their work, such as a login, is stored encrypted, and a client's files are kept in private storage that only the team members working for that client can open.</li>
        <li>Administrators must sign in with a second step from an authenticator app.</li>
        <li>Each team member sees only what their role allows, and each business's data is kept apart from the others.</li>
        <li>Actions are recorded, so it can be checked who did what.</li>
    </ul>

    <h2>8. Your choices</h2>
    <p>You can ask us for a copy of the information we hold about you, to correct it, to stop using it or to delete it. Write to <a href="mailto:{{ $email }}">{{ $email }}</a>; we answer within 30 days. The steps for deletion are on <a href="{{ route('legal.data-deletion') }}">Delete your data</a>.</p>
    <p>If your enquiry went to a particular business, you can also ask that business directly: it decides how your enquiry is used, and we act on its instructions. Depending on where you live, you may also have the right to complain to your data protection authority.</p>

    <h2>9. Children</h2>
    <p>{{ $name }} is made for businesses. It is not meant for children, and we do not knowingly collect information from anyone under 16.</p>

    <h2>10. Changes to this policy</h2>
    <p>When this policy changes, the date at the top of this page changes with it.</p>

    <h2>11. Contact</h2>
    <p>{{ $name }}, <a href="mailto:{{ $email }}">{{ $email }}</a>.</p>
</x-layouts.legal>
