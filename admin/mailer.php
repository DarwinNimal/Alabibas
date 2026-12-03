<?php
// Emails (sent from your Gmail through a small Google Apps Script) + order tracking history.
// Put this file in /admin/ next to db.php and pay_api.php.
//
// Why not Gmail SMTP? Railway blocks SMTP ports on the Hobby/Free plans, so the site calls a
// Google Apps Script web address over normal HTTPS instead. The script sends the email from your Gmail.
//
// Environment variables (Railway -> Variables):
//   GAS_MAIL_URL      (the Web app URL you get when you deploy the Apps Script)
//   GAS_MAIL_SECRET   (the same secret word you wrote inside the Apps Script)
//   MAIL_FROM_NAME    (optional, the sender name customers see, default "Alabibas")
//   BASE_URL          (https://your-app.up.railway.app - no slash at the end)

function baseUrl() {
    $b = getenv('BASE_URL');
    if ($b) return rtrim($b, '/');
    $proto = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http');
    return $proto . '://' . $_SERVER['HTTP_HOST'];
}

// The steps a seller can set, in order (key => label shown to the customer).
function trackSteps() {
    return [
        'placed'           => 'Order placed',
        'packed'           => 'Packed',
        'shipped'          => 'Shipped',
        'out_for_delivery' => 'Out for delivery',
        'delivered'        => 'Delivered',
    ];
}

function ensureTrackingSchema($pdo) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS order_tracking(
        id INT AUTO_INCREMENT PRIMARY KEY, order_id VARCHAR(32) NOT NULL, step VARCHAR(30) NOT NULL,
        note VARCHAR(500), location VARCHAR(150) NULL, courier VARCHAR(80) NULL,
        courier_reference VARCHAR(100) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX(order_id))");
    // Safe, additive upgrades for databases created by an earlier Alabibas version.
    ensureCol($pdo, 'order_tracking', 'location', 'VARCHAR(150) NULL');
    ensureCol($pdo, 'order_tracking', 'courier', 'VARCHAR(80) NULL');
    ensureCol($pdo, 'order_tracking', 'courier_reference', 'VARCHAR(100) NULL');
    ensureCol($pdo, 'order_tracking', 'note', 'VARCHAR(500) NULL');
}

function addTrackingEvent($pdo, $orderId, $step, $note = '', $meta = []) {
    $pdo->prepare('INSERT INTO order_tracking(order_id, step, note, location, courier, courier_reference) VALUES(?,?,?,?,?,?)')
        ->execute([
            $orderId, $step, mb_substr(trim((string)$note), 0, 500),
            mb_substr(trim((string)($meta['location'] ?? '')), 0, 150) ?: null,
            mb_substr(trim((string)($meta['courier'] ?? '')), 0, 80) ?: null,
            mb_substr(trim((string)($meta['courier_reference'] ?? '')), 0, 100) ?: null,
        ]);
}

function trackUrl($orderId, $token) {
    return baseUrl() . '/orderstatus.html?order=' . urlencode($orderId) . '&t=' . urlencode((string)$token);
}

function sendMail($to, $subject, $html) {
    $url    = getenv('GAS_MAIL_URL');
    $secret = getenv('GAS_MAIL_SECRET');
    if (!$url || !$secret || !$to) { error_log('Email skipped: GAS_MAIL_URL, GAS_MAIL_SECRET or the customer email is missing'); return false; }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,      // Google answers with a redirect
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: text/plain'],
        CURLOPT_POSTFIELDS     => json_encode([
            'secret'  => $secret,
            'to'      => $to,
            'subject' => $subject,
            'html'    => $html,
            'name'    => getenv('MAIL_FROM_NAME') ?: 'Alabibas',
        ]),
    ]);
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($res === false) error_log('Mail script cURL error: ' . curl_error($ch));
    curl_close($ch);

    $json = json_decode((string)$res, true);
    if ($code < 200 || $code >= 300 || empty($json['ok'])) { error_log('Mail script error (' . $code . '): ' . substr((string)$res, 0, 300)); return false; }
    return true;
}

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function emailShell($title, $body) {
    return '<div style="font-family:Arial,sans-serif;max-width:520px;margin:0 auto;background:#f8f0de;padding:24px;border-radius:12px;color:#000">'
         . '<h2 style="margin:0 0 12px">' . h($title) . '</h2>' . $body
         . '<p style="font-size:12px;color:#555;margin-top:24px">Alabibas Clothing Apparel &middot; alabibas.apparel@gmail.com</p></div>';
}

function loadOrder($pdo, $orderId) {
    $q = $pdo->prepare('SELECT * FROM orders WHERE id=?');
    $q->execute([$orderId]);
    return $q->fetch();
}

// Short text of what was bought, e.g. "Oversized Tee (Medium) x1, Cargo Pants (Large) x2" (used in the chat card and bar).
function orderItemsSummary($pdo, $orderId, $max = 200) {
    try {
        $q = $pdo->prepare('SELECT name,size,qty FROM order_items WHERE order_id=? ORDER BY id');
        $q->execute([$orderId]);
        $parts = [];
        foreach ($q->fetchAll() as $i)
            $parts[] = trim($i['name']) . ($i['size'] ? ' (' . $i['size'] . ')' : '') . ' x' . (int)$i['qty'];
        return mb_substr(implode(', ', $parts), 0, $max);
    } catch (Throwable $e) { return ''; }
}

// Posts the tracking code into the customer's chat as an automatic message (shown as a card with the items and a Track button).
function postOrderToChat($pdo, $o) {
    try {
        if (!$o || !$o['customer_id'] || !$o['track_token']) return;
        $items = orderItemsSummary($pdo, $o['id']);
        $pdo->prepare("INSERT INTO chat_messages(customer_id, sender, text) VALUES(?, 'admin', ?)")
            ->execute([(string)$o['customer_id'], '[[order:' . $o['id'] . '|' . $o['track_token'] . ($items !== '' ? '|' . rawurlencode($items) : '') . ']]']);
    } catch (Throwable $e) { error_log('postOrderToChat: ' . $e->getMessage()); }
}

// Runs once when an order really starts: COD right away, online payments when the payment is confirmed.
// Saves the first tracking step and emails the customer their tracking code + link.
function onOrderPlaced($pdo, $orderId) {
    try {
        addTrackingEvent($pdo, $orderId, 'placed', 'We received your order.');
        $o = loadOrder($pdo, $orderId);
        if (!$o) return;
        postOrderToChat($pdo, $o);   // tracking code in the chat, even if the customer has no email
        if (!$o['customer_email']) return;

        $q = $pdo->prepare('SELECT name,size,qty FROM order_items WHERE order_id=?');
        $q->execute([$orderId]);
        $rows = '';
        foreach ($q->fetchAll() as $i)
            $rows .= '<li>' . h($i['name']) . ($i['size'] ? ' (' . h($i['size']) . ')' : '') . ' &times; ' . (int)$i['qty'] . '</li>';

        $url  = trackUrl($o['id'], $o['track_token']);
        $body = '<p>Hi ' . h($o['customer_name'] ?: 'there') . ', thank you for your order!</p>'
              . '<p>Your tracking code:</p>'
              . '<p style="font-size:22px;font-weight:bold;letter-spacing:1px;background:#fff;padding:10px 14px;border-radius:8px;display:inline-block">' . h($o['id']) . '</p>'
              . '<ul>' . $rows . '</ul>'
              . '<p>Total: <strong>&#8369;' . number_format((float)$o['total'], 2) . '</strong> (' . ($o['method'] === 'cod' ? 'Cash on delivery' : 'Paid online') . ')</p>'
              . '<p><a href="' . h($url) . '" style="background:#2c3320;color:#fff;padding:10px 22px;border-radius:999px;text-decoration:none;display:inline-block">Track my order</a></p>'
              . '<p style="font-size:12px;color:#555">You can also open the Track Order page and enter this email and your tracking code.</p>';
        sendMail($o['customer_email'], 'Your Alabibas order ' . $o['id'], emailShell('Order placed', $body));
    } catch (Throwable $e) { error_log('onOrderPlaced: ' . $e->getMessage()); }
}

// Adds an in-app chat notification for the customer whenever the admin records a courier update.
// This is the primary notification channel; it does not depend on email configuration.
function postTrackingUpdateToChat($pdo, $o, $step, $note = '', $meta = []) {
    if (!$o || empty($o['customer_id'])) return false;
    $parts = ["ALABIBAS ORDER UPDATE", 'Order: ' . $o['id'], 'Status: ' . (trackSteps()[$step] ?? $step)];
    if (!empty($meta['courier'])) $parts[] = 'Courier: ' . trim((string)$meta['courier']);
    if (!empty($meta['courier_reference'])) $parts[] = 'Courier reference: ' . trim((string)$meta['courier_reference']);
    if (!empty($meta['location'])) $parts[] = 'Location: ' . trim((string)$meta['location']);
    if (trim((string)$note) !== '') $parts[] = 'Update: ' . trim((string)$note);
    $parts[] = 'Open your order tracking page or tap Track on your order card to view the full timeline.';
    $message = mb_substr(implode("\n", $parts), 0, 2000);
    try {
        $pdo->prepare("INSERT INTO chat_messages(customer_id, customer_name, sender, text) VALUES(?,?, 'admin', ?)")
            ->execute([(string)$o['customer_id'], (string)($o['customer_name'] ?? 'Alabibas'), $message]);
        return true;
    } catch (Throwable $e) {
        // Do not undo a saved tracking event if chat notification fails.
        error_log('postTrackingUpdateToChat: ' . $e->getMessage());
        return false;
    }
}

// Saves a new tracking event, then notifies the customer inside their Alabibas chat.
// Email is deliberately not required for courier updates.
function onStatusChanged($pdo, $orderId, $step, $note = '', $meta = []) {
    $steps = trackSteps();
    if (!isset($steps[$step])) return false;
    addTrackingEvent($pdo, $orderId, $step, $note, $meta);
    try {
        $o = loadOrder($pdo, $orderId);
        if ($o) postTrackingUpdateToChat($pdo, $o, $step, $note, $meta);
    } catch (Throwable $e) { error_log('onStatusChanged: ' . $e->getMessage()); }
    return true;
}
