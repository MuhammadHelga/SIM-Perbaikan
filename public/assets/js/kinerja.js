let kinerjaTrendChart = null;
let kinerjaKategoriChart = null;

function kinerjaThemeColor(name, fallback) {
    const value = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
    return value || fallback;
}

function readKinerjaData() {
    const el = document.getElementById('kinerjaDataJson');
    if (!el) return { trend: { labels: [], masuk: [], selesai: [] }, kategori: { labels: [], data: [] } };
    try {
        const parsed = JSON.parse(el.textContent);
        return {
            trend: parsed.trend || { labels: [], masuk: [], selesai: [] },
            kategori: parsed.kategori || { labels: [], data: [] },
        };
    } catch (e) {
        return { trend: { labels: [], masuk: [], selesai: [] }, kategori: { labels: [], data: [] } };
    }
}

function renderKinerjaCharts() {
    if (typeof Chart === 'undefined') return;

    const data = readKinerjaData();
    const textColor = kinerjaThemeColor('--chart-text', '#64748b');
    const gridColor = kinerjaThemeColor('--chart-grid', '#f1f5f9');
    const palette = ['#2563eb', '#38bdf8', '#f59e0b', '#ef4444', '#10b981', '#64748b', '#8b5cf6', '#14b8a6'];

    const trendCanvas = document.getElementById('kinerjaTrendChart');
    if (trendCanvas) {
        if (kinerjaTrendChart) kinerjaTrendChart.destroy();
        kinerjaTrendChart = new Chart(trendCanvas, {
            type: 'line',
            data: {
                labels: data.trend.labels || [],
                datasets: [
                    {
                        label: 'Masuk',
                        data: data.trend.masuk || [],
                        borderColor: '#2563eb',
                        backgroundColor: 'rgba(37, 99, 235, 0.12)',
                        fill: true,
                        tension: 0.3,
                        pointRadius: 2,
                        pointHoverRadius: 4,
                        borderWidth: 2
                    },
                    {
                        label: 'Selesai',
                        data: data.trend.selesai || [],
                        borderColor: '#16a34a',
                        backgroundColor: 'rgba(22, 163, 74, 0.10)',
                        fill: true,
                        tension: 0.3,
                        pointRadius: 2,
                        pointHoverRadius: 4,
                        borderWidth: 2
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: {
                        labels: {
                            color: textColor,
                            usePointStyle: true,
                            pointStyle: 'circle',
                            boxWidth: 8,
                            boxHeight: 8
                        }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { color: textColor, maxRotation: 0, autoSkip: true, maxTicksLimit: 10 }
                    },
                    y: {
                        beginAtZero: true,
                        ticks: { color: textColor, precision: 0 },
                        grid: { color: gridColor }
                    }
                }
            }
        });
    }

    const kategoriCanvas = document.getElementById('kinerjaKategoriChart');
    if (kategoriCanvas) {
        if (kinerjaKategoriChart) kinerjaKategoriChart.destroy();
        const labels = Array.isArray(data.kategori.labels) ? data.kategori.labels : [];
        const values = Array.isArray(data.kategori.data) ? data.kategori.data : [];
        const empty = labels.length === 0;
        const chartLabels = empty ? ['Belum ada data'] : labels;
        const chartValues = empty ? [1] : values;
        const chartColors = empty ? ['#e2e8f0'] : chartLabels.map(function (_, i) { return palette[i % palette.length]; });

        kinerjaKategoriChart = new Chart(kategoriCanvas, {
            type: 'doughnut',
            data: {
                labels: chartLabels,
                datasets: [{
                    data: chartValues,
                    backgroundColor: chartColors,
                    borderColor: chartColors,
                    borderWidth: 0,
                    hoverOffset: 8
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '65%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            color: textColor,
                            usePointStyle: true,
                            pointStyle: 'circle',
                            boxWidth: 8,
                            boxHeight: 8,
                            padding: 12
                        }
                    }
                }
            }
        });
    }
}

document.addEventListener('DOMContentLoaded', renderKinerjaCharts);
document.addEventListener('themechange', renderKinerjaCharts);
