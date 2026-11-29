<?php
/**
 * Einfacher Mailversand (PHP mail()) für die Rundmail an Referenten.
 */
class RefMailer {
    private static function kopf(string $t): string {
        return function_exists('mb_encode_mimeheader') ? mb_encode_mimeheader($t, 'UTF-8') : '=?UTF-8?B?' . base64_encode($t) . '?=';
    }

    /** Eine Mail im Format UTF-8 senden. Liefert true bei Annahme durch den Mailserver. */
    public static function senden(string $an, string $betreff, string $text): bool {
        if (REF_MAIL_FROM === '' || !filter_var($an, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $betreff = str_replace(["\r", "\n"], ' ', $betreff);
        $absenderName = str_replace(["\r", "\n", '"'], '', REF_MAIL_FROM_NAME);
        $header = [
            'From: ' . self::kopf($absenderName) . ' <' . REF_MAIL_FROM . '>',
            'Reply-To: ' . REF_MAIL_FROM,
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
            'X-Mailer: MinD-Referentenliste',
        ];
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        return @mail($an, self::kopf($betreff), $text, implode("\r\n", $header));
    }
}
