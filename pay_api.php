<?php
// Checkout: Cash on delivery + GCash (through PayMongo).
// Uses the same session/database as the rest of your site (db.php, config.php).
//
// Railway variables needed:
//   PAYMONGO_SECRET_KEY      (sk_test_... while testing)
//   BASE_URL                 (https://your-app.up.railway.app  - no slash at the end)
// Optional:
//   PAYMONGO_WEBHOOK_SECRET  (whsk_...)   SHIPPING_FEE (pesos, default 0)

require __DIR__ . '/db.php';

class UserError extends Exception {}

$PAYMONGO_KEY   = getenv('PAYMONGO_SECRET_KEY');
$WEBHOOK_SECRET = getenv('PAYMONGO_WEBHOOK_SECRET');
$SHIPPING_FEE   = (float)(getenv('SHIPPING_FEE') ?: 0);

// ---------- tables (created once, safe to re-run) ----------
$pdo->exec("CREATE TABLE IF NOT EXISTS orders(
    id VARCHAR(32) PRIMARY KEY, customer_id VARCHAR(64) NOT NULL, customer_name VARCHAR(100), customer_email VARCHAR(150),
    method ENUM('gcash','cod') NOT NULL, status VARCHAR(30) NOT NULL, note VARCHAR(200),
    subtotal DECIMAL(10,2) NOT NULL, shipping DECIMAL(10,2) NOT NULL DEFAULT 0, total DECIMAL(10,2) NOT NULL,
    paymongo_session_id VARCHAR(100), stock_applied TINYINT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, paid_at TIMESTAMP NULL, INDEX(customer_id))");
$pdo->exec("CREATE TABLE IF NOT EXISTS order_items(
    id INT AUTO_INCREMENT PRIMARY KEY, order_id VARCHAR(32) NOT NULL, product_id INT NOT NULL, name VARCHAR(150) NOT NULL,
    size VARCHAR(30), qty INT NOT NULL, price DECIMAL(10,2) NOT NULL, INDEX(order_id))");
ensureCol($pdo, PRODUCTS_TABLE, 'price', 'DECIMAL(10,2) NOT NULL DEFAULT 0');

// ---------- helpers ----------
function baseUrl() {
    $b = getenv('BASE_URL');
    if ($b) return rtrim($b, '/');
    $proto = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http');
    return $proto . '://' . $_SERVER['HTTP_HOST'];
}

function paymongo($method, $endpoint, $payload = null) {
    global $PAYMONGO_KEY;
    if (!$PAYMONGO_KEY) throw new UserError('GCash is not set up yet. Please choose Cash on delivery.');
    $ch = curl_init('https://api.paymongo.com/v1' . $endpoint);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_USERPWD        => $PAYMONGO_KEY . ':',
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json'],
    ]);
    if ($payload !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $json = json_decode((string)$res, true);
    if ($code < 200 || $code >= 300) {
        error_log('PayMongo error: ' . $res);
        throw new UserError($json['errors'][0]['detail'] ?? 'The payment service is not available right now. Please try again.');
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
        'customer' => $cust,
        'method'   => $method,
        'status'   => $method === 'gcash' ? 'pending_payment' : 'to_pay_on_delivery',
        'note'     => mb_substr(trim((string)($in['note'] ?? '')), 0, 200),
        'items'    => $items,
        'subtotal' => $subtotal,
        'shipping' => $SHIPPING_FEE,
        'total'    => $subtotal + $SHIPPING_FEE,
    ];
}

function saveOrder($pdo, $o) {
    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO orders(id,customer_id,customer_name,customer_email,method,status,note,subtotal,shipping,total) VALUES(?,?,?,?,?,?,?,?,?,?)')
        ->execute([$o['id'], $o['customer']['id'], $o['customer']['name'], $o['customer']['email'], $o['method'], $o['status'], $o['note'], $o['subtotal'], $o['shipping'], $o['total']]);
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
    if ($u->rowCount() > 0) applyStock($pdo, $orderId);
}

// ---------- routes ----------
$action = $_GET['action'] ?? '';

try {

    // PayMongo calls this by itself when a payment succeeds (no login here, so it checks the signature)
    if ($action === 'webhook') {
        $raw = file_get_contents('php://input');
        if (!$WEBHOOK_SECRET) jsonOut(['error' => 'Webhook not configured'], 503);

        $parts = [];
        foreach (explode(',', $_SERVER['HTTP_PAYMONGO_SIGNATURE'] ?? '') as $kv) {
            $kv = explode('=', $kv, 2);
            if (count($kv) === 2) $parts[trim($kv[0])] = trim($kv[1]);
        }
        $expected = hash_hmac('sha256', ($parts['t'] ?? '') . '.' . $raw, $WEBHOOK_SECRET);
        $given    = $parts['te'] ?? ($parts['li'] ?? '');   // te = test mode, li = live mode
        if (!$given || !hash_equals($expected, $given)) jsonOut(['error' => 'Bad signature'], 400);

        $ev = json_decode($raw, true)['data']['attributes'] ?? [];
        if (($ev['type'] ?? '') === 'checkout_session.payment.paid') {
            $ref = $ev['data']['attributes']['reference_number'] ?? '';
            if ($ref) markPaid($pdo, $ref);
        }
        jsonOut(['ok' => true]);
    }

    // everything below needs a logged-in customer
    $cust = currentCustomer();
    if (!$cust) jsonOut(['error' => 'Please log in first.'], 401);
    $cust['email'] = $_SESSION['user_email'] ?? '';

    if ($action === 'cod') {
        $order = buildOrder($pdo, body(), 'cod', $cust);
        saveOrder($pdo, $order);
        applyStock($pdo, $order['id']);
        jsonOut(['orderId' => $order['id']]);
    }

    if ($action === 'gcash') {
        $order = buildOrder($pdo, body(), 'gcash', $cust);
        saveOrder($pdo, $order);

        $lines = [];
        foreach ($order['items'] as $i) {
            $lines[] = ['currency' => 'PHP', 'amount' => (int)round($i['price'] * 100), 'quantity' => $i['qty'],
                        'name' => $i['size'] !== '' ? $i['name'] . ' (' . $i['size'] . ')' : $i['name']];
        }
        if ($order['shipping'] > 0)
            $lines[] = ['currency' => 'PHP', 'amount' => (int)round($order['shipping'] * 100), 'quantity' => 1, 'name' => 'Shipping'];

        $attrs = [
            'line_items'           => $lines,
            'payment_method_types' => ['gcash'],
            'reference_number'     => $order['id'],
            'description'          => 'Alabibas order ' . $order['id'],
            'send_email_receipt'   => false,
            'show_line_items'      => true,
            'success_url'          => baseUrl() . '/payment-success.html?order=' . $order['id'],
            'cancel_url'           => baseUrl() . '/payment-failed.html?order=' . $order['id'],
        ];
        if ($cust['email']) $attrs['billing'] = ['name' => $cust['name'], 'email' => $cust['email']];

        try {
            $s = paymongo('POST', '/checkout_sessions', ['data' => ['attributes' => $attrs]]);
        } catch (Throwable $e) {
            $pdo->prepare("UPDATE orders SET status='cancelled' WHERE id=?")->execute([$order['id']]);
            throw $e;
        }

        $pdo->prepare('UPDATE orders SET paymongo_session_id=? WHERE id=?')->execute([$s['data']['id'], $order['id']]);
        jsonOut(['orderId' => $order['id'], 'checkoutUrl' => $s['data']['attributes']['checkout_url']]);
    }

    // payment-success.html asks this. For a waiting GCash order we ask PayMongo directly,
    // so it works even without the webhook.
    if ($action === 'order') {
        $q = $pdo->prepare('SELECT * FROM orders WHERE id=? AND customer_id=?');
        $q->execute([$_GET['id'] ?? '', $cust['id']]);
        $o = $q->fetch();
        if (!$o) jsonOut(['error' => 'Order not found.'], 404);

        if ($o['status'] === 'pending_payment' && $o['paymongo_session_id']) {
            try {
                $s = paymongo('GET', '/checkout_sessions/' . urlencode($o['paymongo_session_id']));
                foreach ($s['data']['attributes']['payments'] ?? [] as $p) {
                    if (($p['attributes']['status'] ?? '') === 'paid') { markPaid($pdo, $o['id']); $o['status'] = 'paid'; break; }
                }
            } catch (Throwable $e) { error_log('Verify error: ' . $e->getMessage()); }
        }
        jsonOut(['id' => $o['id'], 'method' => $o['method'], 'status' => $o['status'], 'total' => (float)$o['total']]);
    }

    jsonOut(['error' => 'Unknown action'], 400);

} catch (UserError $e) {
    jsonOut(['error' => $e->getMessage()], 400);
} catch (Throwable $e) {
    error_log('pay_api error: ' . $e->getMessage());
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonOut(['error' => 'Something went wrong. Please try again.'], 500);
}
