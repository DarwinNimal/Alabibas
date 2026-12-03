/* ALABIBAS chat tools, shared by the chat popup (chat.js), the full chat page (chat.html)
   and the admin chat (admin/index.php).
   - AbChatUI.createComposer(...)  the message bar: + / photo / sticker / GIF / text + emoji / like
   - AbChatUI.fillBubble(...)      shows a message (text, photo, GIF, sticker or like) inside a bubble
   - AbChatUI.preview(text)        short text for conversation lists ("Photo", "GIF", ...)

   Special messages are stored as plain text codes, so the database and admin/api.php need no changes:
     [[img:12]]   [[gif:https://media.giphy.com/...]]   [[sticker:😍]]   [[like]] */
(function () {
  if (window.AbChatUI) return;

  var STICKERS = ["😀","😂","🥰","😍","😎","🤩","😭","😡","🥳","😴","🤔","🙏","👏","🔥","💯","❤️","✨","🎉","👍","👌","🙌","🛍️","👕","👖"];
  var EMOJIS = ["😀","😃","😄","😁","😆","😅","😂","🤣","😊","😇","🙂","😉","😍","🥰","😘","😋","😎","🤩","🥳","😏","😢","😭","😤","😡","🤔","🙄","😴","🤗","👍","👎","👏","🙌","🙏","💪","👌","✌️","❤️","💖","💔","🔥","✨","🎉","💯","👕","👖","🛍️"];

  var ICON = {
    plus:  '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 8v8M8 12h8"/></svg>',
    image: '<svg viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>',
    sticker: '<svg viewBox="0 0 24 24"><path d="M4 4h16v10l-6 6H4z"/><path d="M14 20v-6h6"/><path d="M9 9h.01M15 9h.01"/></svg>',
    gif:   '<span class="abui-gif-t">GIF</span>',
    smile: '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M8 14s1.5 2 4 2 4-2 4-2"/><path d="M9 9h.01M15 9h.01"/></svg>',
    like:  '<svg viewBox="0 0 24 24"><path d="M14 9V5a3 3 0 0 0-3-3l-4 9v11h11.3a2 2 0 0 0 2-1.7l1.4-9a2 2 0 0 0-2-2.3zM7 22H4a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2h3"/></svg>',
    send:  '<svg viewBox="0 0 24 24"><path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4 20-7z"/></svg>'
  };

  var css = [
    ".abui-wrap{position:relative;background:#fff;font-family:'Poppins',Arial,sans-serif;color:#000}",
    ".abui-wrap *{box-sizing:border-box}",
    ".abui-wrap button,.abui-wrap input{margin:0}",
    ".abui-wrap .abui-search{margin-bottom:8px}",
    ".abui-bar{display:flex;align-items:center;gap:4px;padding:8px 10px;border-top:1px solid #eee6d3}",
    ".abui-ic{flex:none;width:34px;height:34px;border:0;border-radius:50%;background:none;color:#a36233;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;padding:0;font:inherit}",
    ".abui-ic:hover{background:#f4efe2}",
    ".abui-ic svg{width:22px;height:22px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}",
    ".abui-ic.like svg{fill:currentColor}",
    ".abui-gif-t{font-size:.6rem;font-weight:700;border:2px solid currentColor;border-radius:6px;padding:2px 3px;line-height:1}",
    ".abui-tools{display:flex;align-items:center;gap:2px}.abui-tools[hidden]{display:none}",
    ".abui-field{position:relative;flex:1;min-width:0}",
    ".abui-input{width:100%;height:38px;border:0;border-radius:999px;background:#f3efe4;padding:0 40px 0 14px;font:inherit;font-size:.85rem;outline:none;color:#000}",
    ".abui-input:focus{box-shadow:0 0 0 2px #a36233}",
    ".abui-emo{position:absolute;right:2px;top:2px}",
    ".abui-pop{position:absolute;left:8px;right:8px;bottom:100%;margin-bottom:4px;background:#fff;border:1px solid #ddd;border-radius:12px;box-shadow:0 4px 14px rgba(0,0,0,.2);padding:8px;max-height:240px;overflow:auto;z-index:5}",
    ".abui-pop[hidden]{display:none}",
    ".abui-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(40px,1fr));gap:4px}",
    ".abui-grid button{border:0;background:none;font-size:1.5rem;cursor:pointer;border-radius:8px;padding:4px;line-height:1}",
    ".abui-grid button:hover{background:#f4efe2}",
    ".abui-grid.stk{grid-template-columns:repeat(auto-fill,minmax(56px,1fr))}.abui-grid.stk button{font-size:2.2rem}",
    ".abui-gifs{display:grid;grid-template-columns:repeat(2,1fr);gap:6px}",
    ".abui-gifs button{border:0;padding:0;background:#f3efe4;border-radius:8px;overflow:hidden;cursor:pointer;min-height:70px}",
    ".abui-gifs img{width:100%;height:100%;object-fit:cover;display:block}",
    ".abui-search{width:100%;height:34px;border:1px solid #ccc;border-radius:999px;padding:0 12px;font:inherit;font-size:.8rem;margin-bottom:8px;outline:none}",
    ".abui-note{font-size:.78rem;color:#666;padding:8px;text-align:center}",
    ".abui-plain{background:none!important;padding:0!important;color:inherit!important;box-shadow:none!important}",
    ".abui-img{display:block;max-width:220px;max-height:260px;width:auto;height:auto;border-radius:14px;cursor:zoom-in}",
    ".abui-big{display:block;font-size:3.2rem;line-height:1.1}",
    ".abui-lb{position:fixed;inset:0;z-index:3000;background:rgba(0,0,0,.8);display:flex;align-items:center;justify-content:center;padding:20px;cursor:zoom-out}",
    ".abui-lb img{max-width:92vw;max-height:92vh;border-radius:8px}",
    ".abui-oc{display:flex;flex-direction:column;gap:6px;align-items:flex-start;white-space:normal}",
    ".abui-oc-t{font-weight:600}",
    ".abui-oc-code{font-weight:700;font-size:1.05rem;letter-spacing:1px;background:#fff;color:#000;padding:4px 10px;border-radius:8px;user-select:all}",
    ".abui-oc-items{font-size:.8rem}",
    ".abui-oc-note{font-size:.72rem;opacity:.85}",
    ".abui-oc-btn{display:inline-block;margin:0;background:#2c3320;color:#fff!important;border:1px solid #2c3320;border-radius:999px;padding:5px 14px;font:inherit;font-size:.75rem;font-weight:600;text-decoration:none;cursor:pointer;line-height:1.3}",
    ".abui-oc-btn.alt{background:#fff;color:#2c3320!important}",
    ".abui-ob{flex:none;display:flex;align-items:center;gap:6px;padding:8px 12px;background:#f8f0de;border-bottom:1px solid #eee6d3;font-family:'Poppins',Arial,sans-serif;color:#000;font-size:.78rem}",
    ".abui-ob[hidden]{display:none}",
    ".abui-ob *{box-sizing:border-box}",
    ".abui-ob-l{flex:1;min-width:0;display:flex;flex-direction:column}",
    ".abui-ob-l small{font-size:.65rem;color:#666}",
    ".abui-ob-l .abui-ob-items{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#000;font-size:.72rem}",
    ".abui-ob-l b{letter-spacing:.5px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}"
  ].join("");
  var styleEl = document.createElement("style"); styleEl.textContent = css; document.head.appendChild(styleEl);   // also used by the photo viewer
  var styledRoots = [];
  function styleRoot(root) {   // the chat popup lives in a shadow root and needs its own copy
    if (!root || styledRoots.indexOf(root) > -1) return;
    styledRoots.push(root);
    var s = document.createElement("style"); s.textContent = css; root.appendChild(s);
  }

  function el(tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text) n.textContent = text; return n; }
  function iconBtn(cls, html, label) {
    var b = el("button", "abui-ic " + cls); b.type = "button"; b.innerHTML = html;
    b.setAttribute("aria-label", label); b.title = label; return b;
  }

  // ---------- showing messages ----------
  var TOKEN = /^\[\[(img|gif|sticker|like|order)(?::([\s\S]*))?\]\]$/;

  function okGif(u) {
    try { var x = new URL(u); return x.protocol === "https:" && /(^|\.)giphy\.com$/.test(x.hostname); }
    catch (e) { return false; }
  }

  function lightbox(src) {
    var o = el("div", "abui-lb"), im = el("img"); im.src = src; im.alt = "";
    o.appendChild(im);
    function close() { o.remove(); document.removeEventListener("keydown", onKey); }
    function onKey(e) { if (e.key === "Escape") close(); }
    o.addEventListener("click", close); document.addEventListener("keydown", onKey);
    document.body.appendChild(o);
  }

  function picture(src, onLoad, isGif) {
    var im = el("img", "abui-img"); im.alt = isGif ? "GIF" : "Photo"; im.loading = "lazy";
    if (isGif) im.referrerPolicy = "no-referrer";
    im.addEventListener("load", function () { if (onLoad) onLoad(); });
    im.addEventListener("error", function () { im.replaceWith(document.createTextNode(isGif ? "[GIF unavailable]" : "[Photo unavailable]")); });
    im.addEventListener("click", function () { lightbox(src); });
    im.src = src;
    return im;
  }

  function trackLink(code, token) { return "/orderstatus.html?order=" + encodeURIComponent(code) + "&t=" + encodeURIComponent(token); }

  // [[order:ALB-XXXXXXXX|token]] -> a small card with the tracking code and a Track button (returns false if the code looks wrong)
  function orderCard(bubble, val) {
    var p = /^(ALB-[A-F0-9]{8})\|([a-f0-9]{16})(?:\|([A-Za-z0-9%._~-]*))?$/.exec(val);
    if (!p) return false;
    var box = el("div", "abui-oc");
    box.appendChild(el("div", "abui-oc-t", "\uD83D\uDCE6 Your order is confirmed!"));
    box.appendChild(el("div", "abui-oc-code", p[1]));
    if (p[3]) { var items = ""; try { items = decodeURIComponent(p[3]); } catch (e) {} if (items) box.appendChild(el("div", "abui-oc-items", "Items: " + items)); }
    box.appendChild(el("div", "abui-oc-note", "This is your tracking code. You can always find it again here in the chat."));
    var a = el("a", "abui-oc-btn", "Track my order"); a.href = trackLink(p[1], p[2]); a.target = "_blank"; a.rel = "noopener";
    box.appendChild(a); bubble.appendChild(box);
    return true;
  }

  // pinned bar at the top of the chat: latest order code + Copy + Track. options: api (chat_api url), root (shadow root, popup only)
  function createOrderBar(o) {
    styleRoot(o.root);
    var box = el("div", "abui-ob"); box.hidden = true;
    var left = el("div", "abui-ob-l"), code = el("b"), items = el("small", "abui-ob-items"), step = el("small");
    left.appendChild(el("small", "", "Your latest order")); left.appendChild(code); left.appendChild(items); left.appendChild(step);
    var copy = el("button", "abui-oc-btn alt", "Copy"); copy.type = "button";
    var track = el("a", "abui-oc-btn", "Track"); track.target = "_blank"; track.rel = "noopener";
    copy.addEventListener("click", function () {
      var t = code.textContent;
      function done() { copy.textContent = "Copied"; setTimeout(function () { copy.textContent = "Copy"; }, 1500); }
      try { navigator.clipboard.writeText(t).then(done, function () {}); } catch (e) {}
    });
    box.appendChild(left); box.appendChild(copy); box.appendChild(track);
    function refresh() {
      fetch(o.api + "?action=latest_order", { credentials: "same-origin" })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (j) {
          if (!j || !j.id || !/^ALB-[A-F0-9]{8}$/.test(j.id) || !/^[a-f0-9]{16}$/.test(j.token || "")) { box.hidden = true; return; }
          code.textContent = j.id; step.textContent = j.step || ""; items.textContent = j.items || ""; items.title = j.items || ""; items.hidden = !j.items;
          track.href = trackLink(j.id, j.token); box.hidden = false;
        }).catch(function () {});
    }
    return { el: box, refresh: refresh };
  }

  // everything is added with textContent / element properties: nothing is read as HTML
  function fillBubble(bubble, text, mediaApi, onLoad) {
    bubble.textContent = ""; bubble.classList.remove("abui-plain");
    var m = TOKEN.exec(String(text == null ? "" : text).trim());
    if (!m) { bubble.textContent = text; return; }
    var type = m[1], val = m[2] || "";

    if (type === "like" || type === "sticker") {
      bubble.classList.add("abui-plain");
      bubble.appendChild(el("span", "abui-big", type === "like" ? "\uD83D\uDC4D" : val.slice(0, 10)));
    } else if (type === "img" && /^\d{1,10}$/.test(val)) {
      bubble.classList.add("abui-plain");
      bubble.appendChild(picture(mediaApi + "?action=img&id=" + val, onLoad, false));
    } else if (type === "order" && orderCard(bubble, val)) {
      /* card drawn */
    } else if (type === "gif" && okGif(val)) {
      bubble.classList.add("abui-plain");
      bubble.appendChild(picture(val, onLoad, true));
    } else {
      bubble.textContent = text;
    }
  }

  function preview(text) {
    var m = TOKEN.exec(String(text == null ? "" : text).trim());
    if (!m) return text;
    return { img: "\uD83D\uDCF7 Photo", gif: "GIF", sticker: "Sticker", like: "\uD83D\uDC4D", order: "\uD83D\uDCE6 Order tracking code" }[m[1]];
  }

  // ---------- the message bar ----------
  /* options:
       onSend(text)  -> called with the text or special code to send (may return a Promise)
       mediaApi      -> e.g. "/admin/chat_media.php"
       cid()         -> (admin only) id of the customer whose chat is open
       compact       -> true for the small popup: the photo/sticker/GIF buttons hide behind "+"
       placeholder, maxLen */
  function createComposer(o) {
    var maxLen = o.maxLen || 500, sending = false, popName = "", gifLoaded = false, gifTimer = null;

    styleRoot(o.root);
    var wrap = el("div", "abui-wrap");
    var bar = el("div", "abui-bar");

    var plus = iconBtn("", ICON.plus, "More");
    var tools = el("div", "abui-tools");
    var imgBtn = iconBtn("", ICON.image, "Send a photo");
    var stkBtn = iconBtn("", ICON.sticker, "Send a sticker");
    var gifBtn = iconBtn("", ICON.gif, "Send a GIF");
    tools.appendChild(imgBtn); tools.appendChild(stkBtn); tools.appendChild(gifBtn);
    tools.hidden = !!o.compact;

    var field = el("div", "abui-field");
    var input = el("input", "abui-input"); input.type = "text"; input.maxLength = maxLen;
    input.placeholder = o.placeholder || "Type your message..."; input.autocomplete = "off";
    input.setAttribute("aria-label", "Your message");
    var emoBtn = iconBtn("abui-emo", ICON.smile, "Emoji");
    field.appendChild(input); field.appendChild(emoBtn);

    var sendBtn = iconBtn("like", ICON.like, "Send a like");

    var file = el("input"); file.type = "file"; file.accept = "image/jpeg,image/png,image/gif,image/webp"; file.hidden = true;

    bar.appendChild(plus); bar.appendChild(tools); bar.appendChild(field); bar.appendChild(sendBtn); bar.appendChild(file);

    // pop-up panels (emoji / stickers / GIFs)
    var pops = { emoji: el("div", "abui-pop"), sticker: el("div", "abui-pop"), gif: el("div", "abui-pop") };
    Object.keys(pops).forEach(function (k) { pops[k].hidden = true; wrap.appendChild(pops[k]); });

    var emoGrid = el("div", "abui-grid");
    EMOJIS.forEach(function (e) {
      var b = el("button", "", e); b.type = "button";
      b.addEventListener("click", function () {
        var s = input.selectionStart == null ? input.value.length : input.selectionStart;
        var t = input.selectionEnd == null ? s : input.selectionEnd;
        input.value = (input.value.slice(0, s) + e + input.value.slice(t)).slice(0, maxLen);
        input.focus(); updateSend();
      });
      emoGrid.appendChild(b);
    });
    pops.emoji.appendChild(emoGrid);

    var stkGrid = el("div", "abui-grid stk");
    STICKERS.forEach(function (e) {
      var b = el("button", "", e); b.type = "button";
      b.addEventListener("click", function () { setPop(""); sendToken("[[sticker:" + e + "]]"); });
      stkGrid.appendChild(b);
    });
    pops.sticker.appendChild(stkGrid);

    var search = el("input", "abui-search"); search.type = "search"; search.placeholder = "Search GIFs";
    var gifBox = el("div");
    pops.gif.appendChild(search); pops.gif.appendChild(gifBox);

    function note(t) { gifBox.textContent = ""; gifBox.appendChild(el("p", "abui-note", t)); }

    function loadGifs(q) {
      note("Loading...");
      fetch(o.mediaApi + "?action=gifs&q=" + encodeURIComponent(q || ""))
        .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; }); })
        .then(function (r) {
          if (!r.ok || !Array.isArray(r.j)) return note((r.j && r.j.error) || "GIFs are not available right now.");
          if (!r.j.length) return note("No GIFs found.");
          gifBox.textContent = "";
          var grid = el("div", "abui-gifs");
          r.j.forEach(function (g) {
            var b = el("button"); b.type = "button";
            var im = el("img"); im.src = g.preview; im.alt = "GIF"; im.loading = "lazy"; im.referrerPolicy = "no-referrer";
            b.appendChild(im);
            b.addEventListener("click", function () { setPop(""); sendToken("[[gif:" + g.url + "]]"); });
            grid.appendChild(b);
          });
          gifBox.appendChild(grid);
        })
        .catch(function () { note("GIFs are not available right now."); });
    }

    search.addEventListener("input", function () {
      clearTimeout(gifTimer);
      gifTimer = setTimeout(function () { loadGifs(search.value.trim()); }, 400);
    });

    function setPop(name) {
      popName = name;
      Object.keys(pops).forEach(function (k) { pops[k].hidden = k !== name; });
      if (name === "gif") { if (!gifLoaded) { gifLoaded = true; loadGifs(""); } search.focus(); }
    }

    emoBtn.addEventListener("click", function () { setPop(popName === "emoji" ? "" : "emoji"); });
    stkBtn.addEventListener("click", function () { setPop(popName === "sticker" ? "" : "sticker"); });
    gifBtn.addEventListener("click", function () { setPop(popName === "gif" ? "" : "gif"); });
    plus.addEventListener("click", function () { tools.hidden = !tools.hidden; if (tools.hidden) setPop(""); });
    document.addEventListener("click", function (e) { if (popName && e.composedPath().indexOf(wrap) < 0) setPop(""); });

    // ---- sending ----
    function sendToken(t) {
      if (sending) return;
      sending = true;
      var done = function () { sending = false; };
      var p;
      try { p = o.onSend(t); } catch (e) { done(); return; }
      Promise.resolve(p).then(done, done);
    }

    function updateSend() {
      var has = !!input.value.trim();
      sendBtn.innerHTML = has ? ICON.send : ICON.like;
      sendBtn.classList.toggle("like", !has);
      sendBtn.setAttribute("aria-label", has ? "Send message" : "Send a like");
      sendBtn.title = has ? "Send" : "Send a like";
    }

    function doSend() {
      var text = input.value.trim().slice(0, maxLen);
      if (!text) { sendToken("[[like]]"); return; }
      input.value = ""; updateSend();
      sendToken(text);
    }

    input.addEventListener("input", updateSend);
    input.addEventListener("keydown", function (e) { if (e.key === "Enter") { e.preventDefault(); doSend(); } });
    sendBtn.addEventListener("click", doSend);

    // ---- photos ----
    function shrink(f) {
      return new Promise(function (resolve, reject) {
        if (f.type === "image/gif") return resolve(f);   // keep animated GIFs as they are
        var url = URL.createObjectURL(f), im = new Image();
        im.onload = function () {
          var s = Math.min(1, 1280 / Math.max(im.width, im.height));
          var c = document.createElement("canvas");
          c.width = Math.max(1, Math.round(im.width * s)); c.height = Math.max(1, Math.round(im.height * s));
          var x = c.getContext("2d"); x.fillStyle = "#fff"; x.fillRect(0, 0, c.width, c.height);
          x.drawImage(im, 0, 0, c.width, c.height);
          URL.revokeObjectURL(url);
          c.toBlob(function (b) { b ? resolve(b) : reject(); }, "image/jpeg", 0.82);
        };
        im.onerror = function () { URL.revokeObjectURL(url); reject(); };
        im.src = url;
      });
    }

    imgBtn.addEventListener("click", function () { setPop(""); file.click(); });
    file.addEventListener("change", function () {
      var f = file.files && file.files[0]; file.value = "";
      if (!f) return;
      if (!/^image\/(jpeg|png|gif|webp)$/.test(f.type)) { alert("Please choose a JPG, PNG, GIF or WEBP photo."); return; }
      shrink(f).then(function (blob) {
        if (blob.size > 1.9 * 1024 * 1024) { alert("That photo is too large. Please choose one under 2 MB."); return; }
        var fd = new FormData();
        fd.append("file", blob, f.type === "image/gif" ? "photo.gif" : "photo.jpg");
        var cid = o.cid ? o.cid() : "";
        if (o.cid && !cid) { alert("Select a customer first."); return; }
        if (cid) fd.append("cid", cid);
        return fetch(o.mediaApi + "?action=upload", { method: "POST", body: fd })
          .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; }); })
          .then(function (r) {
            if (!r.ok || !r.j.id) { alert(r.j.error || "The photo could not be sent."); return; }
            sendToken("[[img:" + r.j.id + "]]");
          });
      }).catch(function () { alert("That photo could not be read. Please try another one."); });
    });

    wrap.appendChild(bar);
    updateSend();
    return { el: wrap, focus: function () { input.focus(); } };
  }

  window.AbChatUI = { createComposer: createComposer, fillBubble: fillBubble, preview: preview, createOrderBar: createOrderBar };
})();
