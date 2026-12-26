<?php
declare(strict_types=1);

/** Send a UTF-8 HTML email through authenticated SMTP configured in Render. */
function store_send_email(string $to, string $subject, string $html): bool {
    $host = trim((string)getenv('SMTP_HOST'));
    $port = (int)(getenv('SMTP_PORT') ?: '587');
    $username = (string)getenv('SMTP_USERNAME');
    $password = (string)getenv('SMTP_PASSWORD');
    $from = trim((string)(getenv('SMTP_FROM_EMAIL') ?: $username));
    $fromName = (string)(getenv('SMTP_FROM_NAME') ?: 'Unirw Dropship Shop');
    $encryption = strtolower((string)(getenv('SMTP_ENCRYPTION') ?: 'tls'));
    if ($host === '' || $port < 1 || $username === '' || $password === '' || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
        error_log('Email delivery not configured: set SMTP_HOST, SMTP_PORT, SMTP_USERNAME, SMTP_PASSWORD and SMTP_FROM_EMAIL.');
        return false;
    }
    $remote = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $socket = @stream_socket_client($remote, $errno, $errstr, 20, STREAM_CLIENT_CONNECT);
    if (!$socket) { error_log('SMTP connection failed: '.$errno.' '.$errstr); return false; }
    stream_set_timeout($socket, 20);
    $read = static function() use ($socket): string {
        $response = '';
        do {
            $line = fgets($socket, 515);
            if ($line === false) break;
            $response .= $line;
        } while (isset($line[3]) && $line[3] === '-');
        return $response;
    };
    $command = static function(string $cmd, array $expected) use ($socket, $read): bool {
        fwrite($socket, $cmd."\r\n");
        $response = $read();
        $code = (int)substr($response, 0, 3);
        if (!in_array($code, $expected, true)) { error_log('SMTP command failed: '.trim($response)); return false; }
        return true;
    };
    try {
        $greeting = $read();
        if ((int)substr($greeting,0,3) !== 220) throw new RuntimeException('SMTP server rejected connection.');
        if (!$command('EHLO unirw-dropship-shop.onrender.com', [250])) throw new RuntimeException('SMTP EHLO failed.');
        if ($encryption === 'tls') {
            if (!$command('STARTTLS', [220])) throw new RuntimeException('SMTP STARTTLS failed.');
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('SMTP TLS negotiation failed.');
            if (!$command('EHLO unirw-dropship-shop.onrender.com', [250])) throw new RuntimeException('SMTP EHLO after TLS failed.');
        }
        if (!$command('AUTH LOGIN', [334])) throw new RuntimeException('SMTP authentication unavailable.');
        if (!$command(base64_encode($username), [334])) throw new RuntimeException('SMTP username rejected.');
        if (!$command(base64_encode($password), [235])) throw new RuntimeException('SMTP authentication failed.');
        if (!$command('MAIL FROM:<'.$from.'>', [250])) throw new RuntimeException('SMTP sender rejected.');
        if (!$command('RCPT TO:<'.$to.'>', [250, 251])) throw new RuntimeException('SMTP recipient rejected.');
        if (!$command('DATA', [354])) throw new RuntimeException('SMTP DATA rejected.');
        $encodedSubject = '=?UTF-8?B?'.base64_encode($subject).'?=';
        $safeName = '=?UTF-8?B?'.base64_encode($fromName).'?=';
        $body = "From: ".$safeName." <".$from.">\r\n";
        $body .= "To: <".$to.">\r\nSubject: ".$encodedSubject."\r\n";
        $body .= "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: 8bit\r\n";
        $body .= "X-Mailer: Unirw Dropship Shop\r\n\r\n";
        $body .= str_replace(["\r\n.", "\n."], ["\r\n..", "\n.."], $html)."\r\n.";
        fwrite($socket, $body."\r\n");
        $response = $read();
        if ((int)substr($response,0,3) !== 250) throw new RuntimeException('SMTP message delivery failed: '.trim($response));
        $command('QUIT', [221]);
        fclose($socket);
        return true;
    } catch (Throwable $e) {
        error_log('SMTP email error: '.$e->getMessage());
        fclose($socket);
        return false;
    }
}
