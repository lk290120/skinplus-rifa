<?php
require __DIR__ . '/inc/layout.php';
start_session(); $u = exigir_login(); expirar_pedidos();
$p = one('SELECT p.*, r.titulo, r.id AS rid FROM pedidos p JOIN rifas r ON r.id = p.rifa_id WHERE p.id = ? AND p.user_id = ?', [(int)($_GET['id'] ?? 0), $u['id']]);
if (!$p) { http_response_code(404); cabecalho('Pedido'); echo '<p class="vazio">Pedido não encontrado.</p>'; rodape(); exit; }
if ($p['status'] === 'pendente' && $p['mp_payment_id']) { $novo = sincronizar_pagamento((string)$p['mp_payment_id']); if ($novo) $p['status'] = $novo['status']; }
cabecalho('Pagamento');
?>
<section class="pagto" data-pedido="<?= (int)$p['id'] ?>" data-status="<?= e($p['status']) ?>" data-expira="<?= e(date('c', strtotime($p['expira_em']))) ?>">
<?php if ($p['status'] === 'pago'): $ns = all('SELECT numero FROM cotas WHERE pedido_id = ? ORDER BY numero', [$p['id']]); ?>
  <h1>Pagamento confirmado!</h1>
  <p>Você comprou <b><?= (int)$p['qtd'] ?></b> cota(s) de <b><?= e($p['titulo']) ?></b>. Seus números:</p>
  <p class="numeros"><?php foreach ($ns as $n): ?><span><?= (int)$n['numero'] ?></span><?php endforeach; ?></p>
  <a class="btn" href="rifa.php?id=<?= (int)$p['rid'] ?>">Voltar à rifa</a>
<?php elseif ($p['status'] === 'reembolsar' || $p['status'] === 'reembolsado'): ?>
  <h1>Pagamento recebido</h1><p><?= e($p['nota']) ?></p><p class="muted">O valor será devolvido pelo Pix. Se precisar, fale com o suporte.</p><a class="btn" href="index.php">Ver rifas</a>
<?php elseif ($p['status'] === 'expirado'): ?>
  <h1>Pagamento expirado</h1><p class="muted">O tempo do Pix acabou e as cotas foram liberadas. Se você pagou agora há pouco, aguarde um minuto: a confirmação pode demorar.</p><a class="btn" href="rifa.php?id=<?= (int)$p['rid'] ?>">Tentar de novo</a>
<?php else: ?>
  <h1>Pague com Pix</h1>
  <p><?= (int)$p['qtd'] ?> cota(s) de <b><?= e($p['titulo']) ?></b> · <b><?= brl((int)$p['valor_centavos']) ?></b></p>
  <?php if ($p['pix_qr']): ?><img class="qr" src="data:image/png;base64,<?= e($p['pix_qr']) ?>" alt="QR Code do Pix" width="240" height="240"><?php endif; ?>
  <label for="pix">Pix copia e cola</label>
  <div class="copia"><input id="pix" readonly value="<?= e($p['pix_copia']) ?>"><button type="button" data-copiar="#pix">Copiar</button></div>
  <p class="small muted">Abra o app do seu banco, escolha Pix e leia o QR ou cole o código. Esta página confirma sozinha quando o pagamento cair. Válido por <span data-timer>15:00</span>.</p>
<?php endif; ?>
</section>
<?php rodape();
