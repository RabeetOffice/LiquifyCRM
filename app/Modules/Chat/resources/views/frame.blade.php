<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>{{ $title }}</title>
<style>
@verbatim
*{box-sizing:border-box}
html,body{height:100%;margin:0}
/* Light and dark: the chat box takes the visitor's choice when the brand left it to them (theme-auto). */
body{--bg:#fff;--thread:#f5f5f7;--text:#1d1d1f;--muted:#6e6e73;--line:rgba(0,0,0,.08);--bubble:#fff;--field:#fff;--fieldline:#d2d2d7;--soft:#ececf0;
  font:15px/1.45 -apple-system,BlinkMacSystemFont,"SF Pro Text","Segoe UI",system-ui,Roboto,sans-serif;letter-spacing:-.01em;color:var(--text);background:var(--bg);display:flex;flex-direction:column;overflow:hidden;position:relative;-webkit-font-smoothing:antialiased}
body.theme-dark{--bg:#1c1c1e;--thread:#111113;--text:#f5f5f7;--muted:#98989d;--line:rgba(255,255,255,.1);--bubble:#2c2c2e;--field:#2c2c2e;--fieldline:#3a3a3c;--soft:#2c2c2e;color-scheme:dark}
@media (prefers-color-scheme:dark){body.theme-auto{--bg:#1c1c1e;--thread:#111113;--text:#f5f5f7;--muted:#98989d;--line:rgba(255,255,255,.1);--bubble:#2c2c2e;--field:#2c2c2e;--fieldline:#3a3a3c;--soft:#2c2c2e;color-scheme:dark}}
button,input,textarea{font:inherit;color:inherit;letter-spacing:inherit}
header{flex:none;display:flex;align-items:center;gap:12px;padding:14px 14px 14px 16px;background:var(--c);color:var(--on);z-index:2}
body.h-gradient header{background:linear-gradient(135deg,var(--c) 0%,color-mix(in srgb,var(--c) 62%,var(--a)) 100%)}
body.h-glass header{position:absolute;inset:0 0 auto;background:color-mix(in srgb,var(--bg) 70%,transparent);-webkit-backdrop-filter:saturate(180%) blur(20px);backdrop-filter:saturate(180%) blur(20px);color:var(--text);border-bottom:1px solid var(--line)}
body.h-glass main{padding-top:84px}
.av{position:relative;flex:none;width:38px;height:38px;border-radius:50%;display:grid;place-items:center;background:var(--a);color:var(--ona);font-weight:650;font-size:16px}
.av img{width:100%;height:100%;border-radius:50%;object-fit:contain;background:#fff;padding:5px}
.av img.face{object-fit:cover;padding:0}
.av i{position:absolute;right:-1px;bottom:-1px;width:11px;height:11px;border-radius:50%;background:#a1a1a6;box-shadow:0 0 0 2px var(--c)}
body.h-glass .av i{box-shadow:0 0 0 2px var(--bg)}
.av i.on{background:#30d158}
header .t{flex:1;min-width:0;font-weight:650;font-size:16px;letter-spacing:-.02em;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
header .s{display:block;font-weight:400;font-size:12px;letter-spacing:0;opacity:.78;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
header button{all:unset;cursor:pointer;display:grid;place-items:center;width:32px;height:32px;border-radius:50%;color:inherit;background:rgba(127,127,127,.18);transition:background .15s}
header button:hover{background:rgba(127,127,127,.3)}
header button:focus-visible,.send:focus-visible,.btn:focus-visible{outline:2px solid var(--a);outline-offset:2px}
main{flex:1;min-height:0;overflow-y:auto;padding:16px;display:flex;flex-direction:column;gap:6px;background:radial-gradient(120% 60% at 100% 0%,color-mix(in srgb,var(--a) 7%,transparent),transparent 60%),radial-gradient(100% 50% at 0% 100%,color-mix(in srgb,var(--c) 6%,transparent),transparent 60%),var(--thread);scroll-behavior:smooth}
header{position:relative}header::after{content:'';position:absolute;inset:0 0 auto;height:50%;background:linear-gradient(180deg,rgba(255,255,255,.1),transparent);pointer-events:none}body.h-glass header{position:absolute}
.row{display:flex;flex-direction:column;max-width:82%}
.row.visitor{align-self:flex-end;align-items:flex-end}
.row.team,.row.ai{align-self:flex-start}
.bubble{padding:9px 14px;border-radius:20px;white-space:pre-wrap;overflow-wrap:anywhere;word-break:break-word}
.visitor .bubble{background:var(--c);color:var(--on);border-bottom-right-radius:6px}
.team .bubble,.ai .bubble{background:var(--bubble);color:var(--text);border-bottom-left-radius:6px;box-shadow:0 1px 2px rgba(0,0,0,.05),0 0 0 1px var(--line)}
.visitor .bubble{box-shadow:0 4px 12px color-mix(in srgb,var(--c) 28%,transparent)}
.meta{font-size:11px;color:var(--muted);margin:3px 6px 4px}
.card{background:color-mix(in srgb,var(--bubble) 80%,transparent);-webkit-backdrop-filter:saturate(160%) blur(14px);backdrop-filter:saturate(160%) blur(14px);border:1px solid var(--line);border-radius:18px;padding:16px;display:flex;flex-direction:column;gap:10px;box-shadow:0 8px 24px rgba(0,0,0,.06)}
.card h2{margin:0;font-size:15px;letter-spacing:-.02em}
.card p{margin:0;font-size:13px;color:var(--muted)}
label{display:flex;flex-direction:column;gap:4px;font-size:12px;font-weight:600;color:var(--muted)}
input[type=text],input[type=email],input[type=tel],textarea{width:100%;border:1px solid transparent;border-radius:12px;padding:10px 12px;background:var(--soft);color:var(--text);outline:none;transition:border-color .15s,box-shadow .15s}
input:focus,textarea:focus{border-color:var(--a);box-shadow:0 0 0 4px color-mix(in srgb,var(--a) 20%,transparent)}
.hp{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden}
.actions{display:flex;gap:8px}
.btn{all:unset;cursor:pointer;text-align:center;padding:11px 16px;border-radius:12px;font-weight:600;font-size:14px;background:linear-gradient(180deg,rgba(255,255,255,.18),rgba(255,255,255,0)),var(--a);color:var(--ona);box-shadow:0 6px 16px color-mix(in srgb,var(--a) 30%,transparent),inset 0 1px 0 rgba(255,255,255,.25);transition:filter .15s,transform .1s}
.btn:hover{filter:brightness(1.06)}.btn:active{transform:scale(.98)}
.btn.ghost{background:transparent;color:var(--muted)}
.btn:disabled{opacity:.55;cursor:default}
.err{color:#ff453a;font-size:12px;margin:0}
.consent{font-size:11px;color:var(--muted);text-align:center;margin:4px 12px 0}
form.composer{flex:none;display:flex;align-items:flex-end;gap:6px;padding:10px 10px 12px;border-top:1px solid var(--line);background:var(--bg)}
form.composer textarea{resize:none;max-height:120px;min-height:40px;line-height:1.35;border-radius:20px;padding:9px 14px;background:var(--soft);border-color:transparent}
form.composer textarea:focus{background:var(--field);border-color:var(--a)}
.attach{all:unset;cursor:pointer;flex:none;display:grid;place-items:center;width:40px;height:40px;border-radius:50%;color:var(--muted)}
.attach:hover{background:var(--soft);color:var(--text)}
.attach:focus-visible{outline:2px solid var(--a);outline-offset:2px}
.pic{display:block;max-width:220px;margin-bottom:4px;border-radius:16px;overflow:hidden;border:1px solid var(--line);background:var(--bubble)}
.pic img{display:block;width:100%;height:auto;max-height:240px;object-fit:cover}
.doc{display:flex;gap:8px;align-items:center;max-width:240px;margin-bottom:4px;padding:10px 12px;border-radius:16px;border:1px solid var(--line);background:var(--bubble);color:inherit;text-decoration:none;font-size:13px}
.doc span{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.doc small{margin-left:auto;color:var(--muted);white-space:nowrap}
.visitor .doc,.visitor .pic{border-color:transparent}
.send{all:unset;cursor:pointer;flex:none;display:grid;place-items:center;width:40px;height:40px;border-radius:50%;background:var(--a);color:var(--ona);transition:transform .12s,opacity .15s}
.send:active{transform:scale(.92)}
.send:disabled{opacity:.45;cursor:default}
/* typing dots */
.typing{display:flex;gap:4px;align-items:center;padding:13px 14px}
.typing span{width:7px;height:7px;border-radius:50%;background:var(--muted);animation:dot 1.2s infinite ease-in-out}
.typing span:nth-child(2){animation-delay:.15s}.typing span:nth-child(3){animation-delay:.3s}
@keyframes dot{0%,80%,100%{opacity:.3;transform:translateY(0)}40%{opacity:1;transform:translateY(-3px)}}
.rate{display:flex;gap:4px}.rate button{width:30px;height:30px;background:rgba(127,127,127,.16);transition:background .15s,transform .15s}.rate button:active{transform:scale(.9)}.rate .down svg{transform:scale(-1,-1)}.rate button[aria-pressed=true]{background:rgba(255,255,255,.92);color:var(--a)}body.h-glass .rate button[aria-pressed=true]{background:var(--a);color:var(--ona)}
/* a voice call: the bar under the header while it rings and while they talk */
.callbar{position:absolute;left:10px;right:10px;top:74px;z-index:3;display:flex;align-items:center;gap:8px;padding:10px 10px 10px 14px;border-radius:18px;background:var(--bubble);color:var(--text);border:1px solid var(--line);box-shadow:0 12px 32px rgba(0,0,0,.18)}
.callbar .who{flex:1;min-width:0;font-weight:650;font-size:14px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.callbar .who small{display:block;font-weight:400;font-size:12px;color:var(--muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.callbar button{all:unset;cursor:pointer;flex:none;display:grid;place-items:center;width:38px;height:38px;border-radius:50%;background:var(--soft);color:var(--text);transition:transform .12s}
.callbar button:active{transform:scale(.92)}
.callbar button:focus-visible{outline:2px solid var(--a);outline-offset:2px}
.callbar .mute[aria-pressed=true]{background:var(--text);color:var(--bg)}
.callbar .hang{background:#ff3b30;color:#fff}
.callbar .hang svg{transform:rotate(135deg)}
.row .btn{margin:2px 0 4px;align-self:flex-start}
.hidden{display:none!important}
@media (prefers-reduced-motion:no-preference){.row,.card{animation:in .28s cubic-bezier(.2,.8,.2,1)}@keyframes in{from{opacity:0;transform:translateY(6px) scale(.98)}}}
@endverbatim
</style>
</head>
<body class="theme-{{ $design['theme'] }} h-{{ $design['header'] }}" style="--c: {{ $design['color'] }}; --on: {{ $design['on'] }}; --a: {{ $design['accent'] }}; --ona: {{ $design['on_accent'] }}" data-key="{{ $key }}" data-origin="{{ $origin }}" data-api="{{ $api }}" data-sound="{{ $design['sound'] ? '1' : '0' }}">
<header>
    <div class="av" aria-hidden="true">@if ($logo)<img src="{{ $logo }}" alt="">@else{{ mb_strtoupper(mb_substr($title, 0, 1)) }}@endif<i id="dot"></i></div>
    <div class="t"><span id="title">{{ $title }}</span><span class="s" id="sub" data-reply="{{ $design['reply_time'] }}"></span></div>
    <div class="rate hidden" id="rate" role="group" aria-label="Rate this chat"><button type="button" id="rate-up" aria-label="Good chat" aria-pressed="false"><svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6.633 10.25c.806 0 1.533-.446 2.031-1.08a9.041 9.041 0 0 1 2.861-2.4c.723-.384 1.35-.956 1.653-1.715a4.498 4.498 0 0 0 .322-1.672V2.75a.75.75 0 0 1 .75-.75 2.25 2.25 0 0 1 2.25 2.25c0 1.152-.26 2.243-.723 3.218-.266.558.107 1.282.725 1.282m0 0h3.126c1.026 0 1.945.694 2.054 1.715.045.422.068.85.068 1.285a11.95 11.95 0 0 1-2.649 7.521c-.388.482-.987.729-1.605.729H13.48c-.483 0-.964-.078-1.423-.23l-3.114-1.04a4.501 4.501 0 0 0-1.423-.23H5.904m10.598-9.75H14.25M5.904 18.5c.083.205.173.405.27.602.197.4-.078.898-.523.898h-.908c-.889 0-1.713-.518-1.972-1.368a12 12 0 0 1-.521-3.507c0-1.553.295-3.036.831-4.398C3.387 9.953 4.167 9.5 5 9.5h1.053c.472 0 .745.556.5.96a8.958 8.958 0 0 0-1.302 4.665c0 1.194.232 2.333.654 3.375Z"/></svg></button><button type="button" id="rate-down" aria-label="Bad chat" aria-pressed="false" class="down"><svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6.633 10.25c.806 0 1.533-.446 2.031-1.08a9.041 9.041 0 0 1 2.861-2.4c.723-.384 1.35-.956 1.653-1.715a4.498 4.498 0 0 0 .322-1.672V2.75a.75.75 0 0 1 .75-.75 2.25 2.25 0 0 1 2.25 2.25c0 1.152-.26 2.243-.723 3.218-.266.558.107 1.282.725 1.282m0 0h3.126c1.026 0 1.945.694 2.054 1.715.045.422.068.85.068 1.285a11.95 11.95 0 0 1-2.649 7.521c-.388.482-.987.729-1.605.729H13.48c-.483 0-.964-.078-1.423-.23l-3.114-1.04a4.501 4.501 0 0 0-1.423-.23H5.904m10.598-9.75H14.25M5.904 18.5c.083.205.173.405.27.602.197.4-.078.898-.523.898h-.908c-.889 0-1.713-.518-1.972-1.368a12 12 0 0 1-.521-3.507c0-1.553.295-3.036.831-4.398C3.387 9.953 4.167 9.5 5 9.5h1.053c.472 0 .745.556.5.96a8.958 8.958 0 0 0-1.302 4.665c0 1.194.232 2.333.654 3.375Z"/></svg></button></div>
    <button type="button" id="callbtn" class="hidden" aria-label="Start a voice call" title="Voice call"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 0 0 2.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 0 1-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 0 0-1.091-.852H4.5A2.25 2.25 0 0 0 2.25 4.5v2.25Z"/></svg></button>
    <button type="button" id="close" aria-label="Close chat"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
</header>
<div class="callbar hidden" id="callbar" role="status" aria-live="polite">
    <div class="who"><span id="callwho">Calling…</span><small id="callsub"></small></div>
    <button type="button" class="mute" id="callmute" aria-label="Mute your microphone" aria-pressed="false" title="Mute"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 18.75a6 6 0 0 0 6-6v-1.5m-6 7.5a6 6 0 0 1-6-6v-1.5m6 7.5v3.75m-3.75 0h7.5M12 15.75a3 3 0 0 1-3-3V4.5a3 3 0 1 1 6 0v8.25a3 3 0 0 1-3 3Z"/></svg></button>
    <button type="button" class="hang" id="callhang" aria-label="Hang up" title="Hang up"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 0 0 2.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 0 1-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 0 0-1.091-.852H4.5A2.25 2.25 0 0 0 2.25 4.5v2.25Z"/></svg></button>
</div>
<audio id="callaudio" autoplay playsinline class="hidden"></audio>
<main id="thread" aria-live="polite" aria-label="Conversation"></main>
<form class="composer hidden" id="composer" autocomplete="off">
    <button class="attach hidden" id="attach" type="button" aria-label="Attach a file" title="Attach a file"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18.375 12.739l-7.693 7.693a4.5 4.5 0 0 1-6.364-6.364l10.94-10.94A3 3 0 1 1 19.5 7.372L8.552 18.32m.009-.01-.01.01m5.699-9.941-7.81 7.81a1.5 1.5 0 0 0 2.112 2.13"/></svg></button>
    <input type="file" id="file" class="hidden" tabindex="-1" aria-hidden="true">
    <textarea id="box" rows="1" maxlength="2000" placeholder="Write a message…" aria-label="Your message"></textarea>
    <button class="send" id="send" type="submit" aria-label="Send"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 12L3.27 3.13a.75.75 0 0 1 1.03-.9l16.5 8.25a.75.75 0 0 1 0 1.34L4.3 19.77a.75.75 0 0 1-1.03-.9L6 12zm0 0h7.5"/></svg></button>
</form>
<script>
@verbatim
(function () {
    'use strict';

    var body = document.body;
    var KEY = body.getAttribute('data-key');
    var ORIGIN = body.getAttribute('data-origin');
    var API = body.getAttribute('data-api') || '/chat/api';
    // Through liquify-chat.php the address is "…/liquify-chat.php?p=api", so "/messages?after=3" becomes "…?p=api/messages&after=3".
    function api(path) {
        if (API.indexOf('?') < 0) { return API + path; }
        var cut = path.indexOf('?');
        return API + (cut < 0 ? path : path.slice(0, cut) + '&' + path.slice(cut + 1));
    }
    var STORE = 'lq_v_' + KEY;
    var $ = function (id) { return document.getElementById(id); };
    var thread = $('thread'), composer = $('composer'), box = $('box'), sendButton = $('send');
    var attachButton = $('attach'), fileInput = $('file');

    var creds = null, config = null, visitor = null;
    var seen = {}, lastId = 0, open = false, unread = 0, page = null, timer = null, failures = 0;
    var started = false, detailsShown = false, detailsDismissed = false, tooltip = null;
    var typingRow = null, lastTyped = 0, closedShown = false, loaded = false;
    var rating = null;
    // The team's ticks: their newest message here, and up to which one the CRM was told it arrived and was seen.
    var lastTeam = 0, toldHas = 0, toldSeen = 0;
    // Seen means shown: the chat is open and its tab is the one in front.
    function seenNow() { return loaded && open && !document.hidden ? lastTeam : 0; }

    // Thumbs up or down for the chat, once the team has answered (and when the brand allows it).
    function showRating() { if (config && config.rating) { $('rate').classList.remove('hidden'); } }
    function paintRating() {
        $('rate-up').setAttribute('aria-pressed', rating === 'up' ? 'true' : 'false');
        $('rate-down').setAttribute('aria-pressed', rating === 'down' ? 'true' : 'false');
    }
    function rate(value) {
        var before = rating;
        rating = value; paintRating();
        call('POST', '/rate', { rating: value }).then(function (r) {
            if (r.status !== 200) { rating = before; paintRating(); return; }
            addNote(value === 'up' ? 'Thank you! Glad we could help.' : 'Thank you. We will do better.');
        }).catch(function () { rating = before; paintRating(); });
    }
    var rt = { source: null, ok: false, refresh: null };

    function load() { try { return JSON.parse(localStorage.getItem(STORE) || 'null'); } catch (e) { return null; } }
    function save(value) { try { localStorage.setItem(STORE, JSON.stringify(value)); } catch (e) {} }
    function tell(message) { message.lqChat = true; try { parent.postMessage(message, ORIGIN); } catch (e) {} }

    function headers() {
        var h = { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Chat-Key': KEY };
        if (creds) { h['X-Chat-Token'] = creds.token; h['X-Chat-Sig'] = creds.sig; }
        return h;
    }

    function call(method, path, data) {
        return fetch(api(path), { method: method, headers: headers(), body: data ? JSON.stringify(data) : undefined, credentials: 'omit' })
            .then(function (response) {
                return response.json().catch(function () { return {}; }).then(function (json) { return { status: response.status, json: json }; });
            });
    }

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) { node.className = className; }
        if (text !== undefined) { node.textContent = text; }
        return node;
    }

    function clock(iso) {
        var d = new Date(iso);
        return isNaN(d) ? '' : d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    }

    function scroll() { thread.scrollTop = thread.scrollHeight; }

    function addMessage(m) {
        if (seen[m.id]) { return; }
        seen[m.id] = true;
        lastId = Math.max(lastId, m.id);

        var row = el('div', 'row ' + m.from);
        // Files: a picture in place, anything else as a card to download. The links are signed by the CRM.
        (m.files || []).forEach(function (f) {
            var url;

            try { url = new URL(f.url, location.href); } catch (e) { return; }
            if (url.origin !== location.origin) { return; }

            var link = el('a', f.image ? 'pic' : 'doc');
            link.href = url.href; link.target = '_blank'; link.rel = 'noopener noreferrer';

            if (f.image) {
                var img = el('img'); img.src = url.href; img.alt = f.name; img.decoding = 'async';
                img.onload = scroll;
                link.appendChild(img);
            } else {
                link.appendChild(el('span', '', f.name));
                link.appendChild(el('small', '', f.size));
            }

            row.appendChild(link);
        });

        if (m.body) { row.appendChild(el('div', 'bubble', m.body)); }
        // The team invited the visitor to talk: a button that starts the call (the visitor calls, never the team).
        if (m.ask === 'call' && m.from === 'team' && callPossible()) {
            var go = el('button', 'btn', 'Start voice call'); go.type = 'button'; go.onclick = startCall;
            row.appendChild(go);
        }
        row.appendChild(el('div', 'meta', (m.from === 'team' && m.name ? m.name + ' · ' : m.from === 'ai' ? 'Virtual assistant · ' : '') + clock(m.at)));
        row.setAttribute('data-id', m.id);
        thread.insertBefore(row, tooltip && tooltip.parentNode === thread ? tooltip : (typingRow && typingRow.parentNode === thread ? typingRow : null));
        scroll();

        if (m.from !== 'visitor') {
            lastTeam = Math.max(lastTeam, m.id);
            if (m.from === 'team') { showRating(); }
            if (m.ask === 'details' && visitor && !visitor.has_details) { setTimeout(function () { detailsCard(true); }, 0); }
            if (loaded && (!open || document.hidden)) { chime(); }
            if (!open) { unread += 1; tell({ type: 'unread', count: unread }); if (loaded) { announce(m); } }
        } else if (!started) {
            started = true; tell({ type: 'started' });
        }

        if (open) { markSeen(); }
    }

    // The website's launcher is told what the team wrote while the chat is closed: it opens the chat for the first
    // message of a visit and shows the later ones as small cards above its button.
    function announce(m) {
        var text = m.body || ((m.files || []).length ? 'Sent you a file' : '');

        if (text) { tell({ type: 'message', text: String(text).slice(0, 300), from: m.from === 'team' && m.name ? m.name : (config ? config.title : '') }); }
    }

    // The last message this browser showed with the chat open, so a page loaded later knows what is still unread.
    function seenMark() { try { var v = localStorage.getItem(STORE + '_seen'); return v === null ? null : (parseInt(v, 10) || 0); } catch (e) { return null; } }
    function markSeen() { try { localStorage.setItem(STORE + '_seen', String(lastId)); } catch (e) {} }

    // A soft two-note sound for an answer while the box is closed or the tab is behind another (made here, no file).
    var audio = null;
    function chime() {
        if (body.getAttribute('data-sound') !== '1') { return; }
        try {
            audio = audio || new (window.AudioContext || window.webkitAudioContext)();
            [[880, 0], [1320, 0.12]].forEach(function (note) {
                var o = audio.createOscillator(), g = audio.createGain(), t = audio.currentTime + note[1];
                o.type = 'sine'; o.frequency.value = note[0];
                g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(0.12, t + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, t + 0.35);
                o.connect(g); g.connect(audio.destination); o.start(t); o.stop(t + 0.4);
            });
        } catch (e) {}
    }

    function clearTooltip() { if (tooltip && tooltip.parentNode) { tooltip.parentNode.removeChild(tooltip); } tooltip = null; }

    // The team is typing: three dots at the end of the thread while it lasts.
    function setTyping(on) {
        if (on && !typingRow) {
            typingRow = el('div', 'row team');
            var bubble = el('div', 'bubble typing');
            bubble.appendChild(el('span')); bubble.appendChild(el('span')); bubble.appendChild(el('span'));
            bubble.setAttribute('aria-label', 'The team is typing');
            typingRow.appendChild(bubble);
            thread.appendChild(typingRow);
            scroll();
        } else if (!on && typingRow) {
            if (typingRow.parentNode) { typingRow.parentNode.removeChild(typingRow); }
            typingRow = null;
        }
    }

    // The team closed the chat: said once; writing again opens it.
    function setClosed(closed) {
        if (closed && !closedShown) { closedShown = true; addNote('The team closed this chat. Write again if you need anything else.'); }
        if (!closed) { closedShown = false; }
    }

    // Nobody of the team is here: a form instead of a chat that would wait.
    function offlineCard() {
        var form = el('form', 'card');
        form.appendChild(el('h2', '', 'We are away right now'));
        form.appendChild(el('p', '', config.offline));
        form.appendChild(field('Name', 'text', 'name', 'Your name', false));
        form.appendChild(field('Email', 'email', 'email', 'you@example.com', false));
        form.appendChild(field('Phone number', 'tel', 'phone', '+44 …', false));
        var label = el('label', '', 'Your message');
        var ta = el('textarea'); ta.name = 'message'; ta.rows = 3; ta.maxLength = 2000; ta.required = true;
        label.appendChild(ta); form.appendChild(label);
        form.appendChild(honeypot());
        var go = el('button', 'btn', 'Send message'); go.type = 'submit'; form.appendChild(go);

        form.onsubmit = function (event) {
            event.preventDefault();
            var data = readForm(form);

            if (!String(data.email || '').trim() && !String(data.phone || '').trim()) { showErrors(form, { email: 'Add an email address or a phone number, so we can reach you.' }); return; }

            go.disabled = true;
            call('POST', '/details', data).then(function (r) {
                go.disabled = false;
                if (r.status === 422 && r.json.errors) { showErrors(form, r.json.errors); return; }
                if (r.status >= 400) { showErrors(form, { message: 'Something went wrong. Please try again.' }); return; }
                visitor.has_details = true;
                form.parentNode && form.parentNode.removeChild(form);
                if (r.json.message) { addMessage(r.json.message); }
                addNote('Thank you. We will reply as soon as we are back.');
                composer.classList.remove('hidden');
            }).catch(function () { go.disabled = false; showErrors(form, { message: 'No connection. Please try again.' }); });
        };

        thread.appendChild(form);
    }

    // ---- the forms ------------------------------------------------------------------------------------------
    function field(labelText, type, name, placeholder, required) {
        var label = el('label', '', labelText);
        var input = el('input');
        input.type = type; input.name = name; input.placeholder = placeholder || ''; input.autocomplete = name === 'name' ? 'name' : name === 'email' ? 'email' : 'tel';
        if (required) { input.required = true; }
        label.appendChild(input);
        return label;
    }

    function honeypot() {
        var wrap = el('div', 'hp'); wrap.setAttribute('aria-hidden', 'true');
        var input = el('input'); input.type = 'text'; input.name = 'website'; input.tabIndex = -1; input.autocomplete = 'off';
        wrap.appendChild(input);
        return wrap;
    }

    function readForm(form) {
        var data = { page: page ? page.url : null };
        Array.prototype.forEach.call(form.elements, function (input) { if (input.name) { data[input.name] = input.value; } });
        return data;
    }

    function showErrors(form, errors) {
        Array.prototype.forEach.call(form.querySelectorAll('.err'), function (node) { node.parentNode.removeChild(node); });
        Object.keys(errors || {}).forEach(function (name) {
            var input = form.elements[name];
            var message = el('p', 'err', errors[name]);
            (input && input.parentNode && input.parentNode.tagName === 'LABEL' ? input.parentNode : form).appendChild(message);
        });
    }

    // The details asked for before a chat. It never stands in the way (user decision, 16 Nov 2026): the message box is
    // there as well, and a visitor who simply writes is not asked again by the chat box; the team can ask in the chat.
    var prechatForm = null;

    function dropPrechat() {
        if (!prechatForm) { return; }
        if (prechatForm.parentNode) { prechatForm.parentNode.removeChild(prechatForm); }
        prechatForm = null; detailsShown = true;
    }

    function prechatCard() {
        var form = el('form', 'card');
        prechatForm = form;
        form.appendChild(el('h2', '', 'Before we start'));
        form.appendChild(el('p', '', 'Tell us who you are, so we can follow up if we get cut off. Or just write your message below.'));
        var f = config.prechat.fields;

        if (f.name) { form.appendChild(field('Name', 'text', 'name', 'Your name', true)); }
        if (f.email) { form.appendChild(field('Email', 'email', 'email', 'you@example.com', !f.phone)); }
        if (f.phone) { form.appendChild(field('Phone number', 'tel', 'phone', '+44 …', !f.email)); }

        if (f.message) {
            var label = el('label', '', config.prechat.labels.message);
            var ta = el('textarea'); ta.name = 'message'; ta.rows = 3; ta.maxLength = 2000; ta.required = true;
            label.appendChild(ta); form.appendChild(label);
        }

        form.appendChild(honeypot());
        var go = el('button', 'btn', 'Start chat'); go.type = 'submit'; form.appendChild(go);
        form.appendChild(el('p', 'consent', config.consent));

        form.onsubmit = function (event) {
            event.preventDefault();
            go.disabled = true;
            call('POST', '/details', readForm(form)).then(function (r) {
                go.disabled = false;
                if (r.status === 422 && r.json.errors) { showErrors(form, r.json.errors); return; }
                if (r.status >= 400) { showErrors(form, { name: 'Something went wrong. Please try again.' }); return; }
                if (form.parentNode) { form.parentNode.removeChild(form); }
                prechatForm = null;
                visitor.has_details = visitor.has_details || !!r.json.lead || !!(form.elements.email && form.elements.email.value) || !!(form.elements.phone && form.elements.phone.value);
                if (r.json.message) { addMessage(r.json.message); }
                composer.classList.remove('hidden'); box.focus();
            }).catch(function () { showErrors(form, { name: 'No connection. Please try again.' }); go.disabled = false; });
        };

        thread.appendChild(form);
    }

    var detailsForm = null;

    // Under the title: whether somebody is here, and how soon they usually answer.
    // The header: the person looking after the chat (photo, name, title) once somebody has it, else the chat box's own
    // title and mark; under it whether somebody is here.
    var agent = null, online = false, firstTitle = null, firstAvatar = null;

    function paintHeader() {
        var title = $('title'), sub = $('sub'), av = document.querySelector('header .av'), dot = $('dot');
        if (firstTitle === null) { firstTitle = title.textContent; firstAvatar = Array.prototype.slice.call(av.childNodes).filter(function (n) { return n !== dot; }); }

        title.textContent = agent ? agent.name : (config && config.title) || firstTitle;
        sub.textContent = !online ? 'Away right now. Leave a message.' : (agent && agent.title ? agent.title + ' · Online' : (sub.getAttribute('data-reply') || 'Online now'));
        dot.className = online ? 'on' : '';

        Array.prototype.slice.call(av.childNodes).forEach(function (n) { if (n !== dot) { av.removeChild(n); } });
        if (agent && agent.photo) {
            var img = el('img'); img.src = agent.photo; img.alt = ''; img.className = 'face'; av.insertBefore(img, dot);
        } else if (agent) {
            av.insertBefore(document.createTextNode(agent.name.charAt(0).toUpperCase()), dot);
        } else {
            firstAvatar.forEach(function (n) { av.insertBefore(n, dot); });
        }
    }

    function setOnline(value) {
        online = !!value;
        if (config) { config.online = online; }
        paintHeader();
        paintCallButton();
    }

    // A new person, or the same one again (then the photo is not sent twice).
    function setAgent(card) {
        if (!card) { if (agent) { agent = null; paintHeader(); } return; }
        if (agent && agent.id === card.id) { if (card.photo) { agent.photo = card.photo; } agent.name = card.name; agent.title = card.title; paintHeader(); return; }
        agent = card; paintHeader();
    }

    // The details form; the team asking for it (force) shows it again even after "Not now", at the end of the chat.
    function detailsCard(force) {
        if (!visitor || visitor.has_details) { return; }
        if (force && detailsForm && detailsForm.parentNode) { thread.appendChild(detailsForm); scroll(); return; }
        if (!force && (detailsShown || detailsDismissed)) { return; }
        detailsShown = true;

        var form = el('form', 'card');
        detailsForm = form;
        form.appendChild(el('h2', '', 'Want a reply by email or phone?'));
        form.appendChild(el('p', '', 'Leave your details and we can reach you if you close this page.'));
        form.appendChild(field('Name', 'text', 'name', 'Your name', false));
        form.appendChild(field('Email', 'email', 'email', 'you@example.com', false));
        form.appendChild(field('Phone number', 'tel', 'phone', '+44 …', false));
        form.appendChild(honeypot());
        var actions = el('div', 'actions');
        var go = el('button', 'btn', 'Send'); go.type = 'submit';
        var skip = el('button', 'btn ghost', 'Not now'); skip.type = 'button';
        actions.appendChild(go); actions.appendChild(skip); form.appendChild(actions);

        skip.onclick = function () { detailsDismissed = true; form.parentNode && form.parentNode.removeChild(form); };
        form.onsubmit = function (event) {
            event.preventDefault();
            var data = readForm(form);

            if (!String(data.email || '').trim() && !String(data.phone || '').trim()) {
                showErrors(form, { email: 'Add an email address or a phone number.' });
                return;
            }

            go.disabled = true;
            call('POST', '/details', data).then(function (r) {
                go.disabled = false;
                if (r.status === 422 && r.json.errors) { showErrors(form, r.json.errors); return; }
                if (r.status >= 400) { showErrors(form, { email: 'Something went wrong. Please try again.' }); return; }
                visitor.has_details = true;
                form.parentNode && form.parentNode.removeChild(form);
                addNote('Thank you. We have your details.');
            }).catch(function () { go.disabled = false; showErrors(form, { email: 'No connection. Please try again.' }); });
        };

        thread.appendChild(form);
        scroll();
    }

    function addNote(text) { var note = el('p', 'consent', text); thread.appendChild(note); scroll(); }

    function suggestCard(suggest) {
        clearTooltip();
        var value = suggest.email || suggest.phone;
        var card = el('div', 'card');
        card.appendChild(el('h2', '', 'Is ' + value + ' the best way to reach you?'));
        card.appendChild(el('p', '', 'We will use it only to answer you.'));
        var actions = el('div', 'actions');
        var yes = el('button', 'btn', 'Yes'); yes.type = 'button';
        var no = el('button', 'btn ghost', 'No'); no.type = 'button';
        actions.appendChild(yes); actions.appendChild(no); card.appendChild(actions);
        no.onclick = clearTooltip;
        yes.onclick = function () {
            yes.disabled = true;
            call('POST', '/details', { email: suggest.email || '', phone: suggest.phone || '', page: page ? page.url : null }).then(function (r) {
                clearTooltip();
                if (r.status < 300) { visitor.has_details = true; addNote('Thank you. We have your ' + (suggest.email ? 'email address' : 'number') + '.'); }
            }).catch(function () { yes.disabled = false; });
        };
        tooltip = card;
        thread.appendChild(card);
        scroll();
    }

    // ---- sending and polling --------------------------------------------------------------------------------
    // A file from the paperclip: checked here for size and kind (the CRM checks again), then sent as it is.
    function upload(file) {
        var limit = config.files.max_mb * 1048576;
        var kinds = config.files.accept.split(',');
        var dot = file.name.lastIndexOf('.');
        var extension = dot >= 0 ? file.name.slice(dot).toLowerCase() : '';

        if (kinds.indexOf(extension) < 0) { addNote('This kind of file is not accepted. You can send pictures, PDF, Word documents and text files.'); return; }
        if (file.size > limit) { addNote('That file is too big. The most we take is ' + config.files.max_mb + ' MB.'); return; }
        if (file.size === 0) { addNote('That file is empty.'); return; }

        var data = new FormData();
        data.append('file', file);

        var h = headers();
        delete h['Content-Type'];

        var pending = el('p', 'consent', 'Sending ' + file.name + '…');
        thread.appendChild(pending); scroll();
        attachButton.disabled = true;

        return fetch(api('/upload'), { method: 'POST', headers: h, body: data, credentials: 'omit' })
            .then(function (response) { return response.json().catch(function () { return {}; }).then(function (json) { return { status: response.status, json: json }; }); })
            .then(function (r) {
                attachButton.disabled = false;
                if (pending.parentNode) { pending.parentNode.removeChild(pending); }
                if (r.status === 422 || r.status === 429 || r.status === 413) { addNote(r.json.error || (r.json.errors && r.json.errors.file ? r.json.errors.file[0] : 'The file was not sent. Please try again.')); return; }
                if (r.status >= 400) { addNote('The file was not sent. Please try again.'); return; }
                addMessage(r.json.message);
                dropPrechat();
                if (!visitor.has_details) { detailsCard(); }
            })
            .catch(function () { attachButton.disabled = false; if (pending.parentNode) { pending.parentNode.removeChild(pending); } addNote('No connection. Please try again.'); });
    }

    function send(text) {
        sendButton.disabled = true;
        return call('POST', '/messages', { body: text }).then(function (r) {
            sendButton.disabled = false;
            if (r.status === 422 || r.status === 429) { addNote(r.json.error || 'Slow down a little, please.'); return false; }
            if (r.status >= 400) { addNote('The message was not sent. Please try again.'); return false; }
            box.value = ''; resize();
            addMessage(r.json.message);
            dropPrechat();
            if (r.json.suggest) { suggestCard(r.json.suggest); }
            else if (!visitor.has_details) { detailsCard(); }
            return true;
        }).catch(function () { sendButton.disabled = false; addNote('No connection. Please try again.'); return false; });
    }

    function resize() { box.style.height = 'auto'; box.style.height = Math.min(box.scrollHeight, 120) + 'px'; }

    function poll() {
        clearTimeout(timer);
        if (!creds) { return; }

        var has = lastId, shown = seenNow();
        call('GET', '/messages?after=' + has + (shown ? '&seen=' + shown : '') + (agent ? '&agent=' + agent.id : '')).then(function (r) {
            if (r.status === 200) { failures = 0; toldHas = Math.max(toldHas, has); toldSeen = Math.max(toldSeen, shown); (r.json.messages || []).forEach(addMessage); setTyping(!!r.json.agent_typing); setClosed(!!r.json.closed); if (typeof r.json.online === 'boolean') { setOnline(r.json.online); } if ('agent' in r.json) { setAgent(r.json.agent); } }
            else if (r.status === 401 || r.status === 404) { return; }
            else { failures += 1; }
            schedule();
        }).catch(function () { failures += 1; schedule(); });
    }

    function schedule() {
        clearTimeout(timer);
        // While the instant channel is open, asking is only a safety net: the news comes by itself.
        var base = rt.ok ? 30000 : (open && !document.hidden ? 3000 : 20000);
        // A message of the team arrived or was just seen: say so now, the team is waiting for the tick.
        if (!failures && (lastTeam > toldHas || seenNow() > toldSeen)) { base = 400; }
        timer = setTimeout(poll, Math.min(60000, base * (1 + failures)));
    }

    // Instant delivery (Ably, when the CRM has it switched on): a tiny "something changed" signal arrives on the
    // visitor's own channel and the chat box asks for what is new at once. Anything that goes wrong closes the
    // channel and the ordinary asking every few seconds carries on.
    function closeRealtime() {
        clearTimeout(rt.refresh);
        if (rt.source) { rt.source.close(); }
        rt.source = null;
        rt.ok = false;
    }

    function connectRealtime() {
        if (!config || !config.realtime || typeof EventSource === 'undefined' || !creds) { return; }

        call('POST', '/realtime', {}).then(function (r) {
            if (r.status !== 200 || !r.json.enabled) { return; }

            closeRealtime();

            var source = new EventSource(r.json.url);
            rt.source = source;
            source.onopen = function () { rt.ok = true; schedule(); };
            source.addEventListener('message', function () { poll(); });
            source.onerror = function () {
                rt.ok = false;
                schedule();

                // The connection is gone for good (an expired token, Ably away): try again later with a new address.
                if (source.readyState === 2) {
                    closeRealtime();
                    rt.refresh = setTimeout(connectRealtime, 20000);
                }
            };

            clearTimeout(rt.refresh);
            rt.refresh = setTimeout(connectRealtime, Math.max(60, r.json.refresh_in || 2700) * 1000);
        }).catch(function () {});
    }

    // ---- a voice call ---------------------------------------------------------------------------------------
    // The visitor presses the phone button: the browser asks for the microphone, makes its description of the call and
    // sends it; the CRM rings. When somebody answers, their description comes back and the two browsers talk to each
    // other directly (or through the relay the CRM names). The sound never passes through the CRM and is not recorded.
    var callBtn = $('callbtn'), callBar = $('callbar'), callWho = $('callwho'), callSub = $('callsub'), callAudio = $('callaudio');
    var phone = null, ringTimer = null;

    // A website can forbid the microphone for all its pages (a Permissions-Policy header with "microphone=()"): the
    // browser then refuses without asking, so the phone button is not offered there.
    function micAllowed() {
        try {
            var policy = document.permissionsPolicy || document.featurePolicy;
            return !policy || !policy.allowsFeature || policy.allowsFeature('microphone');
        } catch (e) { return true; }
    }
    function callPossible() { return !!(config && config.call && window.RTCPeerConnection && navigator.mediaDevices && navigator.mediaDevices.getUserMedia && micAllowed()); }
    function paintCallButton() { callBtn.classList.toggle('hidden', !(callPossible() && online && !phone)); }
    function callSay(title, sub) { callWho.textContent = title; callSub.textContent = sub || ''; }
    function mmss(seconds) { return Math.floor(seconds / 60) + ':' + ('0' + (seconds % 60)).slice(-2); }

    // The tone a caller hears while it rings on the other side (made here, no file).
    function ringBack(on) {
        clearInterval(ringTimer); ringTimer = null;
        if (!on) { return; }
        var tone = function () {
            try {
                audio = audio || new (window.AudioContext || window.webkitAudioContext)();
                var o = audio.createOscillator(), g = audio.createGain(), t = audio.currentTime;
                o.type = 'sine'; o.frequency.value = 425;
                g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(0.05, t + 0.05); g.gain.setValueAtTime(0.05, t + 0.9); g.gain.exponentialRampToValueAtTime(0.0001, t + 1);
                o.connect(g); g.connect(audio.destination); o.start(t); o.stop(t + 1.05);
            } catch (e) {}
        };
        tone(); ringTimer = setInterval(tone, 3000);
    }

    // The browser has found the ways it can be reached (or three seconds have passed): its description is complete.
    function gathered(pc) {
        return new Promise(function (resolve) {
            if (pc.iceGatheringState === 'complete') { resolve(); return; }
            var done = false, finish = function () { if (!done) { done = true; resolve(); } };
            pc.addEventListener('icegatheringstatechange', function () { if (pc.iceGatheringState === 'complete') { finish(); } });
            setTimeout(finish, 3000);
        });
    }

    function stopCall(note) {
        var mine = phone; phone = null;
        ringBack(false);
        if (mine) {
            clearTimeout(mine.poll); clearInterval(mine.tick);
            if (mine.stream) { mine.stream.getTracks().forEach(function (track) { track.stop(); }); }
            if (mine.pc) { try { mine.pc.close(); } catch (e) {} }
        }
        callAudio.srcObject = null;
        callBar.classList.add('hidden');
        paintCallButton();
        if (note) { addNote(note); }
    }

    function hangUp() {
        var mine = phone;
        if (!mine) { return; }
        if (mine.id) { call('POST', '/call/' + mine.id + '/end', {}).catch(function () {}); }
        stopCall(mine.since ? 'Call ended · ' + mmss(Math.round((Date.now() - mine.since) / 1000)) : 'Call cancelled.');
    }

    function watchCall(mine) {
        if (phone !== mine) { return; }
        call('GET', '/call/' + mine.id).then(function (r) {
            if (phone !== mine) { return; }
            if (r.status === 404 || r.status === 401) { stopCall('The call ended.'); return; }

            if (r.status === 200) {
                if (r.json.name) { mine.name = r.json.name; }

                if (r.json.status === 'active' && r.json.answer && !mine.answered) {
                    mine.answered = true; ringBack(false);
                    callSay(mine.name ? mine.name + ' answered' : 'Answered', 'Connecting…');
                    mine.pc.setRemoteDescription({ type: 'answer', sdp: r.json.answer }).catch(function () {
                        if (phone !== mine) { return; }
                        call('POST', '/call/' + mine.id + '/end', {}).catch(function () {});
                        stopCall('The call could not connect. Please try again, or write to us here.');
                    });
                }
                else if (r.json.status === 'missed') { stopCall('Nobody could take your call just now. Write to us here and we will get back to you.'); return; }
                else if (r.json.status === 'failed') { stopCall('The call could not connect. Please try again, or write to us here.'); return; }
                else if (r.json.status === 'ended') { stopCall('Call ended' + (r.json.seconds ? ' · ' + mmss(r.json.seconds) : '') + '.'); return; }
            }

            mine.poll = setTimeout(function () { watchCall(mine); }, mine.answered ? 3000 : 1000);
        }).catch(function () { if (phone === mine) { mine.poll = setTimeout(function () { watchCall(mine); }, 3000); } });
    }

    function startCall() {
        if (phone || !callPossible()) { return; }
        if (!online) { addNote('Nobody is here to take a call right now. Please leave us a message.'); return; }

        var mine = phone = { id: null, pc: null, stream: null, poll: null, tick: null, since: null, answered: false, name: null };
        var gone = function () { return phone !== mine; };
        var stop = function (say) { var error = new Error(say); error.say = say; return error; };

        $('callmute').setAttribute('aria-pressed', 'false');
        callBar.classList.remove('hidden');
        callSay('Starting the call…', 'Allow the microphone when your browser asks.');
        paintCallButton();

        navigator.mediaDevices.getUserMedia({ audio: true }).then(function (stream) {
            if (gone()) { stream.getTracks().forEach(function (track) { track.stop(); }); throw stop(''); }
            mine.stream = stream;
            return call('POST', '/call/ice', {});
        }).then(function (r) {
            if (gone()) { throw stop(''); }
            if (r.status !== 200) { throw stop(r.json.error || 'Calls are not available right now.'); }

            var pc = mine.pc = new RTCPeerConnection({ iceServers: r.json.iceServers || [] });
            mine.stream.getTracks().forEach(function (track) { pc.addTrack(track, mine.stream); });
            pc.ontrack = function (event) {
                callAudio.srcObject = event.streams[0] || new MediaStream([event.track]);
                var playing = callAudio.play();
                if (playing && playing.catch) { playing.catch(function () {}); }
            };
            pc.onconnectionstatechange = function () {
                if (gone()) { return; }

                if (pc.connectionState === 'connected' && !mine.since) {
                    mine.since = Date.now(); ringBack(false);
                    var paint = function () { callSay(mine.name ? 'Talking to ' + mine.name : 'On a call', mmss(Math.round((Date.now() - mine.since) / 1000))); };
                    paint(); mine.tick = setInterval(paint, 1000);
                }

                if (pc.connectionState === 'failed') {
                    if (mine.id) { call('POST', '/call/' + mine.id + '/end', {}).catch(function () {}); }
                    stopCall(mine.since ? 'The call was cut off.' : 'The call could not connect. Please try again, or write to us here.');
                }
            };

            return pc.createOffer().then(function (offer) { return pc.setLocalDescription(offer); }).then(function () { return gathered(pc); });
        }).then(function () {
            if (gone()) { throw stop(''); }
            return call('POST', '/call', { sdp: mine.pc.localDescription.sdp });
        }).then(function (r) {
            // Hung up while the call was being sent: it must not go on ringing.
            if (gone()) { if (r.status === 200 && r.json.id) { call('POST', '/call/' + r.json.id + '/end', {}).catch(function () {}); } throw stop(''); }
            if (r.status !== 200) { throw stop(r.json.error || (r.status === 429 ? 'Please wait a moment before calling again.' : 'The call could not start. Please try again.')); }

            mine.id = r.json.id;
            callSay('Calling…', 'Waiting for somebody to answer.');
            ringBack(true);
            watchCall(mine);
        }).catch(function (error) {
            if (gone()) { return; }
            var name = error && error.name;
            stopCall(error && error.say ? error.say
                : (name === 'NotAllowedError' || name === 'SecurityError') ? 'To call us, allow the microphone for this website and try again.'
                : (name === 'NotFoundError' || name === 'NotReadableError') ? 'No microphone was found on this device.'
                : 'The call could not start. Please try again.');
        });
    }

    callBtn.onclick = startCall;
    $('callhang').onclick = hangUp;
    $('callmute').onclick = function () {
        if (!phone || !phone.stream) { return; }
        var muted = this.getAttribute('aria-pressed') !== 'true';
        phone.stream.getAudioTracks().forEach(function (track) { track.enabled = !muted; });
        this.setAttribute('aria-pressed', muted ? 'true' : 'false');
    };
    // The page is closed in the middle of a call: tell the CRM on the way out, so the other side is not left waiting.
    window.addEventListener('pagehide', function () {
        if (phone && phone.id) { try { fetch(api('/call/' + phone.id + '/end'), { method: 'POST', headers: headers(), body: '{}', credentials: 'omit', keepalive: true }); } catch (e) {} }
    });

    // ---- start ----------------------------------------------------------------------------------------------
    function begin() {
        creds = load();
        call('POST', '/init', { vid: page && page.vid ? page.vid : null }).then(function (r) {
            if (r.status === 404 || r.status === 403) { thread.appendChild(el('div', 'card', 'The chat is not available right now.')); return; }
            if (r.status !== 200) { thread.appendChild(el('div', 'card', 'The chat could not start. Please try again later.')); return; }

            creds = { token: r.json.token, sig: r.json.sig }; save(creds);
            config = r.json.config; visitor = r.json.visitor;
            $('title').textContent = config.title;
            setOnline(!!config.online);

            if (config.files) {
                fileInput.accept = config.files.accept;
                attachButton.classList.remove('hidden');
            }

            var messages = r.json.messages || [];

            if (!messages.length) {
                var welcome = el('div', 'row team'); welcome.appendChild(el('div', 'bubble', config.welcome));
                thread.appendChild(welcome);
            }

            rating = r.json.rating || null; paintRating();
            setAgent(r.json.agent || null);
            messages.forEach(function (m) { addMessage(m); });
            loaded = true;

            // What the team wrote since this browser last had the chat open (on another page, say) is still unread.
            var before = seenMark();
            var fresh = open || before === null ? [] : messages.filter(function (m) { return m.from !== 'visitor' && m.id > before; });

            unread = fresh.length; tell({ type: 'unread', count: unread });
            if (fresh.length) { announce(fresh[fresh.length - 1]); } else if (open || before === null) { markSeen(); }
            setClosed(!!r.json.closed);

            if (!messages.length && !config.online && !visitor.has_details) { offlineCard(); }
            else if (!messages.length && config.prechat.enabled && !visitor.has_details) { prechatCard(); composer.classList.remove('hidden'); }
            else {
                composer.classList.remove('hidden');
                if (!messages.length) { thread.appendChild(el('p', 'consent', config.consent)); }
                else if (!visitor.has_details) { detailsCard(); }
            }

            schedule();
            connectRealtime();
        }).catch(function () { thread.appendChild(el('div', 'card', 'No connection. Please try again later.')); });
    }

    composer.onsubmit = function (event) { event.preventDefault(); clearTimeout(peekTimer); peekTimer = null; var text = box.value.trim(); if (text) { send(text); } };
    // "Typing…" for the team. With the sneak peek (config.peek) the words in the box go too, at most once a second and
    // once more after the last key, so the team reads what is being written; without it, a bare note every 3 seconds.
    var peekTimer = null;
    function tellTyping() {
        peekTimer = null;
        var text = box.value.trim();
        if (!started) { return; }
        // The box is empty again: the team's dots (and the words) go at once.
        if (text === '') { if (lastTyped > 0) { lastTyped = 0; call('POST', '/typing', { stop: true }).catch(function () {}); } return; }
        lastTyped = Date.now();
        call('POST', '/typing', config && config.peek ? { text: text.slice(0, 1000) } : {}).catch(function () {});
    }
    box.addEventListener('input', function () {
        resize();
        if (!started) { return; }
        var peek = !!(config && config.peek), gap = peek ? 1000 : 3000, since = Date.now() - lastTyped;
        if (box.value.trim() === '' || since >= gap) { clearTimeout(peekTimer); tellTyping(); }
        else if (peek && !peekTimer) { peekTimer = setTimeout(tellTyping, gap - since); }
    });
    box.addEventListener('keydown', function (event) { if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) { event.preventDefault(); composer.requestSubmit(); } });
    attachButton.onclick = function () { fileInput.click(); };
    fileInput.onchange = function () { var file = fileInput.files && fileInput.files[0]; fileInput.value = ''; if (file && config && config.files) { upload(file); } };
    $('close').onclick = function () { tell({ type: 'close' }); };
    $('rate-up').onclick = function () { rate('up'); };
    $('rate-down').onclick = function () { rate('down'); };
    document.addEventListener('visibilitychange', schedule);

    window.addEventListener('message', function (event) {
        if (event.source !== parent || event.origin !== ORIGIN || !event.data || event.data.lqChat !== true) { return; }

        if (event.data.type === 'page') { page = { vid: event.data.vid, url: event.data.url, title: event.data.title, referrer: event.data.referrer }; if (waiting) { waiting(); } }
        if (event.data.type === 'visible') {
            open = !!event.data.open;
            if (open) { unread = 0; if (loaded) { markSeen(); } scroll(); if (!composer.classList.contains('hidden')) { box.focus(); } }
            schedule();
        }
    });

    // The website's launcher tells this box which browser it is (its "vid"), so a chat the team started with an invitation is found.
    // The chat opens without it after a moment, as it did before.
    var waiting = function () { waiting = null; clearTimeout(waitTimer); begin(); };
    var waitTimer = setTimeout(function () { if (waiting) { waiting(); } }, 700);
    tell({ type: 'ready' });
})();
@endverbatim
</script>
</body>
</html>
