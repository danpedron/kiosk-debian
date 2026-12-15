<?php
// remote_saveconfig.php — recebe as configurações dos painéis kiosk-debian.
// POST JSON: {id, hostname, versao, slot, url, config}
// Guarda, por instalação: latest.json, kiosk.conf e histórico em historico/.
// Dados fora da pasta pública: ../.kiosk-debian-data (ou $KIOSK_DATA_DIR).

declare(strict_types=1);

function responder(int $codigo, array $corpo): void {
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($corpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Mitigação simples: só aceita o User-Agent do painel (está no fonte
// público, não é autenticação — só filtra scanner e curioso).
if (($_SERVER['HTTP_USER_AGENT'] ?? '') !== 'kiosk-debian-painel/1.0 (+https://github.com/danpedron/kiosk-debian)') {
    responder(403, ['ok' => false, 'erro' => 'user-agent não reconhecido']);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    responder(405, ['ok' => false, 'erro' => 'use POST']);
}

$bruto = file_get_contents('php://input', false, null, 0, 65537);
if ($bruto === false || strlen($bruto) > 65536) {
    responder(413, ['ok' => false, 'erro' => 'corpo grande demais (máx. 64 KiB)']);
}

$dados = json_decode($bruto, true);
if (!is_array($dados)) {
    responder(400, ['ok' => false, 'erro' => 'JSON inválido']);
}

$id = (string)($dados['id'] ?? '');
if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id)) {
    responder(400, ['ok' => false, 'erro' => 'id deve ser um UUID']);
}
$id = strtolower($id);

$registro = [
    'id'       => $id,
    'hostname' => substr((string)($dados['hostname'] ?? ''), 0, 128),
    'versao'   => substr((string)($dados['versao'] ?? ''), 0, 32),
    'slot'     => substr((string)($dados['slot'] ?? ''), 0, 8),
    'url'      => substr((string)($dados['url'] ?? ''), 0, 2048),
    'config'   => substr((string)($dados['config'] ?? ''), 0, 32768),
    'ip'       => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
    'recebido_em' => gmdate('c'),
];

$base = getenv('KIOSK_DATA_DIR') ?: dirname(__DIR__) . '/.kiosk-debian-data';
$dir = $base . '/' . $id;
$historico = $dir . '/historico';
foreach ([$base, $dir, $historico] as $d) {
    if (!is_dir($d) && !mkdir($d, 0700, true) && !is_dir($d)) {
        responder(500, ['ok' => false, 'erro' => 'não foi possível criar a pasta de dados']);
    }
    @chmod($d, 0700);
}

$json = json_encode($registro, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
$gravar = static function (string $destino, string $conteudo): bool {
    $tmp = $destino . '.tmp-' . bin2hex(random_bytes(4));
    if (file_put_contents($tmp, $conteudo, LOCK_EX) === false) {
        return false;
    }
    @chmod($tmp, 0600);
    return rename($tmp, $destino);
};

$carimbo = gmdate('Ymd-His');
$ok = $gravar($dir . '/latest.json', $json)
   && $gravar($dir . '/kiosk.conf', $registro['config'])
   && $gravar($historico . '/' . $carimbo . '.json', $json);

if (!$ok) {
    responder(500, ['ok' => false, 'erro' => 'falha ao gravar']);
}

responder(200, ['ok' => true, 'id' => $id, 'recebido_em' => $registro['recebido_em']]);
