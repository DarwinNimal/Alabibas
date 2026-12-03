/* ALABIBAS live chat (customer popup) - messages are stored on the server (admin/chat_api.php).
   Pages load it with:  <script src="chat.js"></script>
   It loads chat-ui.js (message bar + photo/GIF/sticker display) by itself. */
(function () {
  if (/chat\.html$/i.test(location.pathname)) return;   // the full chat page has its own chat, so no popup there

  function start() {
  var API = "/admin/chat_api.php", ME = "/admin/auth_api.php", MEDIA = "/admin/chat_media.php", USER_KEY = "alabibasUser", OPEN_KEY = "alabibasChatOpen";

  var css = "#ab-chat-btn{margin:0;padding:0;position:fixed;right:20px;bottom:20px;z-index:50;width:58px;height:58px;border:0;border-radius:50%;background:#a36233;color:#fff;cursor:pointer;box-shadow:0 3px 8px rgba(0,0,0,.35);display:flex;align-items:center;justify-content:center}#ab-chat-btn:hover{background:#8a5630}#ab-chat-btn svg{width:28px;height:28px}" +
  "#ab-chat-badge{position:absolute;top:-4px;right:-4px;min-width:20px;height:20px;padding:0 5px;border-radius:10px;background:#b3261e;color:#fff;font-size:.68rem;font-weight:600;line-height:20px;text-align:center}[hidden]{display:none!important}" +
  "#ab-chat-panel{position:fixed;right:20px;bottom:90px;z-index:50;width:340px;max-width:calc(100vw - 24px);height:460px;max-height:calc(100vh - 110px);display:flex;flex-direction:column;background:#fff;border-radius:16px;overflow:hidden;box-shadow:0 4px 16px rgba(0,0,0,.35);font-family:'Poppins',Arial,sans-serif;color:#000}#ab-chat-panel *{box-sizing:border-box}" +
  ".ab-head{background:#b0b998;color:#fff;padding:12px 16px;display:flex;align-items:center;justify-content:space-between}.ab-head strong{display:block;font-size:.95rem;font-weight:600}.ab-head small{font-size:.7rem}.ab-title{display:flex;width:max-content;max-width:100%;align-items:center;gap:6px;color:#fff;text-decoration:none;font-size:.95rem;font-weight:600}.ab-title:hover{text-decoration:underline}.ab-title svg{width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:2.5;stroke-linecap:round;stroke-linejoin:round}" +
  ".ab-actions{display:flex;align-items:center;gap:4px}.ab-expand{color:#fff;display:inline-flex;padding:6px;border-radius:6px}.ab-expand:hover{background:rgba(255,255,255,.2)}.ab-expand svg{width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}" +
  ".ab-close{margin:0;padding:0;background:none;border:0;color:#fff;font-size:1.5rem;cursor:pointer;line-height:1}" +
  ".ab-msgs{flex:1;min-height:0;overflow-y:auto;padding:14px;background:#fbf8f1;display:flex;flex-direction:column;gap:8px}.ab-row{display:flex;flex:none;max-width:80%}.abui-wrap{flex:none}.ab-row.me{align-self:flex-end}.ab-row.them{align-self:flex-start}" +
  ".ab-bubble{padding:8px 13px;border-radius:14px;font-size:.82rem;line-height:1.45;white-space:pre-wrap;overflow-wrap:anywhere}.ab-row.me .ab-bubble{background:#a36233;color:#fff;border-bottom-right-radius:4px}.ab-row.them .ab-bubble{background:#f8f0de;border-bottom-left-radius:4px}" +
  ".ab-login{flex:1;text-align:center;padding:20px;font-size:.85rem;line-height:1.6;background:#fbf8f1;display:flex;flex-direction:column;justify-content:center;align-items:center;gap:14px}.ab-login a{margin:0;background:#a36233;color:#fff;border-radius:999px;padding:9px 26px;font-weight:600;text-decoration:none}" +
  "@media (max-width:480px){#ab-chat-panel{right:12px;bottom:84px}#ab-chat-btn{right:12px;bottom:14px}}";
  // shadow DOM: the page's own CSS (button, input, a, svg ...) can not change the popup
  var host = document.createElement("div"); host.id = "ab-chat-host";
  var root = host.attachShadow({ mode: "open" });
  var style = document.createElement("style");
  style.textContent = ":host{all:initial;font-family:'Poppins',Arial,sans-serif;color:#000}*{box-sizing:border-box}button{font:inherit}" + css;
  root.appendChild(style);

  function el(tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text) n.textContent = text; return n; }
  function api(url, body) {
    return fetch(url, body ? { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(body) } : {})
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; }); })
      .catch(function () { return { ok: false, j: {} }; });
  }

  var btn = el("button"); btn.id = "ab-chat-btn"; btn.type = "button"; btn.setAttribute("aria-label", "Open chat");
  btn.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/></svg>';
  var badge = el("span"); badge.id = "ab-chat-badge"; badge.hidden = true; btn.appendChild(badge);
  var panel = el("section"); panel.id = "ab-chat-panel"; panel.hidden = true;
  var head = el("div", "ab-head"), info = el("div");
  var title = el("a", "ab-title"); title.href = "chat.html"; title.title = "Open full chat room"; title.setAttribute("aria-label", "Chat with ALABIBAS - open full chat room");
  title.appendChild(document.createTextNode("Chat with ALABIBAS")); title.insertAdjacentHTML("beforeend", '<svg viewBox="0 0 24 24" aria-hidden="true"><polyline points="9 6 15 12 9 18"/></svg>');
  info.appendChild(title); info.appendChild(el("small", "", "Support hours: 8AM \u2013 5PM"));

  var actions = el("div", "ab-actions");
  var closeBtn = el("button", "ab-close", "\u00d7"); closeBtn.type = "button"; closeBtn.setAttribute("aria-label", "Close chat");
  actions.appendChild(closeBtn);
  head.appendChild(info); head.appendChild(actions);

  var body = el("div"); body.style.cssText = "display:flex;flex-direction:column;flex:1;min-height:0";
  panel.appendChild(head); panel.appendChild(body);
  root.appendChild(panel); root.appendChild(btn); document.body.appendChild(host);

  var bar = null, msgsEl = null, comp = null, mode = "", open = false, last = 0, unread = 0, seenKey = "alabibasChatSeen", seen = 0, hello = null;

  function scrollDown() { if (msgsEl) msgsEl.scrollTop = msgsEl.scrollHeight; }

  function buildLogin() {
    body.innerHTML = ""; msgsEl = comp = bar = null; mode = "login";
    var box = el("div", "ab-login");
    box.appendChild(el("p", "", "Please log in to chat with our team. It only takes a moment."));
    var a = el("a", "", "Login / Register"); a.href = "login.html?next=" + encodeURIComponent(location.pathname.split("/").pop() || "index.html");
    box.appendChild(a); body.appendChild(box);
  }
  function buildChat(user) {
    body.innerHTML = ""; mode = "chat"; last = 0; unread = 0;
    seenKey = "alabibasChatSeen:" + user.email; seen = +(localStorage.getItem(seenKey) || 0);
    msgsEl = el("div", "ab-msgs"); msgsEl.setAttribute("aria-live", "polite");
    hello = el("div", "ab-row them"); hello.appendChild(el("div", "ab-bubble", "Hi, " + (user.name || "there") + "! How can we help you today?")); msgsEl.appendChild(hello);
    comp = AbChatUI.createComposer({
      compact: true, mediaApi: MEDIA, maxLen: 500, root: root,
      onSend: function (t) {
        return api(API + "?action=send", { text: t }).then(function (r) {
          if (!r.ok) alert(r.j.error || "Message could not be sent.");
          poll();
        });
      }
    });
    bar = AbChatUI.createOrderBar({ api: API, root: root });   // pinned: latest order code + Track
    body.appendChild(bar.el); body.appendChild(msgsEl); body.appendChild(comp.el);
    bar.refresh();
  }
  function addMsg(m) {
    if (hello) { hello.remove(); hello = null; }
    var row = el("div", "ab-row " + (m.sender === "customer" ? "me" : "them"));
    var bubble = el("div", "ab-bubble");
    AbChatUI.fillBubble(bubble, m.text, MEDIA, scrollDown);   // safe: text, photo, GIF, sticker or like
    row.appendChild(bubble); msgsEl.appendChild(row);
  }
  function updateBadge() { badge.hidden = unread === 0; badge.textContent = unread > 9 ? "9+" : String(unread); }
  function markSeen() { seen = last; unread = 0; try { localStorage.setItem(seenKey, String(seen)); } catch (e) {} updateBadge(); }

  function checkMe() {
    return api(ME + "?action=me").then(function (r) {
      if (r.ok) { try { localStorage.setItem(USER_KEY, JSON.stringify({ name: r.j.name, email: r.j.email })); localStorage.setItem("alabibasCartOwner", String(r.j.email).toLowerCase()); } catch (e) {} if (mode !== "chat") buildChat(r.j); poll(); }
      else {
        try {
          // logged out (or session ended): the cart still belongs to the last account, so park it under that email and empty the cart
          var u = JSON.parse(localStorage.getItem(USER_KEY) || "null");
          var owner = localStorage.getItem("alabibasCartOwner") || (u && u.email && String(u.email).toLowerCase());
          var cart = localStorage.getItem("alabibasCart");
          var hadCart = !!(cart && cart !== "[]");
          if (owner && hadCart) localStorage.setItem("alabibasCart:" + owner, cart);
          if (owner) { localStorage.removeItem("alabibasCart"); localStorage.removeItem("alabibasCartOwner"); }
          localStorage.removeItem(USER_KEY);
          if (owner && hadCart && /cart\.html$/i.test(location.pathname)) location.reload();   // cart page already drew the old items
        } catch (e) {}
        if (mode !== "login") buildLogin();
      }
    });
  }
  function poll() {
    if (mode !== "chat") return;
    api(API + "?action=messages&after=" + last).then(function (r) {
      if (r.j && r.j.error === "Please log in to chat") return checkMe();
      if (!r.ok || !Array.isArray(r.j) || !r.j.length) return;
      r.j.forEach(function (m) { last = Math.max(last, +m.id); addMsg(m); if (m.sender === "admin" && +m.id > seen) unread++; });
      scrollDown();
      if (bar) bar.refresh();   // a new order message may have arrived
      open ? markSeen() : updateBadge();
    });
  }
  function setOpen(o) {
    open = o; panel.hidden = !o; btn.setAttribute("aria-label", o ? "Close chat" : "Open chat");
    try { sessionStorage.setItem(OPEN_KEY, o ? "1" : "0"); } catch (e) {}
    if (o) { if (mode === "chat") { markSeen(); scrollDown(); if (bar) bar.refresh(); } if (comp) comp.focus(); }
  }
  btn.addEventListener("click", function () { setOpen(!open); });
  closeBtn.addEventListener("click", function () { setOpen(false); btn.focus(); });
  document.addEventListener("keydown", function (e) { if (e.key === "Escape" && open) { setOpen(false); btn.focus(); } });

  checkMe().then(function () { var w = false; try { w = sessionStorage.getItem(OPEN_KEY) === "1"; } catch (e) {} setOpen(w); });
  setInterval(poll, 4000);
  }

  // load the shared chat tools first, then start the popup
  if (window.AbChatUI) start();
  else {
    var s = document.createElement("script");
    s.src = "chat-ui.js"; s.onload = start;
    document.head.appendChild(s);
  }
})();
