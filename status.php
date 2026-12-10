<?php
require __DIR__ . '/inc/core.php';
start_session();
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
$u = me(); if (!$u) { echo json_encode(['status' => 'login']); exit; }
$p = one('SELECT * FROM pedidos WHERE id = ? AND user_id = ?', [(int)($_GET['id'] ?? 0), $u['id']]);
if (!$p) { echo json_encode(['status' => 'nao']); exit; }
if ($p['status'] === 'pendente' && $p['mp_payment_id'] && (!$p['checado_em'] || strtotime($p['checado_em']) < time() - 3)) {
    q('UPDATE pedidos SET checado_em = ? WHERE id = ?', [now(), $p['id']]);
    $novo = sincronizar_pagamento((string)$p['mp_payment_id']); if ($novo) $p = $novo;
}
echo json_encode(['status' => $p['status']]);
