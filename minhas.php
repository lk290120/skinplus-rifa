<?php
require __DIR__ . '/inc/layout.php';
start_session(); $u = exigir_login(); expirar_pedidos();
$rs = all("SELECT r.*, COUNT(c.id) AS n FROM cotas c JOIN rifas r ON r.id = c.rifa_id WHERE c.user_id = ? GROUP BY r.id ORDER BY r.id DESC", [$u['id']]);
$pend = all("SELECT p.*, r.titulo FROM pedidos p JOIN rifas r ON r.id = p.rifa_id WHERE p.user_id = ? AND p.status = 'pendente' AND p.expira_em > ? ORDER BY p.id DESC", [$u['id'], now()]);
$reemb = all("SELECT p.*, r.titulo FROM pedidos p JOIN rifas r ON r.id = p.rifa_id WHERE p.user_id = ? AND p.status IN ('reembolsar','reembolsado') ORDER BY p.id DESC", [$u['id']]);
cabecalho('Minhas cotas');
?>
<h1>Minhas cotas</h1>
<?php foreach ($pend as $p): ?><p class="aviso ok">Pagamento pendente: <?= (int)$p['qtd'] ?> cota(s) de <?= e($p['titulo']) ?> — <a href="pedido.php?id=<?= (int)$p['id'] ?>">abrir o Pix</a></p><?php endforeach; ?>
<?php foreach ($reemb as $p): ?><p class="aviso <?= $p['status'] === 'reembolsado' ? 'ok' : 'erro' ?>"><?= e($p['titulo']) ?>: <?= e($p['nota']) ?> <?= $p['status'] === 'reembolsado' ? '(devolvido)' : '(devolução em andamento)' ?></p><?php endforeach; ?>
<?php if (!$rs): ?><p class="vazio">Você ainda não tem cotas. <a href="index.php">Ver rifas</a></p><?php endif; ?>
<div class="grade pequena">
<?php foreach ($rs as $r): $ganhou = $r['vencedor_user_id'] == $u['id']; ?>
  <a class="card-rifa<?= $ganhou ? ' ganhou' : '' ?>" href="rifa.php?id=<?= (int)$r['id'] ?>">
    <div class="img"><img src="<?= e(rifa_img($r)) ?>" alt="" loading="lazy"></div>
    <h2><?= e($r['titulo']) ?></h2>
    <p class="small"><?= (int)$r['n'] ?> cota(s) · <?= $r['status'] === 'sorteada' ? ($ganhou ? '<b>Você ganhou!</b>' : 'sorteada') : 'em andamento' ?></p>
  </a>
<?php endforeach; ?>
</div>
<?php rodape();
