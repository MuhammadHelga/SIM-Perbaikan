<?php

declare(strict_types=1);

namespace Tests\Integration;

use ReflectionMethod;
use suratKerusakanController;
use Tests\Support\DatabaseTestCase;

final class SuratTindakLanjutTest extends DatabaseTestCase
{
    private const STANDARD = [
        'Penggantian spare part',
        'Pengajuan barang baru',
        'Dikirim ke vendor untuk perbaikan',
    ];

    private function parseTindakLanjut($raw): ?array
    {
        $_POST['tindak_lanjut'] = $raw;
        $controller = new suratKerusakanController($this->conn);
        $method = new ReflectionMethod($controller, 'checklist');

        return $method->invoke($controller, 'tindak_lanjut', self::STANDARD, true);
    }

    public function testStandardAndCustomTindakLanjutAreAccepted(): void
    {
        self::assertSame(
            ['Dikirim ke vendor untuk perbaikan', 'Pemasangan jaringan baru'],
            $this->parseTindakLanjut(json_encode(['Dikirim ke vendor untuk perbaikan', 'Pemasangan jaringan baru']))
        );
        self::assertSame([], $this->parseTindakLanjut('[]'));
        self::assertSame(
            ['Penggantian spare part'],
            $this->parseTindakLanjut(json_encode(['  Penggantian spare part  ']))
        );
    }

    public function testInvalidCustomTindakLanjutIsRejected(): void
    {
        self::assertNull($this->parseTindakLanjut(json_encode(['Lainnya'])));
        self::assertNull($this->parseTindakLanjut(json_encode(['   '])));
        self::assertNull($this->parseTindakLanjut(json_encode([str_repeat('x', 121)])));
        self::assertNull($this->parseTindakLanjut(json_encode(['Kustom A', 'Kustom B'])));
        self::assertNull($this->parseTindakLanjut(json_encode(['Penggantian spare part', 123])));
        self::assertNull($this->parseTindakLanjut('bukan-json'));
    }
}
