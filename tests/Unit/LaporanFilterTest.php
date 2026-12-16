<?php

declare(strict_types=1);

namespace Tests\Unit;

use LaporanFilter;
use PHPUnit\Framework\TestCase;

final class LaporanFilterTest extends TestCase
{
    public function testDefaultsWhenQueryIsEmpty(): void
    {
        self::assertSame([
            'periode'  => '',
            'status'   => '',
            'search'   => '',
            'acc'      => '',
            'kategori' => '',
            'teknisi'  => 0,
            'per_page' => 25,
            'page'     => 1,
        ], LaporanFilter::fromQuery([]));
    }

    public function testValidValuesArePreserved(): void
    {
        $filter = LaporanFilter::fromQuery([
            'periode'  => '2026-03',
            'status'   => 'Proses',
            'search'   => 'printer',
            'acc'      => 'menunggu',
            'kategori' => 'Jaringan',
            'teknisi'  => '7',
            'per_page' => '50',
            'page'     => '2',
        ]);

        self::assertSame('2026-03', $filter['periode']);
        self::assertSame('Proses', $filter['status']);
        self::assertSame('printer', $filter['search']);
        self::assertSame('menunggu', $filter['acc']);
        self::assertSame('Jaringan', $filter['kategori']);
        self::assertSame(7, $filter['teknisi']);
        self::assertSame(50, $filter['per_page']);
        self::assertSame(2, $filter['page']);
    }

    public function testInvalidPeriodeAccPerPageAndPageAreNormalized(): void
    {
        $filter = LaporanFilter::fromQuery([
            'periode'  => '2026-13',
            'acc'      => 'apa-saja',
            'per_page' => '7',
            'page'     => '-3',
        ]);

        self::assertSame('', $filter['periode']);
        self::assertSame('', $filter['acc']);
        self::assertSame(25, $filter['per_page']);
        self::assertSame(1, $filter['page']);

        $filter = LaporanFilter::fromQuery([
            'periode'  => 'bukan-periode',
            'kategori' => 'Kategori Tidak Ada',
            'teknisi'  => '-5',
            'per_page' => 'abc',
            'page'     => '0',
        ]);
        self::assertSame('', $filter['periode']);
        self::assertSame('', $filter['kategori']);
        self::assertSame(0, $filter['teknisi']);
        self::assertSame(25, $filter['per_page']);
        self::assertSame(1, $filter['page']);
    }

    public function testNonScalarValuesDoNotCauseErrors(): void
    {
        $filter = LaporanFilter::fromQuery([
            'periode'  => ['2026-03'],
            'status'   => ['Proses'],
            'search'   => ['x'],
            'acc'      => ['diacc'],
            'per_page' => ['50'],
            'page'     => ['2'],
        ]);

        self::assertSame('', $filter['periode']);
        self::assertSame('', $filter['status']);
        self::assertSame('', $filter['search']);
        self::assertSame('', $filter['acc']);
        self::assertSame(25, $filter['per_page']);
        self::assertSame(1, $filter['page']);
    }
}
