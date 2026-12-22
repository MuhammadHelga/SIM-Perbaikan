<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HelpersTest extends TestCase
{
    public function testValidDateYmdAcceptsOnlyRealYmdDates(): void
    {
        self::assertTrue(validDateYmd('2026-03-01'));
        self::assertTrue(validDateYmd('2024-02-29'));

        self::assertFalse(validDateYmd('2026-02-29'));
        self::assertFalse(validDateYmd('2026-13-01'));
        self::assertFalse(validDateYmd('01-03-2026'));
        self::assertFalse(validDateYmd(''));
        self::assertFalse(validDateYmd(null));
    }

    public function testParseLocalDateTimeConvertsValidValue(): void
    {
        self::assertSame('2026-03-15 14:30:00', parseLocalDateTime('2026-03-15T14:30'));
        self::assertNull(parseLocalDateTime(''));
        self::assertNull(parseLocalDateTime(null));
    }

    public function testParseLocalDateTimeRejectsInvalidValue(): void
    {
        self::assertFalse(parseLocalDateTime('2026-03-15 14:30'));
        self::assertFalse(parseLocalDateTime('2026-02-30T10:00'));
        self::assertFalse(parseLocalDateTime('2026-03-15T25:00'));
        self::assertFalse(parseLocalDateTime('bukan-tanggal'));
    }

    #[DataProvider('csvCellProvider')]
    public function testCsvCellNeutralizesSpreadsheetFormulas(string $input, string $expected): void
    {
        self::assertSame($expected, csvCell($input));
    }

    public static function csvCellProvider(): array
    {
        return [
            'formula equals' => ['=SUM(A1:A2)', "'=SUM(A1:A2)"],
            'formula plus'   => ['+1+1', "'+1+1"],
            'formula minus'  => ['-1+2', "'-1+2"],
            'formula at'     => ['@SUM(A1)', "'@SUM(A1)"],
            'tab prefix'     => ["\t=1", "'\t=1"],
            'normal text'    => ['Komputer rusak', 'Komputer rusak'],
            'empty'          => ['', ''],
        ];
    }

    public function testJsStringIsSafeInsideHtmlAttributeAndRoundTrips(): void
    {
        $original = "O'Reilly </script> \"quot\"\nbaris baru";
        $encoded = jsString($original);

        self::assertStringNotContainsString('<', $encoded);
        self::assertStringNotContainsString('"', $encoded);
        self::assertStringNotContainsString("'", $encoded);

        $json = html_entity_decode($encoded, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        self::assertSame($original, json_decode($json, true));
    }

    public function testPoliJenisOptionsContainsExpectedEntries(): void
    {
        $options = poliJenisOptions();

        self::assertContains('Poli Anak', $options);
        self::assertContains('Lainnya', $options);
        self::assertSame(array_values(array_unique($options)), $options);
    }

    public function testTimezoneIsJakarta(): void
    {
        self::assertSame('Asia/Jakarta', date_default_timezone_get());
    }

    public function testTiketBisaDikirimVendorHanyaUntukHardware(): void
    {
        self::assertTrue(tiketBisaDikirimVendor('Hardware'));
        self::assertTrue(tiketBisaDikirimVendor(''));
        self::assertTrue(tiketBisaDikirimVendor(null));
        self::assertFalse(tiketBisaDikirimVendor('Jaringan'));
        self::assertFalse(tiketBisaDikirimVendor('Aplikasi / SIMRS'));
        self::assertFalse(tiketBisaDikirimVendor('Akun & Akses'));
        self::assertFalse(tiketBisaDikirimVendor('Lainnya'));
    }

    public function testKategoriMasalahBarangMapping(): void
    {
        self::assertTrue(tiketKategoriBarangCocok('Hardware', 'Hardware'));
        self::assertTrue(tiketKategoriBarangCocok('Hardware', 'Printer'));
        self::assertTrue(tiketKategoriBarangCocok('Hardware', 'Scanner'));
        self::assertTrue(tiketKategoriBarangCocok('Hardware', 'CCTV'));
        self::assertFalse(tiketKategoriBarangCocok('Hardware', 'Aplikasi'));

        self::assertTrue(tiketKategoriBarangCocok('Jaringan', 'Jaringan'));
        self::assertFalse(tiketKategoriBarangCocok('Jaringan', 'Hardware'));

        self::assertTrue(tiketKategoriBarangCocok('Aplikasi / SIMRS', 'Aplikasi'));
        self::assertFalse(tiketKategoriBarangCocok('Aplikasi / SIMRS', 'Hardware'));

        self::assertTrue(tiketKategoriBarangCocok('Akun & Akses', 'Aplikasi'));
        self::assertTrue(tiketKategoriBarangCocok('Akun & Akses', 'Lainnya'));
        self::assertFalse(tiketKategoriBarangCocok('Akun & Akses', 'Printer'));

        self::assertTrue(tiketKategoriBarangCocok('Lainnya', 'Lainnya'));
        self::assertTrue(tiketKategoriBarangCocok('Hardware', 'Proyektor'));
        self::assertFalse(tiketKategoriBarangCocok('Aplikasi / SIMRS', 'Proyektor'));
        // Data lama tanpa kategori barang tidak ditolak.
        self::assertTrue(tiketKategoriBarangCocok('Jaringan', ''));
    }

    public function testAssetUrlAddsCacheBusterForExistingFile(): void
    {
        $url = assetUrl('/css/theme.css');
        self::assertMatchesRegularExpression('#^/assets/css/theme\.css\?v=\d+$#', $url);

        // File yang tidak ada tetap menghasilkan URL tanpa error.
        self::assertSame('/assets/css/tidak-ada.css', assetUrl('css/tidak-ada.css'));
    }
}
