<?php
// smtp.php: envio autenticado, para o pedido não cair no spam. Usado por enviar.php.
declare(strict_types=1);

/**
 * Envia um e-mail de texto pela própria caixa, com login.
 * Retorna '' se deu certo, ou a etapa que falhou (nunca inclui a senha).
 */
function smtpEnvia(string $servidor, string $usuario, string $senha, string $para,
                   string $assunto, string $corpo, string $responderPara): string
{
    $s = @stream_socket_client($servidor, $erroNum, $erroTxt, 15);
    if (!$s) {
        return 'conexao';
    }
    stream_set_timeout($s, 15);

    $resposta = function (string $esperado) use ($s): bool {
        do {
            $linha = fgets($s, 1024);
            if ($linha === false) {
                return false;
            }
        } while (isset($linha[3]) && $linha[3] === '-'); // respostas de várias linhas
        return strncmp($linha, $esperado, 3) === 0;
    };
    $envia = function (string $comando, string $esperado) use ($s, $resposta): bool {
        fwrite($s, $comando . "\r\n");
        return $resposta($esperado);
    };
    $falha = function (string $etapa) use ($s): string {
        fclose($s);
        return $etapa;
    };

    if (!$resposta('220')) return $falha('saudacao');
    if (!$envia('EHLO lgvans.com.br', '250')) return $falha('ehlo');
    if (!$envia('AUTH LOGIN', '334')) return $falha('auth');
    if (!$envia(base64_encode($usuario), '334')) return $falha('usuario');
    if (!$envia(base64_encode($senha), '235')) return $falha('senha');
    if (!$envia("MAIL FROM:<$usuario>", '250')) return $falha('remetente');
    if (!$envia("RCPT TO:<$para>", '250')) return $falha('destinatario');
    if (!$envia('DATA', '354')) return $falha('data');

    $mensagem = implode("\r\n", [
        'Date: ' . date(DATE_RFC2822),
        'Message-ID: <' . bin2hex(random_bytes(16)) . '@lgvans.com.br>',
        "From: Site LGvans <$usuario>",
        "To: <$para>",
        "Reply-To: <$responderPara>",
        "Subject: $assunto",
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
        '',
        rtrim(chunk_split(base64_encode($corpo), 76, "\r\n")),
    ]);
    if (!$envia($mensagem . "\r\n.", '250')) return $falha('envio');

    fwrite($s, "QUIT\r\n");
    fclose($s);
    return '';
}
