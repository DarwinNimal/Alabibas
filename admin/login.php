<?php
require __DIR__ . '/db.php';
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $q = $pdo->prepare('SELECT * FROM admin_users WHERE username=?');
    $q->execute([$_POST['user'] ?? '']);
    $u = $q->fetch();
    if ($u && password_verify($_POST['pass'] ?? '', $u['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['admin'] = $u['username'];
        header('Location: index.php'); exit;
    }
    $err = 'Wrong username or password';
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Admin login | ALABIBAS</title>
<style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f4f4f2;font:15px system-ui}
form{background:#fff;padding:28px;border:1px solid #ddd;width:300px;display:grid;gap:12px}h1{margin:0 0 4px;font-size:20px}
input,button{padding:10px;font:inherit;border:1px solid #ccc}button{background:#111;color:#fff;border-color:#111;cursor:pointer}p{color:#b00020;min-height:1em;margin:0}
.pw{position:relative;display:grid}.pw input{padding-right:44px}
.pw .eye{position:absolute;top:1px;right:1px;bottom:1px;width:40px;padding:0;border:0;background:none;color:#555;display:flex;align-items:center;justify-content:center}.pw .eye:hover{color:#000}.pw .eye svg{width:20px;height:20px}</style></head>
<body><form method="post"><h1>ALABIBAS admin</h1><input name="user" placeholder="Username" required autofocus>
<div class="pw"><input name="pass" id="pass" type="password" placeholder="Password" required><button type="button" class="eye" id="eye" aria-label="Show password" aria-pressed="false"></button></div>
<p><?= htmlspecialchars($err) ?></p><button>Log in</button></form>
<script>
(function () {
  var EYE = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>';
  var EYE_OFF = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.9 10.9 0 0 1 12 19c-7 0-11-7-11-7a19.8 19.8 0 0 1 5.06-5.94M9.9 4.24A10.7 10.7 0 0 1 12 4c7 0 11 7 11 7a19.9 19.9 0 0 1-3.17 4.19M14.12 14.12a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>';
  var btn = document.getElementById("eye"), input = document.getElementById("pass");
  btn.innerHTML = EYE;
  btn.addEventListener("click", function () {
    var show = input.type === "password";
    input.type = show ? "text" : "password";
    btn.innerHTML = show ? EYE_OFF : EYE;
    btn.setAttribute("aria-label", show ? "Hide password" : "Show password");
    btn.setAttribute("aria-pressed", show ? "true" : "false");
  });
})();
</script></body></html>
