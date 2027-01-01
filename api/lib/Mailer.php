<?php
/**
 * Email notifications through PHPMailer over SMTP (same approach as the
 * restaurant assistant). Disabled unless mail.enabled is true in config.php.
 */
declare(strict_types=1);

use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;

final class Mailer
{
    public static function enabled(): bool
    {
        return (bool) config('mail.enabled', false)
            && (string) config('mail.host', '') !== ''
            && (string) config('mail.admin_address', '') !== '';
    }

    /** Send a notification to the site owner. Returns true only if SMTP accepted it. */
    public static function notifyOwner(string $subject, array $fields, ?string $replyTo = null, ?string $replyName = null): bool
    {
        if (!self::enabled()) {
            return false;
        }
        try {
            load_vendor();
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = (string) config('mail.host');
            $mail->Port = (int) config('mail.port', 587);
            $mail->SMTPAuth = (string) config('mail.username', '') !== '';
            $mail->Username = (string) config('mail.username', '');
            $mail->Password = (string) config('mail.password', '');
            $enc = (string) config('mail.encryption', 'tls');
            $mail->SMTPSecure = match ($enc) {
                'ssl' => PHPMailer::ENCRYPTION_SMTPS,
                'none' => '',
                default => PHPMailer::ENCRYPTION_STARTTLS,
            };
            if ($enc === 'none') {
                $mail->SMTPAutoTLS = false;
            }
            $mail->Timeout = 15;
            $mail->CharSet = PHPMailer::CHARSET_UTF8;

            $from = (string) config('mail.from_address', '') ?: (string) config('mail.username', '');
            $mail->setFrom($from, (string) config('mail.from_name', 'Portfolio Assistant'));
            $mail->addAddress((string) config('mail.admin_address'));
            if ($replyTo && valid_email($replyTo)) {
                $mail->addReplyTo($replyTo, $replyName ?? '');
            }

            $mail->Subject = $subject;
            $mail->isHTML(true);
            $mail->Body = self::html($subject, $fields);
            $mail->AltBody = self::text($fields);
            $mail->send();
            return true;
        } catch (MailException|Throwable $e) {
            app_log('mail', 'Notification failed: ' . $e->getMessage());
            return false;
        }
    }

    private static function html(string $title, array $fields): string
    {
        $rows = '';
        foreach ($fields as $label => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $rows .= '<tr><td style="padding:8px 12px;color:#666;vertical-align:top;white-space:nowrap">'
                . htmlspecialchars((string) $label) . '</td><td style="padding:8px 12px;color:#111">'
                . nl2br(htmlspecialchars((string) $value)) . '</td></tr>';
        }
        return '<div style="font-family:Arial,sans-serif;max-width:640px">'
            . '<h2 style="color:#d40f28;margin:0 0 12px">' . htmlspecialchars($title) . '</h2>'
            . '<table style="border-collapse:collapse;width:100%;background:#fafafa;border:1px solid #eee">' . $rows . '</table>'
            . '<p style="color:#999;font-size:12px;margin-top:16px">Sent by your portfolio assistant.</p></div>';
    }

    private static function text(array $fields): string
    {
        $lines = [];
        foreach ($fields as $label => $value) {
            if ($value !== null && $value !== '') {
                $lines[] = $label . ': ' . $value;
            }
        }
        return implode("\n", $lines);
    }
}
