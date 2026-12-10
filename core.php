<?php
declare(strict_types=1);
/* Núcleo do site de rifa: banco (SQLite), sessão, Steam, Mercado Pago (Pix) e regras da rifa. */
date_default_timezone_set('America/Sao_Paulo');
const APP_ROOT = __DIR__ . '/..';
const PEDIDO_MIN_EXPIRA = 15;   // minutos que o Pix fica válido (e a reserva das cotas)

/* ---------- banco ---------- */
function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    if (!is_dir(APP_ROOT . '/data')) mkdir(APP_ROOT . '/data', 0750, true);
    $pdo = new PDO('sqlite:' . APP_ROOT . '/data/rifa.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA journal_mode = WAL; PRAGMA foreign_keys = ON; PRAGMA busy_timeout = 8000;');
    schema($pdo);
    return $pdo;
}
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function one(string $sql, array $p = []): ?array { $r = q($sql, $p)->fetch(); return $r ?: null; }
function all(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function val(string $sql, array $p = []) { $r = q($sql, $p)->fetch(PDO::FETCH_NUM); return $r ? $r[0] : null; }
function now(): string { return date('Y-m-d H:i:s'); }

function schema(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT NOT NULL DEFAULT '')");
    if (($pdo->query("SELECT v FROM settings WHERE k = 'schema'")->fetchColumn() ?: '') === '2') return;
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY AUTOINCREMENT, steamid TEXT NOT NULL UNIQUE, nome TEXT, avatar TEXT,
        is_admin INTEGER NOT NULL DEFAULT 0, criado_em TEXT NOT NULL, ultimo_login TEXT);
    CREATE TABLE IF NOT EXISTS rifas (id INTEGER PRIMARY KEY AUTOINCREMENT, titulo TEXT NOT NULL, desgaste TEXT NOT NULL DEFAULT '', imagem TEXT NOT NULL DEFAULT '',
        preco_centavos INTEGER NOT NULL, total_cotas INTEGER NOT NULL, min_cotas INTEGER NOT NULL DEFAULT 1, max_cotas INTEGER NOT NULL,
        status TEXT NOT NULL DEFAULT 'aberta',           -- aberta | sorteada | cancelada
        seed TEXT NOT NULL, seed_hash TEXT NOT NULL, entropia TEXT, vencedor_user_id INTEGER, vencedor_numero INTEGER,
        entregue INTEGER NOT NULL DEFAULT 0, criado_em TEXT NOT NULL, sorteada_em TEXT);
    CREATE TABLE IF NOT EXISTS pedidos (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, rifa_id INTEGER NOT NULL, qtd INTEGER NOT NULL,
        valor_centavos INTEGER NOT NULL,
        status TEXT NOT NULL DEFAULT 'pendente',          -- pendente | pago | expirado | reembolsar | reembolsado
        mp_payment_id TEXT, pix_copia TEXT, pix_qr TEXT, nota TEXT, criado_em TEXT NOT NULL, expira_em TEXT NOT NULL, pago_em TEXT, checado_em TEXT);
    CREATE TABLE IF NOT EXISTS cotas (id INTEGER PRIMARY KEY AUTOINCREMENT, rifa_id INTEGER NOT NULL, numero INTEGER NOT NULL, user_id INTEGER NOT NULL, pedido_id INTEGER NOT NULL,
        UNIQUE (rifa_id, numero));
    CREATE INDEX IF NOT EXISTS i_cotas_user ON cotas (rifa_id, user_id);
    CREATE INDEX IF NOT EXISTS i_pedidos_user ON pedidos (user_id, status);
    CREATE UNIQUE INDEX IF NOT EXISTS u_pedidos_mp ON pedidos (mp_payment_id) WHERE mp_payment_id IS NOT NULL;
    ");
    foreach (['nome_real TEXT', 'whatsapp TEXT', 'trade_link TEXT', 'perfil_ok INTEGER NOT NULL DEFAULT 0'] as $col) {
        try { $pdo->exec('ALTER TABLE users ADD COLUMN ' . $col); } catch (PDOException $e) { /* já existe */ }
    }
    $pdo->exec("INSERT OR REPLACE INTO settings (k, v) VALUES ('schema', '2')");
}
function setting(string $k, string $def = ''): string { $v = val('SELECT v FROM settings WHERE k = ?', [$k]); return $v === null ? $def : (string)$v; }
function set_setting(string $k, string $v): void { q('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v', [$k, $v]); }

/* ---------- web ---------- */
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function redirect(string $url): never { header('Location: ' . $url); exit; }
function brl(int $centavos): string { return 'R$ ' . number_format($centavos / 100, 2, ',', '.'); }
function https_on(): bool { return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'); }
function base_url(): string { return (https_on() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'rifa.skinpluscs.com.br'); }

function start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_name('rifa');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => https_on(), 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
}
function security_headers(): void {
    header('X-Content-Type-Options: nosniff'); header('X-Frame-Options: DENY'); header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' https: data:; style-src 'self' 'unsafe-inline'; script-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self' https://steamcommunity.com");
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf'] ?? '') . '">'; }
function csrf_ok(): bool { return hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? '')); }
function flash(?string $msg = null, string $tipo = 'ok'): ?array {
    if ($msg !== null) { $_SESSION['flash'] = [$msg, $tipo]; return null; }
    $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f;
}
function me(): ?array {
    static $u = false;
    if ($u === false) $u = !empty($_SESSION['uid']) ? one('SELECT * FROM users WHERE id = ?', [(int)$_SESSION['uid']]) : null;
    return $u;
}
function exigir_login(): array { if (!($u = me())) { $_SESSION['volta'] = $_SERVER['REQUEST_URI'] ?? '/'; redirect('login.php'); } return $u; }
function exigir_perfil(): array { $u = exigir_login(); if (!$u['perfil_ok']) { $_SESSION['volta'] = $_SERVER['REQUEST_URI'] ?? '/'; redirect('perfil.php?primeiro=1'); } return $u; }
/** Normaliza WhatsApp do Brasil: devolve só dígitos com 55 (12 ou 13 dígitos) ou '' se inválido */
function whatsapp_normal(string $t): string {
    $d = preg_replace('/\D/', '', $t);
    if (str_starts_with($d, '55') && strlen($d) >= 12) $d = substr($d, 2);
    return preg_match('/^[1-9]\d9?\d{8}$/', $d) && in_array(strlen($d), [10, 11], true) ? '55' . $d : '';
}
function whatsapp_fmt(string $w): string { return strlen($w) === 13 ? '+55 (' . substr($w, 2, 2) . ') ' . substr($w, 4, 5) . '-' . substr($w, 9) : (strlen($w) === 12 ? '+55 (' . substr($w, 2, 2) . ') ' . substr($w, 4, 4) . '-' . substr($w, 8) : $w); }
/** Trade link da Steam; o "partner" precisa ser da própria conta (steamid64 - 76561197960265728). Devolve o link limpo ou '' */
function trade_link_ok(string $t, string $steamid): string {
    $t = trim($t);
    if (!preg_match('#^https://steamcommunity\.com/tradeoffer/new/\?partner=(\d{1,10})&token=([A-Za-z0-9_-]{6,16})$#', $t, $m)) return '';
    return ((int)$m[1] === (int)$steamid - 76561197960265728) ? $t : '';
}
function exigir_admin(): array { $u = exigir_login(); if (!$u['is_admin']) { http_response_code(403); exit('Acesso negado.'); } return $u; }

function http_request(string $url, array $headers = [], ?string $body = null, int $timeout = 20, string $metodo = ''): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_USERAGENT => 'Mozilla/5.0 rifa.skinpluscs.com.br', CURLOPT_HTTPHEADER => $headers]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    if ($metodo !== '') curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $metodo);
    $r = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    return ['code' => $code, 'body' => is_string($r) ? $r : '', 'error' => $err];
}

/* ---------- Steam ---------- */
function steam_perfil(string $steamid): array {
    $r = http_request('https://steamcommunity.com/profiles/' . $steamid . '/?xml=1', [], null, 10);
    $nome = null; $avatar = null;
    if ($r['code'] === 200 && $r['body']) {
        if (preg_match('#<steamID><!\[CDATA\[(.*?)\]\]></steamID>#s', $r['body'], $m)) $nome = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
        if (preg_match('#<avatarMedium><!\[CDATA\[(.*?)\]\]></avatarMedium>#s', $r['body'], $m) && str_starts_with($m[1], 'https://')) $avatar = $m[1];
    }
    return ['nome' => $nome, 'avatar' => $avatar];
}
/** Cria/atualiza o usuário. O primeiro a entrar, enquanto não existe admin, vira admin (use logo após publicar). */
function entrar_com_steamid(string $steamid): int {
    $perfil = steam_perfil($steamid);
    $adm = preg_replace('/\D/', '', setting('admin_steamid', ''));
    $u = one('SELECT * FROM users WHERE steamid = ?', [$steamid]);
    if ($u) {
        q('UPDATE users SET ultimo_login = ?, nome = COALESCE(?, nome), avatar = COALESCE(?, avatar) WHERE id = ?', [now(), $perfil['nome'], $perfil['avatar'], $u['id']]);
        if ($adm !== '' && $steamid === $adm && !$u['is_admin']) q('UPDATE users SET is_admin = 1 WHERE id = ?', [$u['id']]);
        return (int)$u['id'];
    }
    $sem_admin = (int)val('SELECT COUNT(*) FROM users WHERE is_admin = 1') === 0;
    $vira = $adm !== '' ? $steamid === $adm : $sem_admin;
    q('INSERT INTO users (steamid, nome, avatar, is_admin, criado_em, ultimo_login) VALUES (?,?,?,?,?,?)', [$steamid, $perfil['nome'] ?? ('Jogador ' . substr($steamid, -4)), $perfil['avatar'], $vira ? 1 : 0, now(), now()]);
    return (int)db()->lastInsertId();
}

/* ---------- Mercado Pago (Pix) ---------- */
function mp_fake(): bool { return PHP_SAPI === 'cli-server' && getenv('RIFA_MP_FAKE') === '1'; }
function mp_token(): string { return trim(setting('mp_access_token', '')); }
function mp_req(string $metodo, string $caminho, ?array $corpo = null, array $extra = []): array {
    if (mp_fake()) return mp_fake_req($metodo, $caminho, $corpo);
    $h = ['Authorization: Bearer ' . mp_token(), 'Content-Type: application/json', 'Accept: application/json'];
    foreach ($extra as $x) $h[] = $x;
    $sp = null; $json = null;
    if ($corpo !== null) { $sp = ini_set('serialize_precision', '-1'); $json = json_encode($corpo, JSON_UNESCAPED_UNICODE); if ($sp !== false) ini_set('serialize_precision', $sp); }
    $r = http_request('https://api.mercadopago.com' . $caminho, $h, $json, 25, $metodo);
    $j = json_decode($r['body'], true);
    if ($r['code'] >= 400 || !is_array($j)) error_log("mercadopago $metodo $caminho HTTP {$r['code']}: " . mb_substr($r['body'], 0, 300));
    return [$r['code'], is_array($j) ? $j : []];
}
/** Simulação só para testes locais (RIFA_MP_FAKE=1 no servidor embutido do PHP) */
function mp_fake_req(string $metodo, string $caminho, ?array $corpo): array {
    if ($metodo === 'POST' && $caminho === '/v1/payments') {
        $id = random_int(100000000, 999999999); set_setting('fake_pay_' . $id, json_encode($corpo));
        return [201, ['id' => $id, 'status' => 'pending', 'point_of_interaction' => ['transaction_data' => ['qr_code' => '00020126FAKEPIX' . $id, 'qr_code_base64' => 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==']]]];
    }
    if ($metodo === 'GET' && preg_match('#^/v1/payments/(\d+)$#', $caminho, $m)) {
        $c = json_decode(setting('fake_pay_' . $m[1], 'null'), true);
        if (!$c) return [404, []];
        return [200, ['id' => (int)$m[1], 'status' => setting('fake_ok_' . $m[1]) === '1' ? 'approved' : 'pending', 'transaction_amount' => $c['transaction_amount'], 'external_reference' => $c['external_reference']]];
    }
    return [404, []];
}

/** Cria o pedido (reserva as cotas por PEDIDO_MIN_EXPIRA min) e gera o Pix. Devolve ['ok'=>bool, 'erro'=>?, 'pedido'=>id] */
function criar_pedido(array $u, array $rifa, int $qtd): array {
    if (empty($u['perfil_ok'])) return ['ok' => false, 'erro' => 'Complete seu cadastro (nome, WhatsApp e trade link) antes de comprar.'];
    if (!mp_fake() && mp_token() === '') return ['ok' => false, 'erro' => 'O pagamento ainda não foi configurado. Fale com o administrador.'];
    $pdo = db();
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $r = one('SELECT * FROM rifas WHERE id = ?', [$rifa['id']]);
        if (!$r || $r['status'] !== 'aberta') throw new RuntimeException('Esta rifa não está aberta.');
        expirar_pedidos();
        $livre = cotas_livres($r);
        $meus = (int)val('SELECT COALESCE(SUM(qtd),0) FROM pedidos WHERE user_id = ? AND rifa_id = ? AND (status = \'pago\' OR (status = \'pendente\' AND expira_em > ?))', [$u['id'], $r['id'], now()]);
        $pode = (int)$r['max_cotas'] - $meus;
        if ($pode <= 0) throw new RuntimeException('Você já atingiu o máximo de ' . $r['max_cotas'] . ' cotas nesta rifa.');
        if ($livre <= 0) throw new RuntimeException('Todas as cotas já foram reservadas ou vendidas.');
        $minimo = min((int)$r['min_cotas'], $livre);
        if ($qtd < $minimo) throw new RuntimeException('A compra mínima é de ' . $minimo . ' cota(s).');
        if ($qtd > $pode) throw new RuntimeException('Você pode comprar no máximo mais ' . $pode . ' cota(s) nesta rifa.');
        if ($qtd > $livre) throw new RuntimeException('Só restam ' . $livre . ' cota(s) disponíveis.');
        if ((int)val('SELECT COUNT(*) FROM pedidos WHERE user_id = ? AND status = \'pendente\' AND expira_em > ?', [$u['id'], now()]) >= 3)
            throw new RuntimeException('Você tem pagamentos pendentes demais. Pague ou aguarde expirarem (' . PEDIDO_MIN_EXPIRA . ' min).');
        $valor = $qtd * (int)$r['preco_centavos'];
        q('INSERT INTO pedidos (user_id, rifa_id, qtd, valor_centavos, status, criado_em, expira_em) VALUES (?,?,?,?,\'pendente\',?,?)',
          [$u['id'], $r['id'], $qtd, $valor, now(), date('Y-m-d H:i:s', time() + PEDIDO_MIN_EXPIRA * 60)]);
        $pid = (int)$pdo->lastInsertId();
        $pdo->exec('COMMIT');
    } catch (Throwable $ex) { $pdo->exec('ROLLBACK'); return ['ok' => false, 'erro' => $ex->getMessage()]; }

    $exp = (new DateTime('+' . PEDIDO_MIN_EXPIRA . ' minutes', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d\TH:i:s.vP');
    [$c, $j] = mp_req('POST', '/v1/payments', [
        'transaction_amount' => round($valor / 100, 2), 'description' => 'Rifa #' . $r['id'] . ' - ' . mb_substr($r['titulo'], 0, 60) . ' (' . $qtd . ' cotas)',
        'payment_method_id' => 'pix', 'external_reference' => 'rf' . $pid, 'date_of_expiration' => $exp,
        'notification_url' => base_url() . '/webhook.php',
        'payer' => ['email' => $u['steamid'] . '@rifa.skinpluscs.com.br', 'first_name' => mb_substr((string)$u['nome'], 0, 40) ?: 'Jogador'],
    ], ['X-Idempotency-Key: rifa-pedido-' . $pid]);
    $td = $j['point_of_interaction']['transaction_data'] ?? [];
    if (!in_array($c, [200, 201], true) || empty($j['id']) || empty($td['qr_code'])) {
        q("UPDATE pedidos SET status = 'expirado', nota = ? WHERE id = ?", ['Falha ao gerar o Pix (HTTP ' . $c . ')', $pid]);
        $det = trim((string)($j['message'] ?? '') . ' ' . implode('; ', array_map(fn($x) => is_array($x) ? ($x['description'] ?? '') : '', (array)($j['cause'] ?? []))));
        error_log('rifa pix: ' . $det);
        return ['ok' => false, 'erro' => 'Não consegui gerar o Pix agora. Tente de novo em instantes.' . (!empty($u['is_admin']) ? ' [admin: HTTP ' . $c . ' ' . mb_substr($det, 0, 200) . ']' : '')];
    }
    q('UPDATE pedidos SET mp_payment_id = ?, pix_copia = ?, pix_qr = ? WHERE id = ?', [(string)$j['id'], $td['qr_code'], $td['qr_code_base64'] ?? '', $pid]);
    return ['ok' => true, 'pedido' => $pid];
}

function expirar_pedidos(): void { q("UPDATE pedidos SET status = 'expirado' WHERE status = 'pendente' AND expira_em <= ?", [date('Y-m-d H:i:s', time() - 120)]); }   // 2 min de folga para o Pix pago no limite
function cotas_vendidas(int $rifa_id): int { return (int)val('SELECT COUNT(*) FROM cotas WHERE rifa_id = ?', [$rifa_id]); }
function cotas_livres(array $r): int {
    $reservadas = (int)val("SELECT COALESCE(SUM(qtd),0) FROM pedidos WHERE rifa_id = ? AND status = 'pendente' AND expira_em > ?", [$r['id'], now()]);
    return max(0, (int)$r['total_cotas'] - cotas_vendidas((int)$r['id']) - $reservadas);
}

/** Confirma o pagamento do pedido (idempotente): sorteia os números, e se esgotou, faz o sorteio. */
function confirmar_pedido(int $pedido_id, string $mp_id, float $valor_pago): bool {
    $pdo = db();
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $p = one('SELECT * FROM pedidos WHERE id = ?', [$pedido_id]);
        if (!$p || $p['status'] === 'pago' || $p['status'] === 'reembolsar' || $p['status'] === 'reembolsado') { $pdo->exec('ROLLBACK'); return $p ? $p['status'] === 'pago' : false; }
        if ((string)$p['mp_payment_id'] !== $mp_id || abs($valor_pago * 100 - (int)$p['valor_centavos']) > 1) {
            q("UPDATE pedidos SET nota = 'Pagamento com valor/identificação diferente: confira no Mercado Pago' WHERE id = ?", [$pedido_id]);
            $pdo->exec('COMMIT'); return false;
        }
        $r = one('SELECT * FROM rifas WHERE id = ?', [$p['rifa_id']]);
        $usados = array_map('intval', array_column(all('SELECT numero FROM cotas WHERE rifa_id = ?', [$r['id']]), 'numero'));
        $livres = array_values(array_diff(range(1, (int)$r['total_cotas']), $usados));
        $dar = ($r['status'] === 'aberta') ? min((int)$p['qtd'], count($livres)) : 0;
        if ($dar > 0) {
            for ($i = count($livres) - 1; $i > 0; $i--) { $j = random_int(0, $i); [$livres[$i], $livres[$j]] = [$livres[$j], $livres[$i]]; }
            $ins = db()->prepare('INSERT INTO cotas (rifa_id, numero, user_id, pedido_id) VALUES (?,?,?,?)');
            for ($i = 0; $i < $dar; $i++) $ins->execute([$r['id'], $livres[$i], $p['user_id'], $p['id']]);
        }
        if ($dar < (int)$p['qtd']) {
            q("UPDATE pedidos SET status = 'reembolsar', pago_em = ?, nota = ? WHERE id = ?", [now(), $dar === 0 ? 'Pago, mas a rifa já estava encerrada ou esgotada: reembolsar tudo.' : 'Pago, mas só havia ' . $dar . ' cota(s): reembolsar a diferença de ' . brl(((int)$p['qtd'] - $dar) * (int)$r['preco_centavos']) . '.', $p['id']]);
        } else q("UPDATE pedidos SET status = 'pago', pago_em = ? WHERE id = ?", [now(), $p['id']]);
        if ($dar > 0 && cotas_vendidas((int)$r['id']) >= (int)$r['total_cotas']) sortear((int)$r['id'], $mp_id);
        $pdo->exec('COMMIT');
        return $dar > 0;
    } catch (Throwable $ex) { $pdo->exec('ROLLBACK'); error_log('confirmar_pedido: ' . $ex->getMessage()); return false; }
}

/* ---------- sorteio verificável ----------
   Ao criar a rifa guardamos seed (secreta) e publicamos sha256(seed). Quando a última cota é paga, o número vencedor é
   1 + (HMAC-SHA256(seed, "<id do último pagamento no Mercado Pago>:<total de cotas>") em 60 bits) mod total.
   Depois do sorteio a seed é revelada: qualquer pessoa confere o hash e refaz a conta. O operador não controla o id do último pagamento. */
function numero_vencedor(string $seed, string $entropia, int $total): int {
    $h = hash_hmac('sha256', $entropia . ':' . $total, $seed);
    return (int)(hexdec(substr($h, 0, 15)) % $total) + 1;
}
function sortear(int $rifa_id, string $entropia): void {
    $r = one('SELECT * FROM rifas WHERE id = ?', [$rifa_id]);
    $n = numero_vencedor($r['seed'], $entropia, (int)$r['total_cotas']);
    $c = one('SELECT user_id FROM cotas WHERE rifa_id = ? AND numero = ?', [$rifa_id, $n]);
    q("UPDATE rifas SET status = 'sorteada', entropia = ?, vencedor_numero = ?, vencedor_user_id = ?, sorteada_em = ? WHERE id = ?", [$entropia, $n, $c['user_id'], now(), $rifa_id]);
}

/** Consulta o pagamento no Mercado Pago e, se aprovado, confirma o pedido. Devolve o status final do pedido. */
function sincronizar_pagamento(string $mp_id): ?array {
    [$c, $j] = mp_req('GET', '/v1/payments/' . rawurlencode($mp_id));
    if ($c !== 200 || empty($j['id']) || !preg_match('/^rf(\d+)$/', (string)($j['external_reference'] ?? ''), $m)) return null;
    $pid = (int)$m[1];
    if (($j['status'] ?? '') === 'approved') confirmar_pedido($pid, (string)$j['id'], (float)($j['transaction_amount'] ?? 0));
    return one('SELECT * FROM pedidos WHERE id = ?', [$pid]);
}
function mp_assinatura_ok(string $dataId): bool {
    $seg = trim(setting('mp_webhook_secret', ''));
    if ($seg === '') return true;   // sem chave: a segurança é reconsultar o pagamento na API do Mercado Pago
    $sig = (string)($_SERVER['HTTP_X_SIGNATURE'] ?? ''); $rid = (string)($_SERVER['HTTP_X_REQUEST_ID'] ?? ''); $ts = ''; $v1 = '';
    foreach (explode(',', $sig) as $p) { [$k, $v] = array_pad(explode('=', trim($p), 2), 2, ''); if ($k === 'ts') $ts = $v; if ($k === 'v1') $v1 = $v; }
    if ($ts === '' || $v1 === '') return false;
    return hash_equals(hash_hmac('sha256', 'id:' . strtolower($dataId) . ';request-id:' . $rid . ';ts:' . $ts . ';', $seg), $v1);
}

function nova_seed(): array { $s = bin2hex(random_bytes(16)); return [$s, hash('sha256', $s)]; }
function rifa_img(array $r): string { return preg_match('#^https://#', (string)$r['imagem']) ? $r['imagem'] : 'assets/sem-imagem.svg'; }
