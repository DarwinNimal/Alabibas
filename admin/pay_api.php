<?php
// Checkout: Cash on delivery + online payments (GCash, Maya, card) through Xendit Invoices.
// Uses the same session/database as the rest of your site (db.php, config.php).
// Put this file in /admin/ next to db.php.
//
// Environment variables (Railway -> Variables):
//   XENDIT_SECRET_KEY        (xnd_development_... while testing)
//   BASE_URL                 (https://your-app.up.railway.app  - no slash at the end)
// Optional:
//   XENDIT_CALLBACK_TOKEN    (Verification Token from Xendit dashboard, needed only for the webhook)
//   SHIPPING_FEE             (pesos, default 0)
//
// Each payment method you offer must also be ENABLED in your Xendit dashboard,
// otherwise Xendit will refuse to create the invoice for it.

require __DIR__ . '/db.php';
require __DIR__ . '/mailer.php';   // emails + tracking history (also defines baseUrl())

class UserError extends Exception {}

$XENDIT_KEY     = getenv('XENDIT_SECRET_KEY');
$CALLBACK_TOKEN = getenv('XENDIT_CALLBACK_TOKEN');
$SHIPPING_FEE   = (float)(getenv('SHIPPING_FEE') ?: 0);

// Checkout method sent by cart.html  ->  payment_methods value sent to Xendit
$ONLINE_METHODS = [
    'gcash' => ['GCASH'],
    'maya'  => ['PAYMAYA'],
    'card'  => ['CREDIT_CARD'],
];

// ---------- tables (created once, safe to re-run) ----------
// NOTE: the column paymongo_session_id is kept as-is so no database change is needed.
// It now stores the Xendit invoice id.
$pdo->exec("CREATE TABLE IF NOT EXISTS orders(
    id VARCHAR(32) PRIMARY KEY, customer_id VARCHAR(64) NOT NULL, customer_name VARCHAR(100), customer_email VARCHAR(150),
    method VARCHAR(20) NOT NULL, status VARCHAR(30) NOT NULL, note VARCHAR(200),
    subtotal DECIMAL(10,2) NOT NULL, shipping DECIMAL(10,2) NOT NULL DEFAULT 0, total DECIMAL(10,2) NOT NULL,
    paymongo_session_id VARCHAR(100), stock_applied TINYINT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, paid_at TIMESTAMP NULL, INDEX(customer_id))");
$pdo->exec("CREATE TABLE IF NOT EXISTS order_items(
    id INT AUTO_INCREMENT PRIMARY KEY, order_id VARCHAR(32) NOT NULL, product_id INT NOT NULL, name VARCHAR(150) NOT NULL,
    size VARCHAR(30), qty INT NOT NULL, price DECIMAL(10,2) NOT NULL, INDEX(order_id))");
ensureCol($pdo, PRODUCTS_TABLE, 'price', 'DECIMAL(10,2) NOT NULL DEFAULT 0');
ensureCol($pdo, 'orders', 'track_token', 'VARCHAR(32) NULL');   // secret part of the tracking link
ensureTrackingSchema($pdo);

// The old table only allowed 'gcash' and 'cod' in the method column. Widen it once so 'maya' and 'card' can be saved.
try {
    $col = $pdo->query("SHOW COLUMNS FROM orders LIKE 'method'")->fetch();
    if ($col && stripos((string)$col['Type'], 'enum') === 0) {
        $pdo->exec("ALTER TABLE orders MODIFY method VARCHAR(20) NOT NULL");
    }
} catch (Throwable $e) { error_log('orders.method upgrade: ' . $e->getMessage()); }

// ---------- helpers ----------
// Talks to the Xendit API. The secret key is the username, the password is empty.
function xendit($method, $endpoint, $payload = null) {
    global $XENDIT_KEY;
    if (!$XENDIT_KEY) throw new UserError('Online payment is not set up yet. Please choose Cash on delivery.');
    $ch = curl_init('https://api.xendit.co' . $endpoint);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_USERPWD        => $XENDIT_KEY . ':',
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json'],
    ]);
    if ($payload !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($res === false) error_log('Xendit cURL error: ' . curl_error($ch));
    curl_close($ch);
    $json = json_decode((string)$res, true);
    if ($code < 200 || $code >= 300) {
        error_log('Xendit error (' . $code . '): ' . $res);
        throw new UserError($json['message'] ?? 'The payment service is not available right now. Please try again.');
    }
    return $json;
}

// Builds the order from the cart, using prices and stock from OUR database (never from the browser).
function buildOrder($pdo, $in, $method, $cust) {
    global $SHIPPING_FEE;
    $cart = $in['items'] ?? [];
    if (!is_array($cart) || count($cart) === 0 || count($cart) > 50) throw new UserError('Your cart is empty.');

    $cols = '`' . COL_ID . '` id, `' . COL_NAME . '` name, price, stock_type, quantity FROM `' . PRODUCTS_TABLE . '`';
    $findId   = $pdo->prepare('SELECT ' . $cols . ' WHERE `' . COL_ID . '` = ? LIMIT 1');
    $findName = $pdo->prepare('SELECT ' . $cols . ' WHERE `' . COL_NAME . '` = ? LIMIT 1');
    $items = []; $perProduct = []; $subtotal = 0;

    foreach ($cart as $c) {
        $name = trim((string)($c['name'] ?? ''));
        $qty  = (int)($c['qty'] ?? 0);
        if ($qty < 1 || $qty > 50) throw new UserError('Invalid quantity.');
        $pid = $c['id'] ?? null;   // the cart sends the product id; fall back to the name for older carts
        if ($pid !== null && $pid !== '') { $findId->execute([$pid]); $p = $findId->fetch(); }
        else { $findName->execute([$name]); $p = $findName->fetch(); }
        if (!$p) throw new UserError('"' . $name . '" is no longer available. Please remove it from your cart.');
        if ((float)$p['price'] <= 0) throw new UserError('"' . $name . '" has no price set yet. Please contact the shop.');

        $perProduct[$p['id']] = ($perProduct[$p['id']] ?? 0) + $qty;
        if ($p['stock_type'] === 'limited' && $perProduct[$p['id']] > (int)$p['quantity'])
            throw new UserError('Sorry, only ' . (int)$p['quantity'] . ' left of "' . $p['name'] . '".');

        $price = (float)$p['price'];
        $subtotal += $price * $qty;
        $items[] = ['product_id' => (int)$p['id'], 'name' => $p['name'], 'size' => mb_substr((string)($c['size'] ?? ''), 0, 30), 'qty' => $qty, 'price' => $price];
    }

    return [
        'id'       => 'ALB-' . strtoupper(bin2hex(random_bytes(4))),
        'track_token' => bin2hex(random_bytes(8)),
        'customer' => $cust,
        'method'   => $method,
        'status'   => $method === 'cod' ? 'to_pay_on_delivery' : 'pending_payment',
        'note'     => mb_substr(trim((string)($in['note'] ?? '')), 0, 200),
        'items'    => $items,
        'subtotal' => $subtotal,
        'shipping' => $SHIPPING_FEE,
        'total'    => $subtotal + $SHIPPING_FEE,
    ];
}

function saveOrder($pdo, $o) {
    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO orders(id,customer_id,customer_name,customer_email,method,status,note,subtotal,shipping,total,track_token) VALUES(?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$o['id'], $o['customer']['id'], $o['customer']['name'], $o['customer']['email'], $o['method'], $o['status'], $o['note'], $o['subtotal'], $o['shipping'], $o['total'], $o['track_token']]);
    $ins = $pdo->prepare('INSERT INTO order_items(order_id,product_id,name,size,qty,price) VALUES(?,?,?,?,?,?)');
    foreach ($o['items'] as $i) $ins->execute([$o['id'], $i['product_id'], $i['name'], $i['size'], $i['qty'], $i['price']]);
    $pdo->commit();
}

// Takes the items out of stock exactly once per order.
function applyStock($pdo, $orderId) {
    $flag = $pdo->prepare('UPDATE orders SET stock_applied=1 WHERE id=? AND stock_applied=0');
    $flag->execute([$orderId]);
    if ($flag->rowCount() === 0) return;
    $q = $pdo->prepare('SELECT product_id, qty FROM order_items WHERE order_id=?');
    $q->execute([$orderId]);
    $upd = $pdo->prepare('UPDATE `' . PRODUCTS_TABLE . '` SET quantity = IF(stock_type="limited", GREATEST(quantity - ?, 0), quantity), sold_count = sold_count + ? WHERE `' . COL_ID . '` = ?');
    foreach ($q->fetchAll() as $r) $upd->execute([$r['qty'], $r['qty'], $r['product_id']]);
}

function markPaid($pdo, $orderId) {
    $u = $pdo->prepare("UPDATE orders SET status='paid', paid_at=NOW() WHERE id=? AND status<>'paid'");
    $u->execute([$orderId]);
    if ($u->rowCount() > 0) { applyStock($pdo, $orderId); onOrderPlaced($pdo, $orderId); }   // payment confirmed: start tracking + email
}

// ---------- routes ----------
$action = $_GET['action'] ?? '';

// cart.html calls ?action=online&method=gcash|maya|card.
// The old ?action=gcash still works and means the same as online + gcash.
$onlineMethod = null;
if ($action === 'online') $onlineMethod = strtolower((string)($_GET['method'] ?? ''));
if ($action === 'gcash')  $onlineMethod = 'gcash';

try {

    // Xendit calls this by itself when an invoice is paid (no login here, so it checks the callback token).
    // In the Xendit dashboard set the "Invoices paid" callback URL to:
    //   https://YOUR-SITE/admin/pay_api.php?action=webhook
    if ($action === 'webhook') {
        if (!$CALLBACK_TOKEN) jsonOut(['error' => 'Webhook not configured'], 503);

        $given = $_SERVER['HTTP_X_CALLBACK_TOKEN'] ?? '';
        if (!$given || !hash_equals($CALLBACK_TOKEN, $given)) jsonOut(['error' => 'Bad token'], 403);

        $ev = json_decode(file_get_contents('php://input'), true) ?: [];
        $status = strtoupper((string)($ev['status'] ?? ''));
        $ref    = (string)($ev['external_id'] ?? '');
        if ($ref && ($status === 'PAID' || $status === 'SETTLED')) markPaid($pdo, $ref);
        jsonOut(['ok' => true]);
    }

    // Public tracking: needs the order number plus EITHER the email on the order OR the secret link token (?t=).
    if ($action === 'track') {
        $id    = strtoupper(trim((string)($_GET['order'] ?? '')));
        $email = strtolower(trim((string)($_GET['email'] ?? '')));
        $t     = (string)($_GET['t'] ?? '');

        $q = $pdo->prepare('SELECT * FROM orders WHERE id=? LIMIT 1');
        $q->execute([$id]);
        $o = $q->fetch();
        $ok = $o && (
            ($t !== '' && $o['track_token'] && hash_equals((string)$o['track_token'], $t)) ||
            ($email !== '' && strtolower((string)$o['customer_email']) === $email)
        );
        if (!$ok) jsonOut(['error' => "We couldn't find an order matching those details. Please check them or contact us at alabibas.apparel@gmail.com."], 404);

        $labels = trackSteps();
        $ev = $pdo->prepare('SELECT step, note, location, courier, courier_reference, UNIX_TIMESTAMP(created_at) ts FROM order_tracking WHERE order_id=? ORDER BY id');
        $ev->execute([$o['id']]);
        $events = [];
        foreach ($ev->fetchAll() as $e)
            $events[] = ['step' => $e['step'], 'label' => $labels[$e['step']] ?? $e['step'], 'note' => $e['note'], 'location' => $e['location'], 'courier' => $e['courier'], 'courier_reference' => $e['courier_reference'], 'ts' => (int)$e['ts']];

        // orders made before tracking existed have no history yet
        if (!$events && in_array($o['status'], ['paid', 'to_pay_on_delivery'], true)) {
            $c = $pdo->prepare('SELECT UNIX_TIMESTAMP(created_at) FROM orders WHERE id=?');
            $c->execute([$o['id']]);
            $events[] = ['step' => 'placed', 'label' => $labels['placed'], 'note' => '', 'ts' => (int)$c->fetchColumn()];
        }

        $it = $pdo->prepare('SELECT name, size, qty FROM order_items WHERE order_id=?');
        $it->execute([$o['id']]);
        jsonOut([
            'id' => $o['id'], 'status' => $o['status'], 'method' => $o['method'], 'total' => (float)$o['total'],
            'items' => $it->fetchAll(), 'events' => $events,
        ]);
    }

    // everything below needs a logged-in customer
    $cust = currentCustomer();
    if (!$cust) jsonOut(['error' => 'Please log in first.'], 401);
    $cust['email'] = $_SESSION['user_email'] ?? '';

    if ($action === 'cod') {
        $order = buildOrder($pdo, body(), 'cod', $cust);
        saveOrder($pdo, $order);
        applyStock($pdo, $order['id']);
        onOrderPlaced($pdo, $order['id']);   // first tracking step + email with code and link
        jsonOut(['orderId' => $order['id']]);
    }

    // Online payment: GCash, Maya or card, through a Xendit invoice
    if ($onlineMethod !== null) {
        if (!isset($ONLINE_METHODS[$onlineMethod])) throw new UserError('That payment method is not available.');

        $order = buildOrder($pdo, body(), $onlineMethod, $cust);
        saveOrder($pdo, $order);

        $attrs = [
            'external_id'          => $order['id'],
            'amount'               => round($order['total'], 2),   // Xendit takes pesos, not centavos
            'currency'             => 'PHP',
            'description'          => 'Alabibas order ' . $order['id'],
            'invoice_duration'     => 86400,                       // payment link valid for 24 hours
            'success_redirect_url' => baseUrl() . '/payment-success.html?order=' . $order['id'],
            'failure_redirect_url' => baseUrl() . '/payment-failed.html?order=' . $order['id'],
            'payment_methods'      => $ONLINE_METHODS[$onlineMethod],
        ];
        if ($cust['email']) $attrs['payer_email'] = $cust['email'];

        try {
            $s = xendit('POST', '/v2/invoices', $attrs);
        } catch (Throwable $e) {
            $pdo->prepare("UPDATE orders SET status='cancelled' WHERE id=?")->execute([$order['id']]);
            throw $e;
        }

        $pdo->prepare('UPDATE orders SET paymongo_session_id=? WHERE id=?')->execute([$s['id'], $order['id']]);
        jsonOut(['orderId' => $order['id'], 'checkoutUrl' => $s['invoice_url']]);
    }

    // payment-success.html asks this. For a waiting online order we ask Xendit directly,
    // so it works even without the webhook.
    if ($action === 'order') {
        $q = $pdo->prepare('SELECT * FROM orders WHERE id=? AND customer_id=?');
        $q->execute([$_GET['id'] ?? '', $cust['id']]);
        $o = $q->fetch();
        if (!$o) jsonOut(['error' => 'Order not found.'], 404);

        if ($o['status'] === 'pending_payment' && $o['paymongo_session_id']) {
            try {
                $s = xendit('GET', '/v2/invoices/' . urlencode($o['paymongo_session_id']));
                $st = strtoupper((string)($s['status'] ?? ''));
                if ($st === 'PAID' || $st === 'SETTLED') {
                    markPaid($pdo, $o['id']);
                    $o['status'] = 'paid';
                } elseif ($st === 'EXPIRED') {
                    $pdo->prepare("UPDATE orders SET status='cancelled' WHERE id=? AND status='pending_payment'")->execute([$o['id']]);
                    $o['status'] = 'cancelled';
                }
            } catch (Throwable $e) { error_log('Verify error: ' . $e->getMessage()); }
        }
        jsonOut(['id' => $o['id'], 'method' => $o['method'], 'status' => $o['status'], 'total' => (float)$o['total'], 'trackToken' => $o['track_token']]);
    }

    jsonOut(['error' => 'Unknown action'], 400);

} catch (UserError $e) {
    jsonOut(['error' => $e->getMessage()], 400);
} catch (Throwable $e) {
    error_log('pay_api error: ' . $e->getMessage());
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonOut(['error' => 'Something went wrong. Please try again.'], 500);
}
