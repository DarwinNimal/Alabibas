<?php
// Customer side. A customer can only ever read/write THEIR OWN conversation.
require __DIR__ . '/db.php';
require __DIR__ . '/mailer.php';   // trackSteps()
$me = currentCustomer();
if (!$me) jsonOut(['error' => 'Please log in to chat'], 401);
$a = $_GET['action'] ?? '';
if ($a === 'messages') {
    $q = $pdo->prepare('SELECT id, sender, text FROM chat_messages WHERE customer_id=? AND id>? ORDER BY id');
    $q->execute([$me['id'], (int)($_GET['after'] ?? 0)]);
    jsonOut($q->fetchAll());
}
// Most recent real order of this customer (for the pinned bar at the top of the chat)
if ($a === 'latest_order') {
    try {
        // MySQL PROCEDURE: get_customer_orders (newest first)
        $q = $pdo->prepare('CALL get_customer_orders(?)');
        $q->execute([$me['id']]);
        $rows = $q->fetchAll();
        $q->closeCursor();
        $o = null;
        foreach ($rows as $row) {
            if (in_array($row['status'], ['pending_payment', 'cancelled'])) continue;
            $t = $pdo->prepare('SELECT id, track_token FROM orders WHERE id=?');
            $t->execute([$row['id']]);
            $o = $t->fetch();
            break;
        }
        if (!$o || !$o['track_token']) jsonOut([]);
        $label = '';
        try {
            $s = $pdo->prepare('SELECT step FROM order_tracking WHERE order_id=? ORDER BY id DESC LIMIT 1');
            $s->execute([$o['id']]);
            $step = $s->fetchColumn(); $labels = trackSteps();
            if ($step) $label = $labels[$step] ?? $step;
        } catch (Throwable $e) {}
        jsonOut(['id' => $o['id'], 'token' => $o['track_token'], 'step' => $label, 'items' => orderItemsSummary($pdo, $o['id'])]);
    } catch (Throwable $e) { jsonOut([]); }   // orders table doesn't exist yet
}
if ($a === 'send') {
    $t = cleanText(body()['text'] ?? ''); if ($t === '') jsonOut(['error' => 'Empty message'], 400);
    if (preg_match('/^\s*\[\[order:/i', $t)) jsonOut(['error' => 'Message could not be sent.'], 400);   // only the shop posts order cards
    $pdo->prepare("INSERT INTO chat_messages(customer_id,customer_name,sender,text) VALUES(?,?, 'customer', ?)")->execute([$me['id'], $me['name'], $t]);
    jsonOut(['ok' => true]);
}
jsonOut(['error' => 'Unknown action'], 400);
