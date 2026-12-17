<?php

/**
 * Perhitungan metrik dashboard Kinerja Layanan IT:
 * KPI, tren, distribusi kategori, beban teknisi, SLA, dan tiket perlu perhatian.
 */
class KinerjaService
{
    private const PERIODE = [
        '30'  => ['label' => '30 hari terakhir', 'days' => 30, 'group' => 'day'],
        '90'  => ['label' => '90 hari terakhir', 'days' => 90, 'group' => 'week'],
        '365' => ['label' => '12 bulan terakhir', 'days' => 365, 'group' => 'month'],
    ];

    private KinerjaRepository $repo;

    public function __construct(mysqli $conn)
    {
        $this->repo = new KinerjaRepository($conn);
    }

    private static function responsTargetJam(string $prioritas): int
    {
        $map = defined('SLA_RESPONSE_JAM')
            ? SLA_RESPONSE_JAM
            : ['Tinggi' => 2, 'Sedang' => 8, 'Rendah' => 24];

        return (int) ($map[$prioritas] ?? $map['Sedang'] ?? 8);
    }

    private static function resolusiTargetHari(string $prioritas): int
    {
        $map = defined('SLA_RESOLUSI_HARI')
            ? SLA_RESOLUSI_HARI
            : ['Tinggi' => 2, 'Sedang' => 5, 'Rendah' => 7];

        return (int) ($map[$prioritas] ?? $map['Sedang'] ?? 5);
    }

    /**
     * @return array<string, mixed>
     */
    public function getData(string $periode): array
    {
        if (!isset(self::PERIODE[$periode])) {
            $periode = '30';
        }
        $cfg = self::PERIODE[$periode];

        $today = new DateTimeImmutable('today');
        $start = $today->modify('-' . ((int) $cfg['days'] - 1) . ' days');
        $endExclusive = $today->modify('+1 day');

        $startYmd = $start->format('Y-m-d');
        $endExclusiveYmd = $endExclusive->format('Y-m-d');

        $rows = $this->repo->getTicketsForRange($startYmd, $endExclusiveYmd);

        $total = 0;
        $pending = 0;
        $proses = 0;
        $selesai = 0;

        $responseTimes = [];
        $responseOnTime = 0;
        $resolutionTimes = [];
        $resolutionOnTime = 0;
        $overdueOpen = 0;

        $categories = [];
        foreach (tiketKategoriOptions() as $kat) {
            $categories[$kat] = 0;
        }

        $teknisiStats = [];
        $attentionItems = [];

        $buckets = $this->buildTrendBuckets($start, $endExclusive, $cfg['group']);
        $nowTs = time();

        foreach ($rows as $row) {
            $total++;

            $status = (string) ($row['status_penanganan'] ?? 'Pending');
            $prioritas = (string) ($row['prioritas'] ?? 'Sedang');
            $kategori = (string) ($row['kategori'] ?? 'Hardware');
            if (!isset($categories[$kategori])) {
                $kategori = 'Lainnya';
            }

            if ($status === 'Pending') {
                $pending++;
            } elseif ($status === 'Proses') {
                $proses++;
            } elseif ($status === 'Selesai') {
                $selesai++;
            }

            $isOpen = in_array($status, ['Pending', 'Proses'], true);

            $createdTs = !empty($row['created_at']) ? strtotime((string) $row['created_at']) : false;
            if ($createdTs === false) {
                $createdTs = strtotime((string) $row['tanggal']);
            }

            $firstRespTs = !empty($row['first_response_at']) ? strtotime((string) $row['first_response_at']) : false;
            $resolvedTs = !empty($row['resolved_at']) ? strtotime((string) $row['resolved_at']) : false;
            $responseTs = $firstRespTs !== false ? $firstRespTs : ($resolvedTs !== false ? $resolvedTs : false);

            $respDeadline = $createdTs !== false
                ? $createdTs + self::responsTargetJam($prioritas) * 3600
                : null;
            $resDeadline = $createdTs !== false
                ? $createdTs + self::resolusiTargetHari($prioritas) * 86400
                : null;

            if ($createdTs !== false && $responseTs !== false) {
                $responseTimes[] = max(0, $responseTs - $createdTs) / 3600;
                if ($respDeadline !== null && $responseTs <= $respDeadline) {
                    $responseOnTime++;
                }
            }

            if ($status === 'Selesai' && $createdTs !== false && $resolvedTs !== false) {
                $resolutionTimes[] = max(0, $resolvedTs - $createdTs) / 3600;
                if ($resDeadline !== null && $resolvedTs <= $resDeadline) {
                    $resolutionOnTime++;
                }
            }

            $terlambatResolusi = $isOpen && $resDeadline !== null && $nowTs > $resDeadline;
            $terlambatRespon = $isOpen && $responseTs === false && $respDeadline !== null && $nowTs > $respDeadline;
            $terlambatSla = $isOpen && ($terlambatResolusi || $terlambatRespon);
            if ($terlambatSla) {
                $overdueOpen++;
            }

            if ($isOpen) {
                $flags = [];
                if ($prioritas === 'Tinggi') {
                    $flags[] = 'Prioritas Tinggi';
                }
                if (empty($row['id_teknisi'])) {
                    $flags[] = 'Belum ditugaskan';
                }
                if ($terlambatResolusi || $terlambatRespon) {
                    $flags[] = 'Terlambat SLA';
                }
                if ($flags) {
                    $attentionItems[] = [
                        'id'           => (int) $row['id'],
                        'nomor_tiket'  => (string) ($row['nomor_tiket'] ?? ''),
                        'tanggal'      => (string) $row['tanggal'],
                        'kategori'     => $kategori,
                        'kerusakan'    => (string) ($row['rincian_kerusakan'] ?? ''),
                        'nama_ruangan' => (string) ($row['nama_ruangan'] ?? '-'),
                        'nama_teknisi' => (string) ($row['nama_teknisi'] ?? ''),
                        'status'       => $status,
                        'prioritas'    => $prioritas,
                        'flags'        => $flags,
                        'sort_overdue' => $terlambatSla ? 0 : 1,
                        'sort_priority'=> $prioritas === 'Tinggi' ? 0 : 1,
                        'sort_deadline'=> $resDeadline ?? PHP_INT_MAX,
                    ];
                }
            }

            // Distribusi kategori
            $categories[$kategori]++;

            // Beban kerja teknisi
            $idTeknisi = $row['id_teknisi'] !== null ? (int) $row['id_teknisi'] : 0;
            $namaTeknisi = trim((string) ($row['nama_teknisi'] ?? ''));
            if ($namaTeknisi === '') {
                $namaTeknisi = $idTeknisi > 0 ? 'Teknisi #' . $idTeknisi : 'Belum ditugaskan';
            }
            if (!isset($teknisiStats[$idTeknisi])) {
                $teknisiStats[$idTeknisi] = [
                    'id'           => $idTeknisi,
                    'nama'         => $namaTeknisi,
                    'total'        => 0,
                    'aktif'        => 0,
                    'selesai'      => 0,
                    'res_total'    => 0,
                    'res_ontime'   => 0,
                    'res_times'    => [],
                ];
            }
            $teknisiStats[$idTeknisi]['total']++;
            if ($isOpen) {
                $teknisiStats[$idTeknisi]['aktif']++;
            }
            if ($status === 'Selesai') {
                $teknisiStats[$idTeknisi]['selesai']++;
                if ($createdTs !== false && $resolvedTs !== false) {
                    $teknisiStats[$idTeknisi]['res_total']++;
                    $teknisiStats[$idTeknisi]['res_times'][] = max(0, $resolvedTs - $createdTs) / 3600;
                    if ($resDeadline !== null && $resolvedTs <= $resDeadline) {
                        $teknisiStats[$idTeknisi]['res_ontime']++;
                    }
                }
            }

            // Tren masuk/selesai berdasarkan tanggal laporan
            $bucketKey = $this->trendBucketKey((string) $row['tanggal'], $cfg['group'], $startYmd);
            if ($bucketKey !== null && isset($buckets[$bucketKey])) {
                $buckets[$bucketKey]['masuk']++;
                if ($status === 'Selesai') {
                    $buckets[$bucketKey]['selesai']++;
                }
            }
        }

        // Ringkasan KPI
        $avgResponse = $responseTimes ? array_sum($responseTimes) / count($responseTimes) : null;
        $avgResolution = $resolutionTimes ? array_sum($resolutionTimes) / count($resolutionTimes) : null;
        $responseMeasured = count($responseTimes);
        $resolutionMeasured = count($resolutionTimes);

        // Beban kerja teknisi
        $teknisiList = [];
        foreach ($teknisiStats as $stat) {
            $avgRes = $stat['res_times'] ? array_sum($stat['res_times']) / count($stat['res_times']) : null;
            $slaRes = $stat['res_total'] > 0
                ? (int) round($stat['res_ontime'] / $stat['res_total'] * 100)
                : null;
            $teknisiList[] = [
                'id'           => $stat['id'],
                'nama'         => $stat['nama'],
                'total'        => $stat['total'],
                'aktif'        => $stat['aktif'],
                'selesai'      => $stat['selesai'],
                'avg_resolusi_jam' => $avgRes,
                'sla_resolusi_persen' => $stat['id'] > 0 ? $slaRes : null,
            ];
        }
        usort($teknisiList, static function (array $a, array $b): int {
            $aUn = $a['id'] === 0 ? 1 : 0;
            $bUn = $b['id'] === 0 ? 1 : 0;
            if ($aUn !== $bUn) {
                return $aUn <=> $bUn;
            }
            if ($a['total'] !== $b['total']) {
                return $b['total'] <=> $a['total'];
            }
            return strcmp($a['nama'], $b['nama']);
        });

        usort($attentionItems, static function (array $a, array $b): int {
            return [$a['sort_overdue'], $a['sort_priority'], $a['sort_deadline']]
                <=> [$b['sort_overdue'], $b['sort_priority'], $b['sort_deadline']];
        });
        $attentionItems = array_slice($attentionItems, 0, 10);

        $kategoriLabels = [];
        $kategoriData = [];
        foreach ($categories as $nama => $jumlah) {
            if ($jumlah > 0) {
                $kategoriLabels[] = $nama;
                $kategoriData[] = $jumlah;
            }
        }

        $trend = array_values($buckets);

        return [
            'periode'        => $periode,
            'periode_label'  => $cfg['label'],
            'tanggal_mulai'  => $startYmd,
            'tanggal_selesai'=> $today->format('Y-m-d'),
            'summary'        => [
                'total'            => $total,
                'pending'          => $pending,
                'proses'           => $proses,
                'selesai'          => $selesai,
                'aktif'            => $pending + $proses,
                'completion_rate'  => $total > 0 ? (int) round($selesai / $total * 100) : 0,
                'avg_respons_jam'  => $avgResponse,
                'avg_resolusi_jam' => $avgResolution,
                'respons_terukur'  => $responseMeasured,
                'resolusi_terukur' => $resolutionMeasured,
            ],
            'sla'            => [
                'response_persen'       => $responseMeasured > 0
                    ? (int) round($responseOnTime / $responseMeasured * 100)
                    : null,
                'resolution_persen'     => $resolutionMeasured > 0
                    ? (int) round($resolutionOnTime / $resolutionMeasured * 100)
                    : null,
                'overdue_aktif'         => $overdueOpen,
            ],
            'target'         => [
                'response_jam' => defined('SLA_RESPONSE_JAM')
                    ? SLA_RESPONSE_JAM
                    : ['Tinggi' => 2, 'Sedang' => 8, 'Rendah' => 24],
                'resolusi_hari' => defined('SLA_RESOLUSI_HARI')
                    ? SLA_RESOLUSI_HARI
                    : ['Tinggi' => 2, 'Sedang' => 5, 'Rendah' => 7],
            ],
            'trend'          => [
                'labels' => array_column($trend, 'label'),
                'masuk'  => array_column($trend, 'masuk'),
                'selesai'=> array_column($trend, 'selesai'),
            ],
            'kategori'       => [
                'labels' => $kategoriLabels,
                'data'   => $kategoriData,
            ],
            'teknisi'        => $teknisiList,
            'perhatian'      => $attentionItems,
        ];
    }

    /**
     * @return array<string, array{key:string, label:string, masuk:int, selesai:int}>
     */
    private function buildTrendBuckets(DateTimeImmutable $start, DateTimeImmutable $endExclusive, string $group): array
    {
        $buckets = [];

        if ($group === 'day') {
            $cursor = $start;
            while ($cursor < $endExclusive) {
                $key = $cursor->format('Y-m-d');
                $buckets[$key] = ['key' => $key, 'label' => $cursor->format('d M'), 'masuk' => 0, 'selesai' => 0];
                $cursor = $cursor->modify('+1 day');
            }
            return $buckets;
        }

        if ($group === 'week') {
            $cursor = $start;
            $idx = 0;
            while ($cursor < $endExclusive) {
                $key = (string) $idx;
                $buckets[$key] = ['key' => $key, 'label' => $cursor->format('d M'), 'masuk' => 0, 'selesai' => 0];
                $cursor = $cursor->modify('+7 days');
                $idx++;
            }
            return $buckets;
        }

        $cursor = $start->modify('first day of this month');
        $lastMonth = $endExclusive->modify('-1 day')->format('Y-m');
        while ($cursor->format('Y-m') <= $lastMonth) {
            $key = $cursor->format('Y-m');
            $buckets[$key] = ['key' => $key, 'label' => $cursor->format('M Y'), 'masuk' => 0, 'selesai' => 0];
            $cursor = $cursor->modify('first day of next month');
        }

        return $buckets;
    }

    private function trendBucketKey(string $tanggal, string $group, string $startYmd): ?string
    {
        if ($group === 'day') {
            return $tanggal;
        }
        if ($group === 'month') {
            return substr($tanggal, 0, 7);
        }

        $tglTs = strtotime($tanggal . ' 00:00:00');
        $startTs = strtotime($startYmd . ' 00:00:00');
        if ($tglTs === false || $startTs === false) {
            return null;
        }
        $diffDays = (int) floor(($tglTs - $startTs) / 86400);
        if ($diffDays < 0) {
            return null;
        }
        return (string) intdiv($diffDays, 7);
    }
}
