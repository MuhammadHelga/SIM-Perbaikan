<?php

/**
 * Normalisasi filter query string untuk halaman laporan (daftar, cetak, export).
 * Periode dan status ACC yang tidak dikenal diabaikan; field lain diteruskan
 * sebagai string/angka seperti perilaku sebelumnya.
 */
final class LaporanFilter
{
    /**
     * @return array{periode:string, status:string, search:string, acc:string, kategori:string, teknisi:int, per_page:int, page:int}
     */
    public static function fromQuery(array $query): array
    {
        $periode = self::stringValue($query['periode'] ?? '');
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode) !== 1) {
            $periode = '';
        }

        $acc = self::stringValue($query['acc'] ?? '');
        if (!in_array($acc, ['menunggu', 'diacc'], true)) {
            $acc = '';
        }

        $perPage = (int) self::stringValue($query['per_page'] ?? '25');
        if (!in_array($perPage, [10, 25, 50, 100, 200], true)) {
            $perPage = 25;
        }

        $kategori = self::stringValue($query['kategori'] ?? '');
        if ($kategori !== '' && !in_array($kategori, tiketKategoriOptions(), true)) {
            $kategori = '';
        }

        return [
            'periode'  => $periode,
            'status'   => self::stringValue($query['status'] ?? ''),
            'search'   => self::stringValue($query['search'] ?? ''),
            'acc'      => $acc,
            'kategori' => $kategori,
            'teknisi'  => max(0, (int) self::stringValue($query['teknisi'] ?? '0')),
            'per_page' => $perPage,
            'page'     => max(1, (int) self::stringValue($query['page'] ?? '1')),
        ];
    }

    private static function stringValue($value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
