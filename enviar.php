<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function sair(int $codigo, array $corpo): void {
    http_response_code($codigo);
    echo json_encode($corpo, JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    sair(405, ['ok' => false, 'erro' => 'Método não permitido.']);
}

$caminho = getenv('FORMULARIO_CONFIG') ?: dirname(__DIR__) . '/formulario-config.php';
if (!is_file($caminho)) {
    error_log('formulario: arquivo de configuração não encontrado');
    sair(500, ['ok' => false, 'erro' => 'Formulário indisponível no momento.']);
}
$cfg = require $caminho;
$base = rtrim($cfg['notion_base'] ?? 'https://api.notion.com', '/');
$maxArquivoMb = (int)($cfg['max_file_mb'] ?? 5);
$limiteHora = (int)($cfg['rate_limit'] ?? 5);

$hosts = $cfg['allowed_hosts'] ?? [];
if ($hosts) {
    $origem = $_SERVER['HTTP_ORIGIN'] ?? '';
    $hostOrigem = $origem ? (parse_url($origem, PHP_URL_HOST) ?: '') : '';
    if ($hostOrigem !== '' && !in_array($hostOrigem, $hosts, true)) {
        sair(403, ['ok' => false, 'erro' => 'Origem não permitida.']);
    }
}

$ip = $_SERVER['REMOTE_ADDR'] ?? '0';
$pastaRl = $cfg['rate_dir'] ?? (sys_get_temp_dir() . '/formulario-rl');
if (!is_dir($pastaRl)) { @mkdir($pastaRl, 0700, true); }
$arqRl = $pastaRl . '/' . hash('sha256', $ip . ($cfg['notion_token'] ?? '')) . '.json';
$agora = time();
$marcas = [];
if (is_file($arqRl)) {
    $marcas = json_decode((string)file_get_contents($arqRl), true) ?: [];
    $marcas = array_values(array_filter($marcas, fn($t) => $t > $agora - 3600));
}
if (count($marcas) >= $limiteHora) {
    sair(429, ['ok' => false, 'erro' => 'Muitos envios em pouco tempo. Tente novamente mais tarde.']);
}

$dados = json_decode((string)($_POST['dados'] ?? ''), true);
if (!is_array($dados)) {
    sair(400, ['ok' => false, 'erro' => 'Dados inválidos.']);
}
if (($dados['site'] ?? '') !== '') {
    sair(200, ['ok' => true]);
}
if ((int)($dados['tempo_ms'] ?? 0) < 8000) {
    sair(400, ['ok' => false, 'erro' => 'Envio rápido demais. Revise e tente de novo.']);
}

function texto($v, int $max = 1900): string {
    if (!is_string($v)) { return ''; }
    $v = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $v) ?? '');
    return mb_substr($v, 0, $max);
}
function rich(string $s): array {
    return ['rich_text' => $s === '' ? [] : [['text' => ['content' => $s]]]];
}
function multi($v, array $permitidas): array {
    $saida = [];
    foreach ((array)$v as $item) {
        if (is_string($item) && in_array($item, $permitidas, true)) {
            $saida[] = ['name' => $item];
        }
    }
    return ['multi_select' => $saida];
}

$nome = texto($dados['nome'] ?? '', 200);
$telefone = texto($dados['telefone'] ?? '', 40);
$email = texto($dados['email'] ?? '', 200);
$nasc = texto($dados['nascimento'] ?? '', 10);
if ($nome === '' || $telefone === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    sair(422, ['ok' => false, 'erro' => 'Confira nome, telefone e e-mail.']);
}
if (!preg_match('/^[0-9+()\-\s]{8,}$/', $telefone)) {
    sair(422, ['ok' => false, 'erro' => 'Confira o telefone.']);
}
$cpf = preg_replace('/\D/', '', texto($dados['cpf'] ?? '', 20)) ?? '';
if ($cpf !== '') {
    $ok = strlen($cpf) === 11 && !preg_match('/^(\d)\1{10}$/', $cpf);
    for ($t = 9; $ok && $t < 11; $t++) {
        $soma = 0;
        for ($i = 0; $i < $t; $i++) { $soma += (int)$cpf[$i] * ($t + 1 - $i); }
        if (($soma * 10 % 11) % 10 !== (int)$cpf[$t]) { $ok = false; }
    }
    if (!$ok) { sair(422, ['ok' => false, 'erro' => 'Confira o CPF ou deixe o campo em branco.']); }
}
$dt = DateTime::createFromFormat('Y-m-d', $nasc);
if (!$dt || $dt->format('Y-m-d') !== $nasc || $dt > new DateTime('today') || (int)$dt->format('Y') < 1900) {
    sair(422, ['ok' => false, 'erro' => 'Confira a data de nascimento.']);
}
if (empty($dados['aceite'])) {
    sair(422, ['ok' => false, 'erro' => 'É preciso aceitar o uso dos dados para enviar.']);
}
if (empty($dados['cancelamentos'])) {
    sair(422, ['ok' => false, 'erro' => 'É preciso concordar com a política de cancelamentos para enviar.']);
}

$props = [
    'Nome completo' => ['title' => [['text' => ['content' => $nome]]]],
    'Telefone' => ['phone_number' => $telefone],
    'Sobre cancelamentos' => ['checkbox' => true],
    'email' => ['email' => $email],
    'Data de nascimento' => ['date' => ['start' => $nasc]],
    'CPF' => rich($cpf === '' ? '' : substr($cpf, 0, 3) . '.' . substr($cpf, 3, 3) . '.' . substr($cpf, 6, 3) . '-' . substr($cpf, 9, 2)),
    'Endereço' => rich(texto($dados['endereco'] ?? '')),
    'Profissão' => rich(texto($dados['profissao'] ?? '')),
    'Indicação' => multi($dados['indicacao'] ?? [], [
        'Pesquisa e conteúdos na internet', 'Anúncio nas redes sociais',
        'Indicação de amigos ou familiares', 'Indicação de outros profissionais', 'Outros']),
    'O que lhe traz ao trabalho de Rolfing?' => multi($dados['motivo'] ?? [], [
        'Sinto dor', 'Quero melhorar minha postura', 'Quero me conhecer melhor',
        'Quero melhorar minha performance esportiva', 'Outros']),
    'Se você sente dor, qual a localização dela, quando ela acontece e o que faz ela melhorar ou piorar?' => rich(texto($dados['dor_local'] ?? '')),
    'Já procurou algum tratamento para esta dor? Foi estabelecido algum diagnóstico? Qual?' => rich(texto($dados['tratamento'] ?? '')),
    'Sobre sua postura corporal, o que você poderia comentar sobre ela? ' => rich(texto($dados['postura'] ?? '')),
    'Você tem algum problema de saúde? Qual(is)?' => rich(texto($dados['saude'] ?? '')),
    'Já sofreu alguma cirurgia? Qual(is)?' => rich(texto($dados['cirurgias'] ?? '')),
    'Já sofreu algum acidente, quebrou algum osso alguma vez? Se sim, o que houve e quando?' => rich(texto($dados['acidentes'] ?? '')),
    'Se sim, qual(is)?' => rich(texto($dados['medicamentos'] ?? '')),
    'Quais atividades físicas você faz?' => rich(texto($dados['atividades'] ?? '')),
    'Você gostaria de incluir mais alguma observação?' => rich(texto($dados['observacao'] ?? '')),
    'Utiliza aparelho ortodôntico ou placa nos dentes? *' => multi($dados['dentes'] ?? [], [
        'Sim. Uso placa de bruxismo.', 'Sim. Uso aparelho ortodontico/invisalign',
        'Não. Mas já usei', 'Nunca usei']),
    'Status' => ['status' => ['name' => 'Entrar em contato']],
];
$dor = $dados['dor_nivel'] ?? null;
if (is_numeric($dor) && (int)$dor >= 0 && (int)$dor <= 10) {
    $props['Ainda sobre a dor, qual a graduação dela atualmente?'] = ['number' => (int)$dor];
}
if (in_array($dados['toma_medicamento'] ?? '', ['Sim', 'Não'], true)) {
    $props['Está tomando algum medicamento ou fazendo algum tratamento?'] = ['select' => ['name' => $dados['toma_medicamento']]];
}
if (in_array($dados['protese'] ?? '', ['Sim', 'Não'], true)) {
    $props['Utiliza algum tipo de prótese ou implante (estéticos ou não)? *'] = ['select' => ['name' => $dados['protese']]];
}

function chave(string $s): string {
    $s = mb_strtolower($s);
    $s = strtr($s, ['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','ä'=>'a','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e',
        'í'=>'i','ì'=>'i','î'=>'i','ï'=>'i','ó'=>'o','ò'=>'o','ô'=>'o','õ'=>'o','ö'=>'o',
        'ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c']);
    $s = preg_replace('/\p{M}+/u', '', $s) ?? $s;
    return preg_replace('/[^a-z0-9]+/', '', $s) ?? $s;
}
$arqEsquema = $pastaRl . '/esquema.json';
$nomesReais = null;
if (is_file($arqEsquema) && filemtime($arqEsquema) > $agora - 3600) {
    $nomesReais = json_decode((string)file_get_contents($arqEsquema), true);
}
if (!is_array($nomesReais)) {
    [$cEsq, $esq] = notion('GET', "$base/v1/databases/" . $cfg['database_id'], $cfg, null);
    if ($cEsq === 200 && !empty($esq['properties'])) {
        $nomesReais = [];
        foreach (array_keys($esq['properties']) as $nomeReal) { $nomesReais[chave((string)$nomeReal)] = (string)$nomeReal; }
        @file_put_contents($arqEsquema, json_encode($nomesReais, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }
}
if (is_array($nomesReais)) {
    $ajustadas = [];
    foreach ($props as $nomeProp => $valorProp) {
        $k = chave((string)$nomeProp);
        if (isset($nomesReais[$k])) { $ajustadas[$nomesReais[$k]] = $valorProp; }
        else { error_log('formulario: coluna não encontrada no Notion: ' . $nomeProp); }
    }
    $props = $ajustadas;
}

$registro = (new DateTime('now', new DateTimeZone('America/Sao_Paulo')))->format('d/m/Y H:i');
$corpo = [
    'parent' => ['database_id' => $cfg['database_id']],
    'properties' => $props,
    'children' => [[
        'object' => 'block', 'type' => 'paragraph',
        'paragraph' => ['rich_text' => [['text' => ['content' =>
            "Aceite do uso dos dados registrado em $registro (horário de Brasília), pelo formulário online. Versão do texto: 1."]]]],
    ]],
];

function notion(string $metodo, string $url, array $cfg, $corpo, bool $multipart = false): array {
    $ch = curl_init($url);
    $cab = ['Authorization: Bearer ' . $cfg['notion_token'], 'Notion-Version: 2022-06-28'];
    if (!$multipart) { $cab[] = 'Content-Type: application/json'; }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $metodo,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 40,
        CURLOPT_HTTPHEADER => $cab,
        CURLOPT_POSTFIELDS => $corpo === null ? null : ($multipart ? $corpo : json_encode($corpo, JSON_UNESCAPED_UNICODE)),
    ]);
    $resp = curl_exec($ch);
    $cod = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$cod, json_decode((string)$resp, true) ?: []];
}

[$cod, $pagina] = notion('POST', "$base/v1/pages", $cfg, $corpo);
if ($cod < 200 || $cod >= 300 || empty($pagina['id'])) {
    error_log('formulario: Notion recusou a criação, HTTP ' . $cod . ' ' . ($pagina['code'] ?? ''));
    sair(502, ['ok' => false, 'erro' => 'Não foi possível salvar agora. Tente de novo em alguns minutos.']);
}
$marcas[] = $agora;
@file_put_contents($arqRl, json_encode($marcas), LOCK_EX);

function tipo_arquivo(string $caminho): string {
    $ini = (string)@file_get_contents($caminho, false, null, 0, 12);
    if (strncmp($ini, "\x89PNG\r\n\x1a\n", 8) === 0) return 'image/png';
    if (strncmp($ini, "\xFF\xD8\xFF", 3) === 0) return 'image/jpeg';
    if (strncmp($ini, 'RIFF', 4) === 0 && substr($ini, 8, 4) === 'WEBP') return 'image/webp';
    if (strncmp($ini, '%PDF', 4) === 0) return 'application/pdf';
    return '';
}

$falhas = 0;
$arquivos = $_FILES['exames'] ?? null;
try {
if ($arquivos && is_array($arquivos['name'])) {
    $permitidos = ['image/jpeg' => 'image', 'image/png' => 'image', 'image/webp' => 'image', 'application/pdf' => 'pdf'];
    $blocos = [];
    foreach (array_slice(array_keys($arquivos['name']), 0, 3) as $i) {
        if ($arquivos['error'][$i] !== UPLOAD_ERR_OK || $arquivos['size'][$i] > $maxArquivoMb * 1048576) { $falhas++; continue; }
        $mime = tipo_arquivo($arquivos['tmp_name'][$i]);
        if (!isset($permitidos[$mime])) { $falhas++; continue; }
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'][$mime];
        $nomeArq = 'exame-' . ($i + 1) . '.' . $ext;
        [$c1, $u] = notion('POST', "$base/v1/file_uploads", $cfg, ['filename' => $nomeArq, 'content_type' => $mime]);
        if ($c1 >= 300 || empty($u['id'])) { $falhas++; continue; }
        $parte = ['file' => new CURLFile($arquivos['tmp_name'][$i], $mime, $nomeArq)];
        [$c2] = notion('POST', "$base/v1/file_uploads/{$u['id']}/send", $cfg, $parte, true);
        if ($c2 >= 300) { $falhas++; continue; }
        $tipo = $permitidos[$mime];
        $blocos[] = ['object' => 'block', 'type' => $tipo, $tipo => ['type' => 'file_upload', 'file_upload' => ['id' => $u['id']]]];
    }
    if ($blocos) {
        [$c3] = notion('PATCH', "$base/v1/blocks/{$pagina['id']}/children", $cfg, ['children' => $blocos]);
        if ($c3 >= 300) { $falhas += count($blocos); }
    }
}
} catch (Throwable $e) {
    error_log('formulario: erro ao anexar exames: ' . $e->getMessage());
    $falhas++;
}

sair(200, ['ok' => true, 'exames_falharam' => $falhas > 0]);
