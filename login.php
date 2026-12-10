<?php
require __DIR__ . '/inc/core.php';
start_session(); security_headers();

/** O PHP troca "." por "_" nos nomes do $_GET; lemos a query crua */
function openid_params(): array {
    $out = [];
    foreach (explode('&', (string)($_SERVER['QUERY_STRING'] ?? '')) as $par) {
        if ($par === '' || !str_contains($par, '=')) continue;
        [$k, $v] = explode('=', $par, 2); $k = urldecode($k);
        if (str_starts_with($k, 'openid.')) $out[$k] = urldecode($v);
    }
    return $out;
}
function logar(int $id): never {
    session_regenerate_id(true);
    $_SESSION['uid'] = $id;
    if (!(int)val('SELECT perfil_ok FROM users WHERE id = ?', [$id])) redirect('perfil.php?primeiro=1');
    $volta = (string)($_SESSION['volta'] ?? ''); unset($_SESSION['volta']);
    redirect(preg_match('#^/[A-Za-z0-9_./?=&%-]*$#', $volta) && !str_contains($volta, '//') ? $volta : 'index.php');
}
if (me()) redirect('index.php');

if (isset($_GET['retorno'])) {
    $p = openid_params(); $claimed = $p['openid.claimed_id'] ?? '';
    $ret_ok = str_starts_with($p['openid.return_to'] ?? '', base_url() . '/login.php');
    if (($p['openid.mode'] ?? '') !== 'id_res' || !$ret_ok || !preg_match('#^https://steamcommunity\.com/openid/id/(7656\d{13})$#', $claimed, $m)) {
        flash('Login pela Steam não confirmado. Tente de novo.', 'erro');
    } else {
        $p['openid.mode'] = 'check_authentication';
        $r = http_request('https://steamcommunity.com/openid/login', ['Content-Type: application/x-www-form-urlencoded'], http_build_query($p), 15);
        if ($r['code'] === 200 && preg_match('/is_valid\s*:\s*true/i', $r['body'])) logar(entrar_com_steamid($m[1]));
        flash('A Steam não confirmou o login. Tente de novo.', 'erro');
    }
    redirect('login.php');
}
if (isset($_GET['steam'])) {
    redirect('https://steamcommunity.com/openid/login?' . http_build_query([
        'openid.ns' => 'http://specs.openid.net/auth/2.0', 'openid.mode' => 'checkid_setup',
        'openid.return_to' => base_url() . '/login.php?retorno=1', 'openid.realm' => base_url() . '/',
        'openid.identity' => 'http://specs.openid.net/auth/2.0/identifier_select', 'openid.claimed_id' => 'http://specs.openid.net/auth/2.0/identifier_select']));
}
// Somente testes locais (nunca ativo na hospedagem)
if (PHP_SAPI === 'cli-server' && getenv('RIFA_DEV_LOGIN') === '1' && preg_match('/^7656\d{13}$/', (string)($_GET['dev'] ?? ''))) logar(entrar_com_steamid($_GET['dev']));

require __DIR__ . '/inc/layout.php';
cabecalho('Entrar');
?>
<section class="login">
  <h1>Entre para participar</h1>
  <p class="muted">Usamos o login oficial da Steam. Não pedimos sua senha e não temos acesso à sua conta.</p>
  <a class="btn steam grande" href="login.php?steam=1">Entrar com a Steam</a>
</section>
<?php rodape();
