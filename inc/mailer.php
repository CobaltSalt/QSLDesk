<?php
declare(strict_types=1);

/** Minimal SMTP mailer for request notifications. Delivery failures never block requests. */
final class Mailer
{
    public static function requestSubmitted(PDO $pdo, array $config, array $owner, int $requestId, string $callsign, string $kind, array $address, int $qsoCount): void
    {
        $settings = self::settingsForOwner($pdo, $owner);
        if ((string) ($settings['email_enabled'] ?? '0') !== '1') {
            return;
        }
        $host = trim((string) ($settings['smtp_host'] ?? ''));
        $from = trim((string) ($settings['smtp_from'] ?? ''));
        if ($host === '' || $from === '' || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $station = (string) ($owner['station_callsign'] ?: $owner['callsign']);
        $site = trim((string) ($settings['public_base_url'] ?? '')) ?: (string) ($config['public_base_url'] ?? '');
        $safeCall = str_replace(["\r", "\n"], ' ', $callsign);
        $subject = 'QSL 申请已提交 / QSL request received · ' . $safeCall;
        $kindLabel = $kind === 'eyeball' ? 'EyeBall' : 'QSL';
        $body = "申请编号 / Request: #{$requestId}\n"
            . "呼号 / Callsign: {$callsign}\n"
            . "类型 / Type: {$kindLabel}\n"
            . "数量 / Items: {$qsoCount}\n"
            . "站点 / Station: {$station}\n"
            . "状态 / Status: 待审核 / Pending review\n";
        if (($site ?? '') !== '') {
            $body .= "地址 / URL: " . rtrim((string) $site, '/') . "/\n";
        }
        $body .= "\n此邮件由系统自动发送，请勿直接回复。 / This is an automated message.\n";
        $recipients = [];
        if ((string) ($settings['notify_owner'] ?? '1') === '1') {
            $to = trim((string) ($settings['notify_to'] ?? ''));
            if (filter_var($to, FILTER_VALIDATE_EMAIL)) {
                $recipients[] = $to;
            }
        }
        if ((string) ($settings['notify_requester'] ?? '1') === '1') {
            $to = trim((string) ($address['email'] ?? ''));
            if (filter_var($to, FILTER_VALIDATE_EMAIL)) {
                $recipients[] = $to;
            }
        }
        foreach (array_unique($recipients) as $to) {
            try {
                self::send($settings, $to, $subject, $body);
            } catch (Throwable $e) {
                error_log('QSL mail notification failed: ' . $e->getMessage());
            }
        }
    }

    public static function sendVerificationCode(string $to, string $code): void
    {
        $pdo = $GLOBALS['pdo'] ?? null;
        if (!$pdo instanceof PDO) {
            throw new RuntimeException('数据库连接不可用');
        }
        $settings = Settings::all($pdo);
        if ((string) ($settings['email_enabled'] ?? '0') !== '1') {
            throw new RuntimeException('SMTP 邮件服务未启用');
        }
        $host = trim((string) ($settings['smtp_host'] ?? ''));
        $from = trim((string) ($settings['smtp_from'] ?? ''));
        if ($host === '' || $from === '') {
            throw new RuntimeException('SMTP 邮件服务器未配置');
        }
        $subject = 'QSL Desk 注册验证码 / Registration code';
        $body = "注册验证码 / Registration code: {$code}\n\n验证码 10 分钟内有效，仅可使用一次。\nThe code is valid for 10 minutes and can be used once.\n";
        self::send($settings, $to, $subject, $body);
    }

    private static function settingsForOwner(PDO $pdo, array $owner): array
    {
        $settings = Settings::all($pdo);
        $userId = (int) ($owner['id'] ?? 0);
        $user = $userId > 0 ? Db::one($pdo, 'SELECT email, notify_email, smtp_enabled, smtp_host, smtp_port, smtp_secure, smtp_user, smtp_pass, smtp_from, smtp_from_name FROM app_user WHERE id = ?', [$userId]) : null;
        if (!$user) {
            return $settings;
        }
        $enabled = (string) ($settings['email_enabled'] ?? '0') === '1' || (int) ($user['smtp_enabled'] ?? 0) === 1;
        $settings['email_enabled'] = $enabled ? '1' : '0';
        $settings['notify_to'] = trim((string) ($user['notify_email'] ?? '')) ?: (trim((string) ($user['email'] ?? '')) ?: (string) ($settings['notify_to'] ?? ''));
        if ((int) ($user['smtp_enabled'] ?? 0) === 1 && trim((string) ($user['smtp_host'] ?? '')) !== '' && trim((string) ($user['smtp_from'] ?? '')) !== '') {
            foreach (['smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user', 'smtp_pass', 'smtp_from', 'smtp_from_name'] as $key) {
                if (trim((string) ($user[$key] ?? '')) !== '') {
                    $settings[$key] = (string) $user[$key];
                }
            }
        }
        return $settings;
    }

    private static function send(array $settings, string $to, string $subject, string $body): void
    {
        $host = trim((string) ($settings['smtp_host'] ?? ''));
        $port = max(1, min((int) ($settings['smtp_port'] ?? 587), 65535));
        $secure = (string) ($settings['smtp_secure'] ?? 'tls');
        $user = (string) ($settings['smtp_user'] ?? '');
        $pass = (string) ($settings['smtp_pass'] ?? '');
        $from = trim((string) ($settings['smtp_from'] ?? ''));
        $fromName = str_replace(["\r", "\n"], ' ', trim((string) ($settings['smtp_from_name'] ?? 'QSL Desk')));
        $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $socket = @stream_socket_client($remote, $errno, $errstr, 12, STREAM_CLIENT_CONNECT);
        if (!is_resource($socket)) {
            throw new RuntimeException('SMTP connection failed: ' . $errstr);
        }
        stream_set_timeout($socket, 12);
        $read = static function () use ($socket): string {
            $data = '';
            while (($line = fgets($socket, 515)) !== false) {
                $data .= $line;
                if (strlen($line) < 4 || $line[3] !== '-') {
                    break;
                }
            }
            return $data;
        };
        $cmd = static function (string $command, array $expect = [250]) use ($socket, $read): string {
            fwrite($socket, $command . "\r\n");
            $response = $read();
            $code = (int) substr($response, 0, 3);
            if (!in_array($code, $expect, true)) {
                throw new RuntimeException('SMTP error: ' . trim($response));
            }
            return $response;
        };
        try {
            $read();
            $cmd('EHLO qsl-desk');
            if ($secure === 'tls') {
                $cmd('STARTTLS', [220]);
                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('SMTP STARTTLS failed');
                }
                $cmd('EHLO qsl-desk');
            }
            if ($user !== '') {
                $cmd('AUTH LOGIN', [334]);
                $cmd(base64_encode($user), [334]);
                $cmd(base64_encode($pass), [235]);
            }
            $cmd('MAIL FROM:<' . $from . '>', [250]);
            $cmd('RCPT TO:<' . $to . '>', [250, 251]);
            $cmd('DATA', [354]);
            $headers = 'From: ' . ($fromName !== '' ? mb_encode_mimeheader($fromName) . ' ' : '') . '<' . $from . ">\r\n"
                . 'To: <' . $to . ">\r\n"
                . 'Subject: ' . mb_encode_mimeheader($subject) . "\r\n"
                . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n"
                . 'Date: ' . gmdate('D, d M Y H:i:s') . " +0000\r\n";
            $data = str_replace("\n.", "\n..", str_replace("\r\n", "\n", $body));
            $cmd($headers . "\r\n" . $data . "\r\n.", [250]);
            $cmd('QUIT', [221]);
        } finally {
            fclose($socket);
        }
    }
}
