<?php
// enviar.php: recebe o formulário de contato do site e envia o pedido por e-mail.
declare(strict_types=1);

const DESTINO = 'comercial@lgvans.com.br';
const ORIGENS_OK = ['https://lgvans.com.br', 'https://www.lgvans.com.br'];

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function responde(int $codigo, string $msg): void
{
    http_response_code($codigo);
    echo json_encode(['ok' => $codigo === 200, 'msg' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

function limpa(string $texto, int $max): string
{
    $texto = preg_replace('/[\x00-\x1F\x7F]/u', ' ', trim($texto)) ?? '';
    // Corta sem depender da extensão mbstring (nem sempre ativa no servidor).
    return preg_match('/^.{0,' . $max . '}/us', $texto, $m) ? $m[0] : '';
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responde(405, 'Método não permitido.');
}

// Só aceita envios vindos do próprio site.
$origem = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origem !== '' && !in_array($origem, ORIGENS_OK, true)) {
    responde(403, 'Origem não permitida.');
}

// Campo armadilha: humano não preenche. Robô preenche e recebe "ok" sem envio.
if (trim((string)($_POST['website'] ?? '')) !== '') {
    responde(200, 'Recebemos seu pedido.');
}

// Limite de 1 envio a cada 30 segundos por visitante (evita duplicados e flood).
$ip = $_SERVER['REMOTE_ADDR'] ?? 'desconhecido';
$controle = sys_get_temp_dir() . '/lgv_' . md5($ip) . '.txt';
if (is_file($controle) && (time() - (int)file_get_contents($controle)) < 30) {
    responde(429, 'Aguarde alguns segundos antes de enviar de novo.');
}
file_put_contents($controle, (string)time());

$campos = [
    'empresa'  => limpa((string)($_POST['empresa'] ?? ''), 120),
    'cnpj'     => limpa((string)($_POST['cnpj'] ?? ''), 18),
    'email'    => limpa((string)($_POST['email'] ?? ''), 120),
    'telefone' => limpa((string)($_POST['telefone'] ?? ''), 20),
    'origem'   => limpa((string)($_POST['origem'] ?? ''), 120),
    'carga'    => limpa((string)($_POST['carga'] ?? ''), 80),
    'detalhes' => limpa((string)($_POST['detalhes'] ?? ''), 600),
];

if ($campos['empresa'] === '' || $campos['origem'] === '' || $campos['carga'] === '') {
    responde(422, 'Preencha os campos obrigatórios.');
}
if (!filter_var($campos['email'], FILTER_VALIDATE_EMAIL)) {
    responde(422, 'E-mail inválido.');
}
if (!in_array(strlen(preg_replace('/\D/', '', $campos['telefone']) ?? ''), [10, 11], true)) {
    responde(422, 'Telefone inválido.');
}
if ($campos['cnpj'] !== '' && strlen(preg_replace('/\D/', '', $campos['cnpj']) ?? '') !== 14) {
    responde(422, 'CNPJ inválido.');
}

$assunto = '=?UTF-8?B?' . base64_encode('Pedido de proposta: ' . $campos['empresa']) . '?=';
$rotulos = [
    'Empresa' => 'empresa', 'CNPJ' => 'cnpj', 'E-mail' => 'email', 'Telefone' => 'telefone',
    'Cidade da planta' => 'origem', 'Serviço' => 'carga', 'Detalhes' => 'detalhes',
];
$linhas = [];
foreach ($rotulos as $rotulo => $chave) {
    $linhas[] = $rotulo . ': ' . $campos[$chave];
}
$corpo = "Novo pedido de proposta pelo site.\n\n" . implode("\n", $linhas)
       . "\n\nData: " . date('d/m/Y H:i') . "\n";
$cabecalhos = "From: Site LGvans <" . DESTINO . ">\r\n"
            . "Reply-To: " . $campos['email'] . "\r\n"
            . "MIME-Version: 1.0\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: 8bit";

// A senha da caixa fica num arquivo FORA da pasta pública (um nível acima do site),
// nunca no código nem no GitHub. Sem o arquivo, usa o envio simples do servidor.
$arquivoSenha = dirname(__DIR__) . '/smtp-senha.txt';
$enviado = false;
if (is_readable($arquivoSenha)) {
    require __DIR__ . '/smtp.php';
    $erro = smtpEnvia('ssl://smtp.hostinger.com:465', DESTINO, trim((string)file_get_contents($arquivoSenha)),
                      DESTINO, $assunto, $corpo, $campos['email']);
    $enviado = $erro === '';
    if (!$enviado) {
        error_log('enviar.php: falha no envio autenticado, etapa ' . $erro);
    }
}

// @ impede que avisos do servidor de e-mail quebrem a resposta em JSON.
if (!$enviado && !@mail(DESTINO, $assunto, $corpo, $cabecalhos)) {
    responde(500, 'Não foi possível enviar agora. Tente de novo em instantes.');
}
responde(200, 'Recebemos seu pedido. Respondemos pelo e-mail informado.');
