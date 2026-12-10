<?php
require __DIR__ . '/inc/layout.php';
start_session();
$r = one('SELECT * FROM rifas WHERE id = ? AND status <> \'cancelada\'', [(int)($_GET['id'] ?? 0)]);
cabecalho('Como é sorteado');
?>
<h1>Como o sorteio funciona</h1>
<ol class="passos">
  <li>Quando uma rifa é criada, o sistema gera uma <b>seed</b> secreta e publica só o seu <b>SHA-256</b> (o “código de compromisso”). Ele aparece na página da rifa antes de qualquer venda, então a seed não pode ser trocada depois.</li>
  <li>Cada pagamento aprovado recebe números aleatórios entre os que ainda estão livres.</li>
  <li>Quando a última cota é paga, o número vencedor é calculado por <code>HMAC-SHA256(seed, "ID_DO_ÚLTIMO_PAGAMENTO:TOTAL_DE_COTAS")</code>: os 15 primeiros dígitos hexadecimais, mod o total de cotas, mais 1. O ID do pagamento vem do Mercado Pago e ninguém sabe qual será antes de ele acontecer.</li>
  <li>Com o sorteio feito, a seed é revelada. Qualquer pessoa confere: o SHA-256 da seed bate com o código publicado e a conta dá o mesmo número.</li>
</ol>
<?php if ($r): ?>
<section class="bloco"><h2>Rifa #<?= (int)$r['id'] ?> · <?= e($r['titulo']) ?></h2>
  <p class="small">Código de compromisso</p><code class="hash"><?= e($r['seed_hash']) ?></code>
  <?php if ($r['status'] === 'sorteada'): ?>
    <p class="small">Seed revelada</p><code class="hash" id="v-seed"><?= e($r['seed']) ?></code>
    <p class="small">ID do último pagamento (Mercado Pago)</p><code class="hash" id="v-ent"><?= e($r['entropia']) ?></code>
    <p class="small">Total de cotas: <b id="v-total"><?= (int)$r['total_cotas'] ?></b> · número sorteado: <b id="v-num"><?= (int)$r['vencedor_numero'] ?></b></p>
    <button class="btn" type="button" id="v-btn">Conferir agora no seu navegador</button>
    <p id="v-res" class="small" aria-live="polite"></p>
  <?php else: ?><p class="muted small">A seed será revelada quando a rifa for sorteada.</p><?php endif; ?>
</section>
<?php endif; rodape('assets/verificar.js');
