<?php

use PHPMailer\PHPMailer\PHPMailer;

final class Mailer
{
    public static function send(
        string $to,
        string $subject,
        string $htmlBody,
        string $altBody
    ): void {
        $username = (string) config('mail_username');
        $password = (string) config('mail_password');
        $fromEmail = (string) (config('mail_from_email') ?: $username);

        if (
            $username === '' ||
            $password === '' ||
            !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)
        ) {
            throw new RuntimeException('SMTP configuration is incomplete.');
        }

        // Resolve logo path from the ABnexus project root.
        $logoPath = dirname(__DIR__, 2) . '/public/images/logo.png';

        if (!is_file($logoPath) || !is_readable($logoPath)) {
            error_log('ABnexus email logo not found: ' . $logoPath);

            throw new RuntimeException(
                'Email logo file could not be found.'
            );
        }

        $mail = new PHPMailer(true);

        try {
            // SMTP configuration.
            $mail->isSMTP();
            $mail->Host = (string) config('mail_host');
            $mail->SMTPAuth = true;
            $mail->Username = $username;
            $mail->Password = $password;
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = (int) config('mail_port');
            $mail->Timeout = 15;
            $mail->CharSet = 'UTF-8';

            // Sender and recipient.
            $mail->setFrom(
                $fromEmail,
                (string) config('mail_from_name')
            );

            $mail->addAddress($to);

            // Embed ABnexus logo using Content-ID.
            $mail->addEmbeddedImage(
                $logoPath,
                'abnexus_logo',
                'logo.png',
                PHPMailer::ENCODING_BASE64,
                'image/png'
            );

            // Email content.
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $htmlBody;
            $mail->AltBody = $altBody;

            // Send email.
            $mail->send();

        } catch (\Throwable $e) {
            error_log(
                'ABnexus mail error: ' . $e->getMessage()
            );

            throw new RuntimeException(
                'Email could not be sent. Check SMTP configuration.'
            );
        }
    }
}
