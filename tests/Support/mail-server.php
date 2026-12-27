<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

// A mail server for the tests, on a free port that it prints. It sends nothing on. The first
// argument is JSON: answers that differ from the friendly ones, by command. {line} in an answer is
// what was sent. "" hangs up. With "tls" as the second argument it has a certificate of its own.

/** @var array<string, string> $answers */
$answers = json_decode($argv[1] ?? '{}', true, flags: \JSON_THROW_ON_ERROR);
$context = stream_context_create();
$isEncrypted = 'tls' === ($argv[2] ?? '');
if ($isEncrypted) {
    $key = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    assert($key instanceof OpenSSLAsymmetricKey);
    $request = openssl_csr_new(['commonName' => 'posta.example.org'], $key);
    assert($request instanceof OpenSSLCertificateSigningRequest && $key instanceof OpenSSLAsymmetricKey);
    $signed = openssl_csr_sign($request, null, $key, 1);
    assert(false !== $signed);
    openssl_x509_export($signed, $certificate);
    openssl_pkey_export($key, $privateKey);
    assert(is_string($certificate) && is_string($privateKey));
    $file = tempnam(sys_get_temp_dir(), 'cert');
    file_put_contents($file, $certificate.$privateKey);
    stream_context_set_option($context, 'ssl', 'local_cert', $file);
    register_shutdown_function(unlink(...), $file);
}
$server = stream_socket_server('tcp://127.0.0.1:0', $code, $error, \STREAM_SERVER_BIND | \STREAM_SERVER_LISTEN, $context);
assert(false !== $server);
echo parse_url('tcp://'.stream_socket_get_name($server, false), \PHP_URL_PORT), "\n";

while ($client = @stream_socket_accept($server, 60)) {
    if ($isEncrypted && true !== @stream_socket_enable_crypto($client, true, \STREAM_CRYPTO_METHOD_TLS_SERVER)) {
        fclose($client);
        continue;
    }
    $say = static function (string $command, string $friendly, string $line = '') use ($answers, $client): bool {
        $answer = str_replace('{line}', $line, $answers[$command] ?? $friendly);
        if ('' !== $answer) {
            fwrite($client, $answer."\r\n");
        }

        return '' !== $answer;
    };
    $expected = $say('greeting', '220 posta.example.org ESMTP') ? 'command' : null;
    while (null !== $expected && false !== ($line = fgets($client))) {
        $line = rtrim($line);
        $command = strtoupper(strtok($line, ' :') ?: '');
        $goesOn = true;
        if ('letter' === $expected) {
            if ('.' === $line) {
                $goesOn = $say('.', '250 2.0.0 Ok: queued as 4XyZ12');
                $expected = 'command';
            }
        } elseif ('username' === $expected) {
            fwrite($client, "334 UGFzc3dvcmQ6\r\n");
            $expected = 'password';
        } elseif ('password' === $expected) {
            $goesOn = $say('AUTH', '235 2.7.0 Authentication successful', $line);
            $expected = 'command';
        } elseif ('AUTH LOGIN' === $line) {
            fwrite($client, "334 VXNlcm5hbWU6\r\n");
            $expected = 'username';
        } elseif ('AUTH' === $command) {
            $goesOn = $say('AUTH', '235 2.7.0 Authentication successful', $line);
        } elseif ('DATA' === $command) {
            $goesOn = $say('DATA', '354 End data with <CR><LF>.<CR><LF>');
            $expected = isset($answers['DATA']) ? 'command' : 'letter';
        } else {
            $goesOn = $say($command, 'EHLO' === $command ? "250-posta.example.org\r\n250 AUTH LOGIN PLAIN" : '250 2.1.0 Ok', $line);
        }
        if (!$goesOn) {
            break;
        }
    }
    fclose($client);
}
