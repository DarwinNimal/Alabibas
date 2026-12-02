<?php
// Chat photos and GIFs.
//   POST ?action=upload   save a photo (customer: into their own chat; admin: send "cid" = the customer)
//   GET  ?action=img&id=  show a photo (only the customer it belongs to, or the admin)
//   GET  ?action=gifs&q=  GIF search through GIPHY (needs GIPHY_API_KEY in Railway Variables)
require __DIR__ . '/db.php';

$pdo->exec("CREATE TABLE IF NOT EXISTS chat_images(
    id INT AUTO_INCREMENT PRIMARY KEY, customer_id VARCHAR(64) NOT NULL, mime VARCHAR(40) NOT NULL,
    data LONGBLOB NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX(customer_id))");

$isAdmin = !empty($_SESSION['admin']);
$cust = currentCustomer();
if (!$isAdmin && !$cust) jsonOut(['error' => 'Please log in to chat'], 401);
$a = $_GET['action'] ?? '';

if ($a === 'upload' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $f = $_FILES['file'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 2 * 1024 * 1024)
        jsonOut(['error' => 'The photo could not be uploaded. Please use an image under 2 MB.'], 400);

    $data = file_get_contents($f['tmp_name']);
    $info = @getimagesizefromstring($data);               // checks the real file type, not the file name
    if (!$info || !in_array($info['mime'], ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true))
        jsonOut(['error' => 'Only JPG, PNG, GIF or WEBP photos are allowed.'], 400);

    $cid = (string)($_POST['cid'] ?? '');
    if ($isAdmin && $cid !== '') { /* admin sending into a customer's chat */ }
    elseif ($cust) $cid = (string)$cust['id'];
    else jsonOut(['error' => 'Select a customer first.'], 400);

    $pdo->prepare('INSERT INTO chat_images(customer_id,mime,data) VALUES(?,?,?)')->execute([$cid, $info['mime'], $data]);
    jsonOut(['id' => (int)$pdo->lastInsertId()]);
}

if ($a === 'img') {
    $q = $pdo->prepare('SELECT customer_id, mime, data FROM chat_images WHERE id=?');
    $q->execute([(int)($_GET['id'] ?? 0)]);
    $r = $q->fetch();
    if (!$r || !($isAdmin || ($cust && (string)$r['customer_id'] === (string)$cust['id']))) { http_response_code(404); exit; }
    header('Content-Type: ' . $r['mime']);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=86400');
    header('Content-Length: ' . strlen($r['data']));
    echo $r['data'];
    exit;
}

if ($a === 'gifs') {
    $key = getenv('GIPHY_API_KEY');
    if (!$key) jsonOut(['error' => 'GIF search is not set up yet.'], 503);
    $q = trim((string)($_GET['q'] ?? ''));
    $params = ['api_key' => $key, 'limit' => 24, 'rating' => 'g'];
    if ($q !== '') { $params['q'] = mb_substr($q, 0, 50); $endpoint = 'search'; } else { $endpoint = 'trending'; }

    $ch = curl_init('https://api.giphy.com/v1/gifs/' . $endpoint . '?' . http_build_query($params));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $j = json_decode((string)$res, true);
    if ($code !== 200 || !isset($j['data'])) jsonOut(['error' => 'GIFs are not available right now.'], 502);

    $ok = function ($u) { $h = parse_url((string)$u, PHP_URL_HOST); return $h && preg_match('/(^|\.)giphy\.com$/', $h) && strpos($u, 'https://') === 0; };
    $out = [];
    foreach ($j['data'] as $g) {
        $img = $g['images'] ?? [];
        $url = $img['fixed_height']['url'] ?? '';
        $pre = $img['fixed_height_small']['url'] ?? $url;
        if ($ok($url) && $ok($pre)) $out[] = ['url' => $url, 'preview' => $pre];
    }
    jsonOut($out);
}

jsonOut(['error' => 'Unknown action'], 400);
