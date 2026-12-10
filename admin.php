<?php
require __DIR__ . '/inc/layout.php';
start_session(); $u = exigir_admin(); expirar_pedidos();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) { flash('Sessão expirada.', 'erro'); redirect('admin.php'); }
    $a = (string)($_POST['acao'] ?? '');
    try {
        switch ($a) {
        case 'config':
            $t = trim((string)($_POST['mp_token'] ?? '')); if ($t !== '') { if (!preg_match('/^[A-Za-z0-9_\-]{20,}$/', $t)) throw new RuntimeException('Token com formato inválido.'); set_setting('mp_access_token', $t); }
            $s = trim((string)($_POST['mp_secret'] ?? '')); if ($s !== '') set_setting('mp_webhook_secret', $s);
            if (!empty($_POST['limpar_secret'])) set_setting('mp_webhook_secret', '');
            flash('Configurações salvas.'); break;
        case 'nova':
            $titulo = mb_substr(trim((string)($_POST['titulo'] ?? '')), 0, 120); $desg = mb_substr(trim((string)($_POST['desgaste'] ?? '')), 0, 40); $img = trim((string)($_POST['imagem'] ?? ''));
            $preco = (int)round((float)str_replace(',', '.', (string)($_POST['preco'] ?? '0')) * 100);
            $total = (int)($_POST['total'] ?? 0); $min = max(1, (int)($_POST['min'] ?? 1)); $max = (int)($_POST['max'] ?? 0);
            if ($titulo === '') throw new RuntimeException('Informe o nome da skin.');
            if ($img !== '' && !preg_match('#^https://[^\s"<>]+$#', $img)) throw new RuntimeException('A imagem precisa ser um link https.');
            if ($preco < 10) throw new RuntimeException('Preço da cota inválido (mínimo R$ 0,10).');
            if ($total < 2 || $total > 100000) throw new RuntimeException('Total de cotas entre 2 e 100.000.');
            if ($max < $min || $max > $total) throw new RuntimeException('Máximo por cliente deve estar entre o mínimo e o total.');
            [$seed, $hash] = nova_seed();
            q('INSERT INTO rifas (titulo, desgaste, imagem, preco_centavos, total_cotas, min_cotas, max_cotas, seed, seed_hash, criado_em) VALUES (?,?,?,?,?,?,?,?,?,?)', [$titulo, $desg, $img, $preco, $total, $min, $max, $seed, $hash, now()]);
            flash('Rifa criada e já aberta para vendas.'); break;
        case 'cancelar':
            $r = one('SELECT * FROM rifas WHERE id = ?', [(int)$_POST['id']]);
            if (!$r || $r['status'] !== 'aberta') throw new RuntimeException('Só rifas abertas podem ser canceladas.');
            q("UPDATE rifas SET status = 'cancelada' WHERE id = ?", [$r['id']]);
            q("UPDATE pedidos SET status = 'reembolsar', nota = 'Rifa cancelada: reembolsar.' WHERE rifa_id = ? AND status = 'pago'", [$r['id']]);
            flash('Rifa cancelada. Os pedidos pagos foram marcados para reembolso abaixo.'); break;
        case 'entregue': q('UPDATE rifas SET entregue = ? WHERE id = ?', [empty($_POST['v']) ? 0 : 1, (int)$_POST['id']]); flash('Atualizado.'); break;
        case 'reembolsado': q("UPDATE pedidos SET status = 'reembolsado' WHERE id = ? AND status = 'reembolsar'", [(int)$_POST['id']]); flash('Marcado como reembolsado.'); break;
        }
    } catch (Throwable $ex) { flash($ex->getMessage(), 'erro'); }
    redirect('admin.php');
}

$rifas = all('SELECT r.*, u.nome AS vnome, u.steamid AS vsteam, u.nome_real AS vreal, u.whatsapp AS vwa, u.trade_link AS vtrade FROM rifas r LEFT JOIN users u ON u.id = r.vencedor_user_id ORDER BY r.id DESC');
$reemb = all("SELECT p.*, r.titulo, u.nome, u.steamid FROM pedidos p JOIN rifas r ON r.id = p.rifa_id JOIN users u ON u.id = p.user_id WHERE p.status = 'reembolsar' ORDER BY p.id");
$tem_token = mp_token() !== ''; $tem_seg = trim(setting('mp_webhook_secret')) !== '';
cabecalho('Admin');
?>
<h1>Administração</h1>

<?php if ($reemb): ?>
<section class="bloco alerta"><h2>Reembolsos pendentes (<?= count($reemb) ?>)</h2>
  <p class="small muted">Devolva pelo painel do Mercado Pago (Pix) e marque aqui.</p>
  <?php foreach ($reemb as $p): ?><form method="post" class="linha"><?= csrf_field() ?><input type="hidden" name="acao" value="reembolsado"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
    <span><b><?= e($p['nome']) ?></b> · <?= e($p['titulo']) ?> · <?= e($p['nota']) ?> · pgto MP <code><?= e($p['mp_payment_id']) ?></code> · <?= brl((int)$p['valor_centavos']) ?></span><button class="btn peq">Já devolvi</button></form><?php endforeach; ?>
</section>
<?php endif; ?>

<section class="bloco"><h2>Mercado Pago</h2>
  <p class="small muted">Cole aqui o Access Token da sua conta (credenciais de produção). Ele fica salvo só no servidor e nunca é exibido de volta. Status: <b><?= $tem_token ? 'token configurado ✓' : 'sem token — o Pix não funciona até configurar' ?></b>.</p>
  <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="acao" value="config">
    <label>Access Token<input type="password" name="mp_token" autocomplete="off" placeholder="<?= $tem_token ? '(deixe em branco para manter)' : 'APP_USR-…' ?>"></label>
    <label>Chave secreta do webhook (opcional)<input type="password" name="mp_secret" autocomplete="off" placeholder="<?= $tem_seg ? '(deixe em branco para manter)' : 'opcional' ?>"></label>
    <?php if ($tem_seg): ?><label class="check"><input type="checkbox" name="limpar_secret" value="1"> remover a chave secreta atual</label><?php endif; ?>
    <button class="btn">Salvar</button>
  </form>
  <p class="small muted">O endereço de notificação é enviado automaticamente a cada Pix; não precisa configurar nada no painel do Mercado Pago.</p>
</section>

<section class="bloco"><h2>Nova rifa</h2>
  <form method="post" class="form grade-form"><?= csrf_field() ?><input type="hidden" name="acao" value="nova">
    <label>Skin<input name="titulo" required maxlength="120" placeholder="★ Bayonet | Tiger Tooth"></label>
    <label>Desgaste<input name="desgaste" maxlength="40" placeholder="Nova de Fábrica"></label>
    <label class="larga">Link da imagem (https)<input name="imagem" placeholder="https://community.cloudflare.steamstatic.com/economy/image/…"></label>
    <label>Preço da cota (R$)<input name="preco" required inputmode="decimal" placeholder="1,00"></label>
    <label>Total de cotas<input name="total" type="number" min="2" max="100000" required placeholder="2000"></label>
    <label>Mínimo por compra<input name="min" type="number" min="1" value="1" required></label>
    <label>Máximo por cliente<input name="max" type="number" min="1" required placeholder="250"></label>
    <button class="btn">Criar e abrir</button>
  </form>
  <p class="small muted">Arrecadação total = preço × total de cotas. Confira se cobre o valor da skin antes de abrir.</p>
</section>

<section class="bloco"><h2>Rifas</h2>
<?php if (!$rifas): ?><p class="muted">Nenhuma rifa ainda.</p><?php endif; ?>
<?php foreach ($rifas as $r): $v = cotas_vendidas((int)$r['id']); $arr = $v * (int)$r['preco_centavos']; ?>
  <div class="rifa-adm">
    <img src="<?= e(rifa_img($r)) ?>" alt="" width="72" height="54">
    <div>
      <b>#<?= (int)$r['id'] ?> · <?= e($r['titulo']) ?></b> <span class="tag <?= e($r['status']) ?>"><?= e($r['status']) ?></span><br>
      <span class="small muted"><?= $v ?>/<?= (int)$r['total_cotas'] ?> cotas · arrecadado <?= brl($arr) ?> de <?= brl((int)$r['total_cotas'] * (int)$r['preco_centavos']) ?> · <a href="rifa.php?id=<?= (int)$r['id'] ?>">abrir</a></span>
      <?php if ($r['status'] === 'sorteada'): ?><br><span class="small">Vencedor: <b><?= e($r['vnome']) ?></b> (cota <?= (int)$r['vencedor_numero'] ?>) · <a href="https://steamcommunity.com/profiles/<?= e($r['vsteam']) ?>" target="_blank" rel="noopener">perfil Steam</a> · <?= $r['entregue'] ? 'entregue ✓' : '<b>falta enviar a skin</b>' ?></span>
        <br><span class="small">Nome: <b><?= e($r['vreal']) ?></b> · WhatsApp: <?php if ($r['vwa']): ?><a href="https://wa.me/<?= e($r['vwa']) ?>" target="_blank" rel="noopener"><?= e(whatsapp_fmt($r['vwa'])) ?></a><?php else: ?>—<?php endif; ?> · <?php if ($r['vtrade']): ?><a href="<?= e($r['vtrade']) ?>" target="_blank" rel="noopener">abrir trade link</a><?php else: ?>sem trade link<?php endif; ?></span><?php endif; ?>
    </div>
    <div class="acoes">
      <?php if ($r['status'] === 'sorteada'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="acao" value="entregue"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="v" value="<?= $r['entregue'] ? 0 : 1 ?>"><button class="btn peq"><?= $r['entregue'] ? 'Desmarcar entrega' : 'Marcar entregue' ?></button></form><?php endif; ?>
      <?php if ($r['status'] === 'aberta'): ?><form method="post" data-confirma="Cancelar esta rifa? Os pedidos pagos ficam marcados para reembolso."><?= csrf_field() ?><input type="hidden" name="acao" value="cancelar"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn peq perigo">Cancelar</button></form><?php endif; ?>
    </div>
  </div>
<?php endforeach; ?>
</section>
<?php rodape();
