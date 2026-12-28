<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Prediksi Penjualan — Toko Edwinsantosoo</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen antialiased">
    <header class="bg-white border-b border-slate-200 sticky top-0 z-20">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold tracking-tight text-slate-900">
                    Prediksi Penjualan — Toko Edwinsantosoo
                </h1>
                <p class="text-sm text-slate-500">
                    Berbasis <code class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-mono text-xs">models_terbaik.pkl</code>
                    (7 target · Data terakhir: <span id="model-last-date" class="font-semibold text-slate-700">{{ $lastDate }}</span>)
                </p>
            </div>
            <div class="flex items-center gap-2">
                @if($serviceError)
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-medium bg-rose-100 text-rose-800 border border-rose-200">
                        <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                        Forecast Service Offline
                    </span>
                @else
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-medium bg-emerald-100 text-emerald-800 border border-emerald-200">
                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                        Forecast Service Siap
                    </span>
                @endif
            </div>
        </div>
    </header>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">
        <div id="error-banner" class="{{ $serviceError ? '' : 'hidden' }} rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">
            <div class="font-semibold mb-1">Perhatian</div>
            <div id="error-message">{{ $serviceError }}</div>
        </div>

        @if(!empty($meta['targets']))
            <section class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
                <h2 class="text-sm font-semibold text-slate-700 uppercase tracking-wider mb-3">Model Aktif di Bundle</h2>
                <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-3">
                    @foreach($meta['targets'] as $target)
                        <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3">
                            <div class="text-xs font-semibold text-slate-800">{{ $target['sheet'] ?? $target['key'] }}</div>
                            <div class="text-xs text-indigo-600 font-medium mt-0.5">{{ $target['model_type'] }} {{ $target['spesifikasi'] }}</div>
                            <div class="text-[11px] text-slate-500 mt-1">
                                Exog: {{ !empty($target['exog']) ? implode(', ', $target['exog']) : '—' }}
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6">
            <form id="predict-form" method="POST" action="{{ route('forecast.predict') }}" class="space-y-5">
                @csrf
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5 items-start">
                    <div>
                        <label for="start_date" class="block text-sm font-medium text-slate-700 mb-1.5">Tanggal Mulai</label>
                        <input
                            type="date"
                            id="start_date"
                            name="start_date"
                            value="{{ old('start_date', $defaultStart) }}"
                            min="{{ \Illuminate\Support\Carbon::parse($lastDate)->addDay()->toDateString() }}"
                            required
                            class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm shadow-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 outline-none"
                        >
                    </div>

                    <div>
                        <label for="end_date" class="block text-sm font-medium text-slate-700 mb-1.5">Tanggal Akhir</label>
                        <input
                            type="date"
                            id="end_date"
                            name="end_date"
                            value="{{ old('end_date', $defaultEnd) }}"
                            min="{{ \Illuminate\Support\Carbon::parse($lastDate)->addDay()->toDateString() }}"
                            required
                            class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm shadow-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 outline-none"
                        >
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                    <p class="text-xs text-slate-500">
                        Prediksi dihitung otomatis secara recursive bridge dari <span class="font-medium">{{ $lastDate }}</span> hingga tanggal akhir yang dipilih (nilai &ge; 0).
                    </p>
                    <button
                        type="submit"
                        id="submit-btn"
                        class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 text-white font-semibold text-sm px-5 py-2.5 shadow-sm transition cursor-pointer"
                    >
                        <svg id="submit-spinner" class="hidden animate-spin h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                        </svg>
                        <span>Jalankan Prediksi</span>
                    </button>
                </div>
            </form>
        </section>

        <section id="results-section" class="{{ $result ? '' : 'hidden' }} space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2.5">
                    <h2 class="text-lg font-bold text-slate-900">
                        Hasil Prediksi <span id="range-label" class="text-indigo-600"></span>
                    </h2>
                    <span id="gap-badge" class="hidden inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-900 border border-amber-300">
                        <svg class="w-3.5 h-3.5 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86l-7.5 13A1 1 0 003.65 18.5h16.7a1 1 0 00.86-1.5l-7.5-13a1 1 0 00-1.72 0z" />
                        </svg>
                        <span id="gap-badge-text"></span>
                    </span>
                </div>

                <button
                    type="button"
                    id="export-csv-btn"
                    class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-medium text-sm px-4 py-2 shadow-sm transition cursor-pointer"
                >
                    <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                    </svg>
                    Export CSV
                </button>
            </div>

            <div id="summary-cards" class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-3"></div>

            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-4">
                    <h3 class="text-base font-semibold text-slate-800">Grafik Prediksi Harian</h3>
                    <div class="flex flex-wrap gap-2 text-xs">
                        <button type="button" data-chart-mode="all" class="chart-mode-btn px-3 py-1.5 rounded-lg bg-indigo-600 text-white font-medium">Semua Target</button>
                        <button type="button" data-chart-mode="main" class="chart-mode-btn px-3 py-1.5 rounded-lg bg-slate-100 text-slate-700 font-medium">Total Order &amp; Quantity</button>
                        <button type="button" data-chart-mode="tops" class="chart-mode-btn px-3 py-1.5 rounded-lg bg-slate-100 text-slate-700 font-medium">Top 1 – Top 5</button>
                    </div>
                </div>
                <div class="relative h-80 w-full">
                    <canvas id="forecast-chart"></canvas>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
                    <h3 class="text-base font-semibold text-slate-800">Rincian Prediksi Per Hari</h3>
                    <span id="days-count" class="text-xs font-medium text-slate-500"></span>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-slate-600 text-xs uppercase tracking-wider">
                            <tr>
                                <th class="px-4 py-3 text-left font-semibold">Tanggal</th>
                                <th class="px-4 py-3 text-right font-semibold">Total Order</th>
                                <th class="px-4 py-3 text-right font-semibold">Quantity</th>
                                <th class="px-4 py-3 text-right font-semibold">Top 1</th>
                                <th class="px-4 py-3 text-right font-semibold">Top 2</th>
                                <th class="px-4 py-3 text-right font-semibold">Top 3</th>
                                <th class="px-4 py-3 text-right font-semibold">Top 4</th>
                                <th class="px-4 py-3 text-right font-semibold">Top 5</th>
                            </tr>
                        </thead>
                        <tbody id="daily-table-body" class="divide-y divide-slate-100 bg-white"></tbody>
                    </table>
                </div>
            </div>
        </section>
    </main>

    <script>
        const TARGET_CONFIG = [
            { key: 'total_order', label: 'Total_Order', color: '#4f46e5', group: 'main' },
            { key: 'quantity', label: 'Quantity', color: '#0ea5e9', group: 'main' },
            { key: 'top-1', label: 'Top 1', color: '#10b981', group: 'tops' },
            { key: 'top-2', label: 'Top 2', color: '#f59e0b', group: 'tops' },
            { key: 'top-3', label: 'Top 3', color: '#ef4444', group: 'tops' },
            { key: 'top-4', label: 'Top 4', color: '#8b5cf6', group: 'tops' },
            { key: 'top-5', label: 'Top 5', color: '#ec4899', group: 'tops' },
        ];

        const initialResult = @json($result);
        let currentResult = initialResult;
        let currentChartMode = 'all';
        let chartInstance = null;

        const form = document.getElementById('predict-form');
        const submitBtn = document.getElementById('submit-btn');
        const submitSpinner = document.getElementById('submit-spinner');
        const errorBanner = document.getElementById('error-banner');
        const errorMessage = document.getElementById('error-message');
        const resultsSection = document.getElementById('results-section');

        function showError(msg) {
            errorMessage.textContent = msg;
            errorBanner.classList.remove('hidden');
        }

        function hideError() {
            errorBanner.classList.add('hidden');
        }

        function formatNum(n) {
            return Number(n || 0).toLocaleString('id-ID', {
                minimumFractionDigits: 1,
                maximumFractionDigits: 1,
            });
        }

        function renderResult(data) {
            if (!data || !data.meta || !data.summary || !Array.isArray(data.daily)) return;
            currentResult = data;
            resultsSection.classList.remove('hidden');

            document.getElementById('range-label').textContent = `${data.meta.start_date} s.d. ${data.meta.end_date}`;
            document.getElementById('days-count').textContent = `${data.daily.length} hari`;

            const gapBadge = document.getElementById('gap-badge');
            const gapBadgeText = document.getElementById('gap-badge-text');
            if (Number(data.meta.gap_days) > 0) {
                gapBadgeText.textContent = `Gap ${data.meta.gap_days} hari dari ${data.meta.last_date}`;
                gapBadge.classList.remove('hidden');
            } else {
                gapBadge.classList.add('hidden');
            }

            const cardsContainer = document.getElementById('summary-cards');
            cardsContainer.innerHTML = TARGET_CONFIG.map(cfg => {
                const val = data.summary[cfg.key] ?? 0;
                return `
                    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold text-slate-500">${cfg.label}</span>
                            <span class="w-2.5 h-2.5 rounded-full" style="background-color: ${cfg.color}"></span>
                        </div>
                        <div class="mt-2 text-2xl font-bold text-slate-900">${formatNum(val)}</div>
                        <div class="text-[11px] text-slate-400 mt-0.5">Total rentang</div>
                    </div>
                `;
            }).join('');

            const tbody = document.getElementById('daily-table-body');
            tbody.innerHTML = data.daily.map(row => `
                <tr class="hover:bg-slate-50/80 transition">
                    <td class="px-4 py-2.5 font-mono text-xs text-slate-700 whitespace-nowrap">${row.date}</td>
                    <td class="px-4 py-2.5 text-right font-semibold text-slate-900">${formatNum(row['total_order'])}</td>
                    <td class="px-4 py-2.5 text-right font-semibold text-slate-900">${formatNum(row['quantity'])}</td>
                    <td class="px-4 py-2.5 text-right text-slate-700">${formatNum(row['top-1'])}</td>
                    <td class="px-4 py-2.5 text-right text-slate-700">${formatNum(row['top-2'])}</td>
                    <td class="px-4 py-2.5 text-right text-slate-700">${formatNum(row['top-3'])}</td>
                    <td class="px-4 py-2.5 text-right text-slate-700">${formatNum(row['top-4'])}</td>
                    <td class="px-4 py-2.5 text-right text-slate-700">${formatNum(row['top-5'])}</td>
                </tr>
            `).join('');

            renderChart();
        }

        function renderChart() {
            if (!currentResult || !Array.isArray(currentResult.daily)) return;
            const ctx = document.getElementById('forecast-chart').getContext('2d');
            const labels = currentResult.daily.map(r => r.date);

            const filteredTargets = TARGET_CONFIG.filter(cfg => {
                if (currentChartMode === 'all') return true;
                return cfg.group === currentChartMode;
            });

            const datasets = filteredTargets.map(cfg => ({
                label: cfg.label,
                data: currentResult.daily.map(r => r[cfg.key]),
                borderColor: cfg.color,
                backgroundColor: cfg.color + '20',
                borderWidth: 2,
                pointRadius: currentResult.daily.length > 45 ? 0 : 2.5,
                tension: 0.25,
            }));

            if (chartInstance) {
                chartInstance.destroy();
            }

            chartInstance = new Chart(ctx, {
                type: 'line',
                data: { labels, datasets },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { position: 'bottom' },
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                        },
                    },
                },
            });
        }

        document.querySelectorAll('.chart-mode-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                currentChartMode = btn.dataset.chartMode;
                document.querySelectorAll('.chart-mode-btn').forEach(b => {
                    b.classList.remove('bg-indigo-600', 'text-white');
                    b.classList.add('bg-slate-100', 'text-slate-700');
                });
                btn.classList.remove('bg-slate-100', 'text-slate-700');
                btn.classList.add('bg-indigo-600', 'text-white');
                renderChart();
            });
        });

        document.getElementById('export-csv-btn').addEventListener('click', () => {
            if (!currentResult || !Array.isArray(currentResult.daily)) return;
            const headers = ['date', 'total_order', 'quantity', 'top-1', 'top-2', 'top-3', 'top-4', 'top-5'];
            const lines = [headers.join(',')];
            for (const row of currentResult.daily) {
                lines.push(headers.map(h => row[h] ?? 0).join(','));
            }
            const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `prediksi-toko-edwinsantosoo-${currentResult.meta.start_date}-${currentResult.meta.end_date}.csv`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(url);
        });

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            hideError();
            submitBtn.disabled = true;
            submitSpinner.classList.remove('hidden');

            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({
                        start_date: document.getElementById('start_date').value,
                        end_date: document.getElementById('end_date').value,
                    }),
                });

                const payload = await response.json();
                if (!response.ok) {
                    const validationMsg = payload.errors ? Object.values(payload.errors).flat().join(' ') : null;
                    showError(validationMsg || payload.message || 'Gagal menjalankan prediksi.');
                    return;
                }

                renderResult(payload);
            } catch (err) {
                showError('Terjadi kesalahan jaringan saat menghubungi server Laravel.');
            } finally {
                submitBtn.disabled = false;
                submitSpinner.classList.add('hidden');
            }
        });

        if (initialResult) {
            renderResult(initialResult);
        }
    </script>
</body>
</html>
