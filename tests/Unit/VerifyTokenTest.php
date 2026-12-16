<?php

declare(strict_types=1);

namespace Tests\Unit;

use LaporanKerusakan;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use VerifyToken;

final class VerifyTokenTest extends TestCase
{
    private const UID = '0123456789abcdef0123456789abcdef';

    public function testSupportClassMatchesFacade(): void
    {
        self::assertSame(LaporanKerusakan::verifyTokenFor(self::UID), VerifyToken::forUid(self::UID));
        self::assertSame(self::UID, VerifyToken::uidFromToken(VerifyToken::forUid(self::UID)));
    }

    public function testTokenRoundTripsToOriginalUid(): void
    {
        $token = LaporanKerusakan::verifyTokenFor(self::UID);

        self::assertStringStartsWith(self::UID . '.', $token);
        self::assertSame(self::UID, LaporanKerusakan::verifyUidFromToken($token));
    }

    public function testTokenDiffersPerUid(): void
    {
        $otherUid = 'fedcba9876543210fedcba9876543210';

        self::assertNotSame(
            LaporanKerusakan::verifyTokenFor(self::UID),
            LaporanKerusakan::verifyTokenFor($otherUid)
        );
    }

    public function testTamperedTokenIsRejected(): void
    {
        $token = LaporanKerusakan::verifyTokenFor(self::UID);
        $lastChar = $token[strlen($token) - 1];
        $replacement = $lastChar === 'a' ? 'b' : 'a';
        $tampered = substr($token, 0, -1) . $replacement;

        self::assertNull(LaporanKerusakan::verifyUidFromToken($tampered));
    }

    #[DataProvider('malformedTokenProvider')]
    public function testMalformedTokenIsRejected(string $token): void
    {
        self::assertNull(LaporanKerusakan::verifyUidFromToken($token));
    }

    public static function malformedTokenProvider(): array
    {
        return [
            'empty'          => [''],
            'no dot'         => ['abc'],
            'only dot'       => ['.'],
            'no signature'   => ['abc.'],
            'no uid'         => ['.abc'],
            'extra segment'  => ['abc.def.ghi'],
            'wrong hmac len' => ['abc.def'],
        ];
    }
}
