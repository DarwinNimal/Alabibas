/* ALABIBAS logout confirmation popup.
   Add  <script src="logout.js"></script>  to a page (before chat.js) and every "Logout" link in the
   header (#authBox) will show a "Log out?" popup first. No other change to the page is needed.
   It also logs out on the server, not just in the browser. */
(function () {
  if (window.__alabibasLogoutLoaded) return;   // safe if the script is added twice
  window.__alabibasLogoutLoaded = true;

  var API = "/admin/auth_api.php";
  var modal, lastFocus;

  var css =
    ".lo-modal{position:fixed;inset:0;z-index:1000;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(0,0,0,.45)}" +
    ".lo-modal[hidden]{display:none}" +
    ".lo-box{width:100%;max-width:380px;background:#f8f0de;border-radius:18px;padding:28px 32px;text-align:center;box-shadow:0 8px 24px rgba(0,0,0,.3);font-family:'Poppins',Arial,sans-serif;animation:loIn .2s ease}" +
    ".lo-icon{width:44px;height:44px;margin:0 auto 12px;border-radius:50%;background:#a36233;color:#fff;font-size:1.5rem;font-weight:700;display:flex;align-items:center;justify-content:center}" +
    ".lo-box h3{font-size:1.1rem;font-weight:600;color:#000}" +
    ".lo-box p{font-size:.9rem;color:#444;margin:8px 0 22px}" +
    ".lo-actions{display:flex;justify-content:center;gap:12px}" +
    ".lo-btn{margin:0;border:none;border-radius:999px;padding:9px 26px;font-family:inherit;font-size:.9rem;color:#fff;cursor:pointer}" +
    ".lo-cancel{background:#a9b299}.lo-cancel:hover{background:#98a288}" +
    ".lo-go{background:#a36233}.lo-go:hover{background:#8a5630}" +
    ".lo-btn:disabled{opacity:.6;cursor:wait}" +
    ".lo-btn:focus-visible{outline:2px solid #000;outline-offset:2px}" +
    "@keyframes loIn{from{opacity:0;transform:translateY(10px) scale(.97)}to{opacity:1;transform:none}}" +
    "@media (prefers-reduced-motion:reduce){.lo-box{animation:none}}";

  function build() {
    if (modal) return;
    var style = document.createElement("style");
    style.textContent = css;
    document.head.appendChild(style);

    modal = document.createElement("div");
    modal.className = "lo-modal";
    modal.hidden = true;
    modal.innerHTML =
      '<div class="lo-box" role="alertdialog" aria-modal="true" aria-labelledby="loTitle">' +
        '<div class="lo-icon" aria-hidden="true">!</div>' +
        '<h3 id="loTitle">Log out?</h3>' +
        '<p>You will be signed out of your account. Items in your cart will stay saved.</p>' +
        '<div class="lo-actions">' +
          '<button class="lo-btn lo-cancel" id="loCancel" type="button">Cancel</button>' +
          '<button class="lo-btn lo-go" id="loConfirm" type="button">Log out</button>' +
        '</div>' +
      '</div>';
    document.body.appendChild(modal);

    modal.addEventListener("click", function (e) { if (e.target === modal) close(); });
    document.getElementById("loCancel").addEventListener("click", close);
    document.getElementById("loConfirm").addEventListener("click", doLogout);
    document.addEventListener("keydown", function (e) {
      if (e.key === "Escape" && !modal.hidden) close();
    });
  }

  function open() {
    build();
    lastFocus = document.activeElement;
    modal.hidden = false;
    document.getElementById("loCancel").focus();
  }

  function close() {
    if (!modal) return;
    modal.hidden = true;
    if (lastFocus && lastFocus.focus) lastFocus.focus();
  }

  // ends the server session, clears the saved names, then goes to the home page
  function doLogout() {
    var btn = document.getElementById("loConfirm");
    btn.disabled = true;
    btn.textContent = "Logging out...";

    function finish() {
      try {
        // keep this account's cart under its email, then empty the cart everyone sees
        var u = JSON.parse(localStorage.getItem("alabibasUser") || "null");
        var cart = localStorage.getItem("alabibasCart");
        if (u && u.email && cart && cart !== "[]") localStorage.setItem("alabibasCart:" + String(u.email).toLowerCase(), cart);   // no email known: cart is just emptied
        localStorage.removeItem("alabibasCart");
        localStorage.removeItem("alabibasCartOwner");
      } catch (e) {}
      try {
        localStorage.removeItem("alabibasUser");
        localStorage.removeItem("alabibasAdmin");
      } catch (e) {}
      location.href = "/index.html";
    }

    fetch(API + "?action=logout", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: "{}"
    }).then(finish, finish);   // even if the server can't be reached, still clear the local login
  }

  window.alabibasLogout = open;

  // Runs BEFORE the page's own click code (capture phase), so it also catches the old
  // "Logout" links that each page builds in its header, and shows the popup instead.
  document.addEventListener("click", function (e) {
    var el = e.target.closest && e.target.closest("a, button");
    if (!el) return;
    var isLogout =
      el.matches(".logout-link, [data-logout]") ||
      (el.closest("#authBox") && el.textContent.trim() === "Logout");
    if (!isLogout) return;
    e.preventDefault();
    e.stopPropagation();
    open();
  }, true);
})();
