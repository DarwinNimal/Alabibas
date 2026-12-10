<?php
require __DIR__ . '/db.php';
require __DIR__ . '/products_schema.php';
require __DIR__ . '/mailer.php';
ensureTrackingSchema($pdo);
if (empty($_SESSION['admin'])) jsonOut(['error' => 'Admin login required'], 401);
$a = $_GET['action'] ?? ''; $in = body();
$T = '`' . PRODUCTS_TABLE . '`'; $ID = '`' . COL_ID . '`'; $NM = '`' . COL_NAME . '`';
function ensureSalesLog($pdo) {   // manual / walk-in sales, so they show up in the daily view too
    $pdo->exec("CREATE TABLE IF NOT EXISTS sales_log(
        id INT AUTO_INCREMENT PRIMARY KEY, product_id INT NOT NULL, name VARCHAR(150) NOT NULL, qty INT NOT NULL,
        price DECIMAL(10,2) NOT NULL DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX(created_at))");
}
try {
switch ($a) {
case 'products':
    jsonOut($pdo->query("SELECT $ID id, $NM name, price, image, category, sizes, stock_type, quantity, sold_count FROM $T ORDER BY $ID DESC")->fetchAll());
case 'add_product':
    if (!trim($in['name'] ?? '')) jsonOut(['error' => 'Name is required'], 400);
    $pdo->prepare("INSERT INTO $T ($NM, category, price, image, sizes, stock_type, quantity) VALUES (?,?,?,?,?,?,?)")->execute([
        trim($in['name']), trim($in['category'] ?? '') ?: 'Other', max(0, (float)($in['price'] ?? 0)), trim($in['image'] ?? ''),
        trim($in['sizes'] ?? '') ?: 'Small,Medium,Large', ($in['stock_type'] ?? '') === 'unlimited' ? 'unlimited' : 'limited', max(0, (int)($in['quantity'] ?? 0))]);
    jsonOut(['ok' => true]);
case 'update_product':
    $set = []; $val = [];
    foreach (['name' => COL_NAME, 'category' => 'category', 'image' => 'image', 'sizes' => 'sizes'] as $k => $col)
        if (isset($in[$k])) { $set[] = "`$col`=?"; $val[] = trim($in[$k]); }
    if (isset($in['price'])) { $set[] = 'price=?'; $val[] = max(0, (float)$in['price']); }
    if (isset($in['stock_type'])) { $set[] = 'stock_type=?'; $val[] = $in['stock_type'] === 'unlimited' ? 'unlimited' : 'limited'; }
    if (isset($in['quantity'])) { $set[] = 'quantity=?'; $val[] = max(0, (int)$in['quantity']); }
    if ($set) { $val[] = (int)$in['id']; $pdo->prepare("UPDATE $T SET " . implode(',', $set) . " WHERE $ID=?")->execute($val); }
    jsonOut(['ok' => true]);
case 'delete_product':
    $pdo->prepare("DELETE FROM $T WHERE $ID=?")->execute([(int)$in['id']]);
    jsonOut(['ok' => true]);
case 'sold':   // atomic: can never oversell
    $q = max(1, (int)($in['qty'] ?? 1));
    $s = $pdo->prepare("UPDATE $T SET sold_count=sold_count+:a, quantity=IF(stock_type='unlimited',quantity,quantity-:b)
                        WHERE $ID=:id AND (stock_type='unlimited' OR quantity>=:c)");
    $s->execute([':a' => $q, ':b' => $q, ':c' => $q, ':id' => (int)$in['id']]);
    if (!$s->rowCount()) jsonOut(['error' => 'Not enough stock'], 400);
    ensureSalesLog($pdo);
    $p = $pdo->prepare("SELECT $NM n, price FROM $T WHERE $ID=?"); $p->execute([(int)$in['id']]); $p = $p->fetch();
    $pdo->prepare('INSERT INTO sales_log(product_id,name,qty,price) VALUES(?,?,?,?)')->execute([(int)$in['id'], $p['n'] ?? '', $q, (float)($p['price'] ?? 0)]);
    jsonOut(['ok' => true]);
case 'sales':   // daily sales: online + COD orders (auto) and manual "Record sale" entries, Philippine time
    $pdo->exec("SET time_zone='+08:00'");
    ensureSalesLog($pdo);
    $today = $pdo->query('SELECT CURDATE()')->fetchColumn();
    $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['date'] ?? '')) ? $_GET['date'] : $today;
    $lines = [];
    try {
        $lines = $pdo->query("SELECT DATE(COALESCE(o.paid_at, o.created_at)) d, o.id oid, oi.name, oi.qty, oi.price*oi.qty amt
            FROM order_items oi JOIN orders o ON o.id=oi.order_id
            WHERE o.stock_applied=1 AND o.status<>'cancelled' AND DATE(COALESCE(o.paid_at, o.created_at)) >= CURDATE() - INTERVAL 89 DAY")->fetchAll();
    } catch (Throwable $e) { /* orders table not created yet */ }
    $walk = $pdo->query("SELECT DATE(created_at) d, CONCAT('W', id) oid, name, qty, price*qty amt FROM sales_log WHERE DATE(created_at) >= CURDATE() - INTERVAL 89 DAY")->fetchAll();
    $days = []; $prod = [];
    foreach (array_merge($lines, $walk) as $r) {
        $d = $r['d'];
        if (!isset($days[$d])) $days[$d] = ['day' => $d, 'ids' => [], 'items' => 0, 'total' => 0.0];
        $days[$d]['ids'][$r['oid']] = 1; $days[$d]['items'] += (int)$r['qty']; $days[$d]['total'] += (float)$r['amt'];
        if ($d === $date) {
            if (!isset($prod[$r['name']])) $prod[$r['name']] = ['name' => $r['name'], 'qty' => 0, 'total' => 0.0];
            $prod[$r['name']]['qty'] += (int)$r['qty']; $prod[$r['name']]['total'] += (float)$r['amt'];
        }
    }
    krsort($days);
    $out = [];
    foreach ($days as $d) $out[] = ['day' => $d['day'], 'orders' => count($d['ids']), 'items' => $d['items'], 'total' => round($d['total'], 2)];
    $pick = function ($day) use ($out) { foreach ($out as $x) if ($x['day'] === $day) return $x; return ['day' => $day, 'orders' => 0, 'items' => 0, 'total' => 0]; };
    $prod = array_values($prod); usort($prod, function ($a, $b) { return $b['qty'] <=> $a['qty']; });
    jsonOut(['date' => $date, 'today' => $pick($today), 'selected' => $pick($date), 'days' => $out, 'products' => $prod]);
case 'orders':
    try {
        $rows = $pdo->query("SELECT o.id, o.customer_name, o.customer_email, o.method, o.status,
            o.total, o.created_at, o.track_token,
            (SELECT ot.step FROM order_tracking ot WHERE ot.order_id=o.id ORDER BY ot.id DESC LIMIT 1) latest_step,
            (SELECT ot.created_at FROM order_tracking ot WHERE ot.order_id=o.id ORDER BY ot.id DESC LIMIT 1) latest_update
            FROM orders o ORDER BY o.created_at DESC LIMIT 200")->fetchAll();
        foreach ($rows as &$r) {
            $r['items'] = orderItemsSummary($pdo, $r['id']);
            // MySQL FUNCTION: order_items_total
            $f = $pdo->prepare('SELECT order_items_total(?)');
            $f->execute([$r['id']]);
            $r['items'] .= ' (items total: PHP ' . number_format((float)$f->fetchColumn(), 2) . ')';
            $r['latest_label'] = trackSteps()[$r['latest_step'] ?? ''] ?? ($r['latest_step'] ?? 'Not started');
        }
        unset($r);
        jsonOut($rows);
    } catch (Throwable $e) {
        jsonOut(['error' => 'Orders are not available yet. Place a test order first.'], 400);
    }
case 'tracking_history':
    $orderId = trim((string)($_GET['order'] ?? ''));
    $q = $pdo->prepare('SELECT step, note, location, courier, courier_reference, UNIX_TIMESTAMP(created_at) ts FROM order_tracking WHERE order_id=? ORDER BY id DESC');
    $q->execute([$orderId]);
    $labels = trackSteps(); $events = [];
    foreach ($q->fetchAll() as $e) { $e['label'] = $labels[$e['step']] ?? $e['step']; $events[] = $e; }
    jsonOut($events);
case 'update_tracking':
    $orderId = trim((string)($in['order_id'] ?? ''));
    $step = trim((string)($in['step'] ?? ''));
    $steps = trackSteps();
    if ($orderId === '' || !isset($steps[$step])) jsonOut(['error' => 'Choose a valid order and tracking status.'], 400);
    $q = $pdo->prepare('SELECT id, customer_email, status FROM orders WHERE id=? LIMIT 1');
    $q->execute([$orderId]); $order = $q->fetch();
    if (!$order) jsonOut(['error' => 'Order not found.'], 404);
    if (in_array($order['status'], ['pending_payment', 'cancelled'], true))
        jsonOut(['error' => 'This order is not eligible for shipment tracking yet.'], 400);
    $rank = array_flip(array_keys($steps));
    $q = $pdo->prepare('SELECT step FROM order_tracking WHERE order_id=? ORDER BY id DESC LIMIT 1');
    $q->execute([$orderId]); $current = $q->fetchColumn();
    if ($current && isset($rank[$current]) && $rank[$step] < $rank[$current])
        jsonOut(['error' => 'Tracking cannot move backwards. Choose the current or a later status.'], 400);
    $meta = [
        'location' => $in['location'] ?? '',
        'courier' => $in['courier'] ?? '',
        'courier_reference' => $in['courier_reference'] ?? '',
    ];
    onStatusChanged($pdo, $orderId, $step, cleanText($in['note'] ?? ''), $meta);
    jsonOut(['ok' => true, 'message' => 'Tracking update saved.']);
case 'conversations':
    jsonOut($pdo->query("SELECT customer_id, MAX(customer_name) name, MAX(created_at) last_at,
        SUM(sender='customer' AND is_read=0) unread,
        (SELECT text FROM chat_messages m2 WHERE m2.customer_id=m.customer_id ORDER BY id DESC LIMIT 1) last_text
        FROM chat_messages m GROUP BY customer_id ORDER BY last_at DESC")->fetchAll());
case 'messages':
    $cid = (string)($_GET['cid'] ?? ''); $after = (int)($_GET['after'] ?? 0);
    $q = $pdo->prepare('SELECT id, sender, text FROM chat_messages WHERE customer_id=? AND id>? ORDER BY id'); $q->execute([$cid, $after]);
    $pdo->prepare("UPDATE chat_messages SET is_read=1 WHERE customer_id=? AND sender='customer'")->execute([$cid]);
    jsonOut($q->fetchAll());
case 'reply':
    $t = cleanText($in['text'] ?? ''); if ($t === '') jsonOut(['error' => 'Empty message'], 400);
    $pdo->prepare("INSERT INTO chat_messages(customer_id,sender,text) VALUES(?, 'admin', ?)")->execute([(string)$in['cid'], $t]);
    jsonOut(['ok' => true]);
}
jsonOut(['error' => 'Unknown action'], 400);
} catch (Throwable $e) { jsonOut(['error' => 'Database error: ' . $e->getMessage()], 500); }
