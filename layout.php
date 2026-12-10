<?php
require_once __DIR__ . '/core.php';
function cabecalho(string $titulo, string $extra_body = ''): void {
    start_session(); security_headers();
    $u = me(); $f = flash();
    echo '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>' . e($titulo) . ' · Rifas Skin Plus</title><link rel="icon" href="assets/favicon.svg" type="image/svg+xml"><link rel="stylesheet" href="assets/style.css?v=1"></head><body ' . $extra_body . '>'
       . '<header class="top"><a class="logo" href="index.php"><span class="logo-mark"></span><span>SKIN<b>PLUS</b></span></a><nav>'
       . '<a href="index.php">Rifas</a>' . ($u ? '<a href="minhas.php">Minhas cotas</a>' : '') . '<a href="verificar.php">Como é sorteado</a>' . ($u && $u['is_admin'] ? '<a href="admin.php">Admin</a>' : '')
       . '</nav><div class="conta">';
    if ($u) echo ($u['avatar'] ? '<img src="' . e($u['avatar']) . '" alt="" width="32" height="32">' : '') . '<span>' . e($u['nome']) . '</span><a class="sair" href="perfil.php">Meu cadastro</a><a class="sair" href="logout.php">Sair</a>';
    else echo '<a class="btn steam" href="login.php">Entrar com a Steam</a>';
    echo '</div></header><main class="wrap">';
    if ($f) echo '<div class="aviso ' . ($f[1] === 'erro' ? 'erro' : 'ok') . '" role="status">' . e($f[0]) . '</div>';
}
function rodape(string $script = ''): void {
    echo '</main><footer class="rod">Pagamento somente por Pix. Participação para maiores de 18 anos. O sorteio é verificável por qualquer pessoa.</footer>'
       . '<script src="assets/app.js?v=1"></script>' . ($script ? '<script src="' . e($script) . '"></script>' : '') . '</body></html>';
}
function barra(int $vendidas, int $total): string {
    $p = $total > 0 ? min(100, (int)floor($vendidas * 100 / $total)) : 0;
    return '<div class="barra" role="progressbar" aria-valuenow="' . $p . '" aria-valuemin="0" aria-valuemax="100"><i style="width:' . $p . '%"></i></div>';
}
