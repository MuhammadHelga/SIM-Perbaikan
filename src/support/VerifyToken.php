<?php

/**
 * Token verifikasi surat: "<uid>.<hmac_sha256(uid, APP_SECRET)>".
 * Uid tidak disimpan sebagai token; token selalu dihitung ulang dari uid.
 */
final class VerifyToken
{
    public static function forUid(string $uid): string
    {
        $mac = hash_hmac('sha256', $uid, (string) APP_SECRET);

        return $uid . '.' . substr($mac, 0, 32);
    }

    /**
     * Validasi tanda tangan token; kembalikan uid bila sah, atau null.
     */
    public static function uidFromToken(string $token): ?string
    {
        $parts = explode('.', $token, 2);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return null;
        }

        $uid = $parts[0];
        $expected = substr(hash_hmac('sha256', $uid, (string) APP_SECRET), 0, 32);

        return hash_equals($expected, $parts[1]) ? $uid : null;
    }
}
