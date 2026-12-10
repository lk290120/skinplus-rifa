<?php
require __DIR__ . '/inc/layout.php';
start_session(); $u = exigir_login();
$primeiro = !$u['perfil_ok'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) { flash('Sessão expirada. Tente de novo.', 'erro'); redirect('perfil.php'); }
    $nome = mb_substr(trim((string)($_POST['nome'] ?? '')), 0, 60);
    $wa = whatsapp_normal((string)($_POST['whatsapp'] ?? ''));
    $tl = trade_link_ok((string)($_POST['trade'] ?? ''), $u['steamid']);
    $erro = null;
    if (mb_strlen($nome) < 2) $erro = 'Informe seu nome.';
    elseif ($wa === '') $erro = 'WhatsApp inválido. Use DDD + número, ex.: (11) 91234-5678.';
    elseif ($tl === '') $erro = 'Trade link inválido. Cole o link completo da sua conta (https://steamcommunity.com/tradeoffer/new/?partner=…&token=…).';
    if ($erro) { flash($erro, 'erro'); $_SESSION['perfil_rascunho'] = [$nome, (string)($_POST['whatsapp'] ?? ''), (string)($_POST['trade'] ?? '')]; redirect('perfil.php' . ($primeiro ? '?primeiro=1' : '')); }
    q('UPDATE users SET nome_real = ?, whatsapp = ?, trade_link = ?, perfil_ok = 1 WHERE id = ?', [$nome, $wa, $tl, $u['id']]);
    flash('Cadastro salvo.');
    $volta = (string)($_SESSION['volta'] ?? ''); unset($_SESSION['volta']);
    redirect(preg_match('#^/[A-Za-z0-9_./?=&%-]*$#', $volta) && !str_contains($volta, '//') ? $volta : 'index.php');
}
$rasc = $_SESSION['perfil_rascunho'] ?? null; unset($_SESSION['perfil_rascunho']);
$v_nome = $rasc[0] ?? ($u['nome_real'] ?? ''); $v_wa = $rasc[1] ?? ($u['whatsapp'] ? whatsapp_fmt($u['whatsapp']) : ''); $v_tl = $rasc[2] ?? ($u['trade_link'] ?? '');
cabecalho('Meu cadastro');
?>
<section class="login" style="text-align:left">
  <h1><?= $primeiro ? 'Falta pouco!' : 'Meu cadastro' ?></h1>
  <p class="muted"><?= $primeiro ? 'Preencha seus dados para participar. Usamos o WhatsApp e o trade link só para entregar a skin caso você ganhe.' : 'Mantenha seus dados atualizados para receber a skin se ganhar.' ?></p>
  <form method="post" class="form"><?= csrf_field() ?>
    <label>Seu nome<input name="nome" required maxlength="60" value="<?= e($v_nome) ?>" autocomplete="name"></label>
    <label>WhatsApp (com DDD)<input name="whatsapp" required inputmode="tel" placeholder="(11) 91234-5678" value="<?= e($v_wa) ?>" autocomplete="tel"></label>
    <label>Trade link da Steam<input name="trade" required placeholder="https://steamcommunity.com/tradeoffer/new/?partner=…&token=…" value="<?= e($v_tl) ?>"></label>
    <p class="small muted">Não sabe qual é o seu? <a href="https://steamcommunity.com/id/me/tradeoffers/privacy#trade_offer_access_url" target="_blank" rel="noopener">Abra esta página da Steam</a> e copie o campo “URL de troca”. O link precisa ser da conta com a qual você entrou.</p>
    <button class="btn grande">Salvar e continuar</button>
  </form>
</section>
<?php rodape();
