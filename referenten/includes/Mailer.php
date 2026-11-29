<?php
/**
 * Einfacher Mailversand (PHP mail()) für die Rundmail an Referenten.
 */
class RefMailer {
    /** Eine Mail im Format UTF-8 senden. Liefert true bei Annahme durch den Mailserver. */
    public static function senden(string $an, string $betreff, string $text): bool {
        if (REF_MAIL_FROM === '' || !filter_var($an, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $betreff = str_replace(["\r", "\n"], ' ', $betreff);
        $absenderName = str_replace(["\r", "\n", '"'], '', REF_MAIL_FROM_NAME);
        $header = [
            'From: ' . mb_encode_mimeheader($absenderName, 'UTF-8') . ' <' . REF_MAIL_FROM . '>',
            'Reply-To: ' . REF_MAIL_FROM,
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
            'X-Mailer: MinD-Referentenliste',
        ];
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        return @mail($an, mb_encode_mimeheader($betreff, 'UTF-8'), $text, implode("\r\n", $header));
    }
}
