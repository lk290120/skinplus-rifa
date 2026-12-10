<?php
require __DIR__ . '/inc/layout.php';
start_session(); expirar_pedidos();
$r = one('SELECT * FROM rifas WHERE id = ?', [(int)($_GET['id'] ?? 0)]);
if (!$r || $r['status'] === 'cancelada') { http_response_code(404); cabecalho('Rifa não encontrada'); echo '<p class="vazio">Rifa não encontrada.</p>'; rodape(); exit; }
$u = me();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) { flash('Sessão expirada. Tente de novo.', 'erro'); redirect('rifa.php?id=' . $r['id']); }
    $u = exigir_perfil();
    $res = criar_pedido($u, $r, (int)($_POST['qtd'] ?? 0));
    if ($res['ok']) redirect('pedido.php?id=' . $res['pedido']);
    flash($res['erro'], 'erro'); redirect('rifa.php?id=' . $r['id']);
}
$vendidas = cotas_vendidas((int)$r['id']); $livres = cotas_livres($r);
$meus = $u ? all('SELECT numero FROM cotas WHERE rifa_id = ? AND user_id = ? ORDER BY numero', [$r['id'], $u['id']]) : [];
$part = all('SELECT u.nome, u.avatar, COUNT(*) AS n FROM cotas c JOIN users u ON u.id = c.user_id WHERE c.rifa_id = ? GROUP BY c.user_id ORDER BY n DESC LIMIT 30', [$r['id']]);
$npart = (int)val('SELECT COUNT(DISTINCT user_id) FROM cotas WHERE rifa_id = ?', [$r['id']]);
$venc = $r['vencedor_user_id'] ? one('SELECT nome, avatar, steamid FROM users WHERE id = ?', [$r['vencedor_user_id']]) : null;
$min = max(1, min((int)$r['min_cotas'], max(1, $livres))); $pode = max(0, (int)$r['max_cotas'] - count($meus));
cabecalho($r['titulo']);
?>
<div class="detalhe">
  <div class="img grande"><img src="<?= e(rifa_img($r)) ?>" alt="<?= e($r['titulo']) ?>"></div>
  <div class="info">
    <h1><?= e($r['titulo']) ?></h1>
    <p class="muted"><?= e($r['desgaste']) ?></p>
    <?= barra($vendidas, (int)$r['total_cotas']) ?>
    <p class="small muted"><?= number_format($vendidas, 0, ',', '.') ?> / <?= number_format((int)$r['total_cotas'], 0, ',', '.') ?> cotas vendidas · <?= $npart ?> participante<?= $npart === 1 ? '' : 's' ?></p>
    <?php if ($r['status'] === 'sorteada'): ?>
      <div class="vencedor">
        <h2>Sorteada!</h2>
        <p>Cota vencedora: <b>nº <?= (int)$r['vencedor_numero'] ?></b><?php if ($venc): ?> · <?= $venc['avatar'] ? '<img class="av" src="' . e($venc['avatar']) . '" alt="" width="24" height="24"> ' : '' ?><b><?= e($venc['nome']) ?></b><?php endif; ?></p>
        <p class="small muted"><?= $r['entregue'] ? 'Skin entregue.' : 'A skin será enviada por trade ao vencedor.' ?> <a href="verificar.php?id=<?= (int)$r['id'] ?>">Conferir o sorteio</a></p>
      </div>
    <?php else: ?>
      <div class="preco-grande">Cada cota <b><?= brl((int)$r['preco_centavos']) ?></b></div>
      <?php if ($livres <= 0): ?><p class="aviso erro">Todas as cotas estão vendidas ou reservadas por pagamentos em andamento. Se algum Pix expirar, cotas voltam a ficar disponíveis.</p>
      <?php elseif (!$u): ?><a class="btn steam grande" href="login.php">Entrar com a Steam para participar</a>
      <?php elseif (!$u['perfil_ok']): ?><a class="btn grande" href="perfil.php?primeiro=1">Complete seu cadastro para participar</a>
      <?php elseif ($pode <= 0): ?><p class="aviso ok">Você já tem o máximo de <?= (int)$r['max_cotas'] ?> cotas nesta rifa.</p>
      <?php else: $max = min($pode, $livres); ?>
      <form method="post" class="compra" data-preco="<?= (int)$r['preco_centavos'] ?>"><?= csrf_field() ?>
        <label for="qtd">Quantas cotas?</label>
        <div class="qtd">
          <button type="button" data-d="-1" aria-label="Menos">−</button>
          <input id="qtd" name="qtd" type="number" inputmode="numeric" min="<?= $min ?>" max="<?= $max ?>" value="<?= $min ?>" required>
          <button type="button" data-d="1" aria-label="Mais">+</button>
        </div>
        <div class="atalhos"><?php foreach (array_unique(array_filter([$min, 5, 10, 25, 50, 100, $max], fn($n) => $n >= $min && $n <= $max)) as $n): ?><button type="button" data-set="<?= $n ?>"><?= $n === $max && $n > 100 ? 'Máx. ' . $n : $n ?></button><?php endforeach; ?></div>
        <p class="small muted">Mín. <?= $min ?> · máx. <?= (int)$r['max_cotas'] ?> por cliente<?= count($meus) ? ' (você já tem ' . count($meus) . ')' : '' ?></p>
        <button class="btn grande">Pagar com Pix · <span data-total><?= brl($min * (int)$r['preco_centavos']) ?></span></button>
      </form>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
<?php if ($meus): ?>
<section class="bloco"><h2>Seus números (<?= count($meus) ?>)</h2><p class="numeros"><?php foreach ($meus as $m): ?><span<?= $r['vencedor_numero'] == $m['numero'] ? ' class="venc"' : '' ?>><?= (int)$m['numero'] ?></span><?php endforeach; ?></p></section>
<?php endif; ?>
<?php if ($part): ?>
<section class="bloco"><h2>Participantes</h2><ul class="part"><?php foreach ($part as $p): ?><li><?= $p['avatar'] ? '<img src="' . e($p['avatar']) . '" alt="" width="28" height="28">' : '<i></i>' ?><span><?= e($p['nome']) ?></span><b><?= (int)$p['n'] ?> cota<?= (int)$p['n'] === 1 ? '' : 's' ?></b></li><?php endforeach; ?></ul></section>
<?php endif; ?>
<section class="bloco fair"><h2>Sorteio verificável</h2>
  <p class="small">Código de compromisso desta rifa (SHA-256 da seed secreta, publicado antes da primeira venda):</p>
  <code class="hash"><?= e($r['seed_hash']) ?></code>
  <p class="small muted">A seed é revelada quando o sorteio acontece. <a href="verificar.php?id=<?= (int)$r['id'] ?>">Ver como conferir</a>.</p>
</section>
<?php rodape();
