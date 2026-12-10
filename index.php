<?php
require __DIR__ . '/inc/layout.php';
start_session(); expirar_pedidos();
$abertas = all("SELECT * FROM rifas WHERE status = 'aberta' ORDER BY id DESC");
$feitas = all("SELECT r.*, u.nome AS vnome FROM rifas r LEFT JOIN users u ON u.id = r.vencedor_user_id WHERE r.status = 'sorteada' ORDER BY r.sorteada_em DESC LIMIT 6");
cabecalho('Rifas de skins');
?>
<section class="hero">
  <h1>Rifas de skins CS2</h1>
  <p>Escolha uma skin, compre cotas por Pix e concorra. Cada cota é um número: quando todas são vendidas o sorteio acontece na hora. Quanto mais cotas, maior a chance. <a href="verificar.php">Veja como o sorteio é verificado.</a></p>
</section>
<?php if (!$abertas): ?><p class="vazio">Nenhuma rifa aberta agora. Volte em breve.</p><?php endif; ?>
<div class="grade">
<?php foreach ($abertas as $r): $v = cotas_vendidas((int)$r['id']); ?>
  <a class="card-rifa" href="rifa.php?id=<?= (int)$r['id'] ?>">
    <div class="img"><img src="<?= e(rifa_img($r)) ?>" alt="" loading="lazy"></div>
    <h2><?= e($r['titulo']) ?></h2>
    <p class="muted"><?= e($r['desgaste']) ?></p>
    <div class="preco">Cada cota <b><?= brl((int)$r['preco_centavos']) ?></b></div>
    <?= barra($v, (int)$r['total_cotas']) ?>
    <p class="small muted"><?= number_format($v, 0, ',', '.') ?> / <?= number_format((int)$r['total_cotas'], 0, ',', '.') ?> cotas · mín. <?= (int)$r['min_cotas'] ?> · máx. <?= (int)$r['max_cotas'] ?> por cliente</p>
    <span class="btn">Participar</span>
  </a>
<?php endforeach; ?>
</div>
<?php if ($feitas): ?>
<h2 class="sec">Últimos sorteios</h2>
<div class="grade pequena">
<?php foreach ($feitas as $r): ?>
  <a class="card-rifa feita" href="rifa.php?id=<?= (int)$r['id'] ?>">
    <div class="img"><img src="<?= e(rifa_img($r)) ?>" alt="" loading="lazy"></div>
    <h2><?= e($r['titulo']) ?></h2>
    <p class="small">Vencedor: <b><?= e($r['vnome'] ?? '—') ?></b> · cota nº <?= (int)$r['vencedor_numero'] ?></p>
  </a>
<?php endforeach; ?>
</div>
<?php endif; rodape();
