<?php
// Emails (through Brevo's free plan) + order tracking history.
// Put this file in /admin/ next to db.php and pay_api.php.
//
// Environment variables (Railway -> Variables):
//   BREVO_API_KEY    (Brevo -> SMTP & API -> API Keys)
//   MAIL_FROM        (the sender email you verified in Brevo, e.g. alabibas.apparel@gmail.com)
//   MAIL_FROM_NAME   (optional, default "Alabibas")
//   BASE_URL         (https://your-app.up.railway.app - no slash at the end)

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
        note VARCHAR(200), created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX(order_id))");
}

function addTrackingEvent($pdo, $orderId, $step, $note = '') {
    $pdo->prepare('INSERT INTO order_tracking(order_id, step, note) VALUES(?,?,?)')
        ->execute([$orderId, $step, mb_substr(trim((string)$note), 0, 200)]);
}

function trackUrl($orderId, $token) {
    return baseUrl() . '/orderstatus.html?order=' . urlencode($orderId) . '&t=' . urlencode((string)$token);
}

function sendMail($to, $subject, $html) {
    $key  = getenv('BREVO_API_KEY');
    $from = getenv('MAIL_FROM');
    if (!$key || !$from || !$to) { error_log('Email skipped: BREVO_API_KEY, MAIL_FROM or the customer email is missing'); return false; }

    $ch = curl_init('https://api.brevo.com/v3/smtp/email');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => ['api-key: ' . $key, 'Content-Type: application/json', 'Accept: application/json'],
        CURLOPT_POSTFIELDS     => json_encode([
            'sender'      => ['name' => getenv('MAIL_FROM_NAME') ?: 'Alabibas', 'email' => $from],
            'to'          => [['email' => $to]],
            'subject'     => $subject,
            'htmlContent' => $html,
        ]),
    ]);
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($res === false) error_log('Brevo cURL error: ' . curl_error($ch));
    curl_close($ch);
    if ($code < 200 || $code >= 300) { error_log('Brevo error (' . $code . '): ' . $res); return false; }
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

// Runs once when an order really starts: COD right away, online payments when the payment is confirmed.
// Saves the first tracking step and emails the customer their tracking code + link.
function onOrderPlaced($pdo, $orderId) {
    try {
        addTrackingEvent($pdo, $orderId, 'placed', 'We received your order.');
        $o = loadOrder($pdo, $orderId);
        if (!$o || !$o['customer_email']) return;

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

// For the admin page: saves a new tracking step and emails the customer about it.
function onStatusChanged($pdo, $orderId, $step, $note = '') {
    $steps = trackSteps();
    if (!isset($steps[$step])) return false;
    addTrackingEvent($pdo, $orderId, $step, $note);
    try {
        $o = loadOrder($pdo, $orderId);
        if ($o && $o['customer_email']) {
            $url  = trackUrl($o['id'], $o['track_token']);
            $body = '<p>Your order <strong>' . h($o['id']) . '</strong> is now: <strong>' . h($steps[$step]) . '</strong></p>'
                  . ($note ? '<p>' . h($note) . '</p>' : '')
                  . '<p><a href="' . h($url) . '" style="background:#2c3320;color:#fff;padding:10px 22px;border-radius:999px;text-decoration:none;display:inline-block">Track my order</a></p>';
            sendMail($o['customer_email'], 'Order ' . $o['id'] . ': ' . $steps[$step], emailShell('Order update', $body));
        }
    } catch (Throwable $e) { error_log('onStatusChanged: ' . $e->getMessage()); }
    return true;
}
