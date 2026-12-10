<?php
/* Aviso do Mercado Pago: nunca confiamos no corpo, só reconsultamos o pagamento na API. */
require __DIR__ . '/inc/core.php';
$raw = (string)file_get_contents('php://input'); $j = json_decode($raw, true);
$id = (string)($j['data']['id'] ?? $_GET['data_id'] ?? $_GET['id'] ?? '');
$tipo = (string)($j['type'] ?? $j['topic'] ?? $_GET['type'] ?? $_GET['topic'] ?? '');
http_response_code(200);
if ($tipo === 'payment' && preg_match('/^\d{5,20}$/', $id) && mp_assinatura_ok($id)) { try { sincronizar_pagamento($id); } catch (Throwable $e) { error_log('webhook: ' . $e->getMessage()); } }
echo 'ok';
