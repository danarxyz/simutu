{{--
    Skrip grafik Laporan RS, dimuat sekali lewat @assets. Dulu disalin utuh ke
    setiap baris tabel. Datanya dibaca dari atribut data-* elemen akar, yang
    diperbarui Livewire setiap render.
--}}
<script>
    window.simutuRsTheme = () => {
        const isDark = document.documentElement.classList.contains('dark');

        return {
            gridColor: isDark ? 'rgba(255,255,255,0.1)' : 'rgba(0,0,0,0.1)',
            labelColor: isDark ? '#9ca3af' : '#4b5563',
            sysFont: window.getComputedStyle(document.body).fontFamily || 'inherit',
            tooltip: {
                backgroundColor: isDark ? '#1f2937' : '#ffffff',
                titleColor: isDark ? '#f3f4f6' : '#111827',
                bodyColor: isDark ? '#d1d5db' : '#374151',
                borderColor: isDark ? '#374151' : '#e5e7eb',
                borderWidth: 1,
                padding: 12,
                boxPadding: 6,
            },
        };
    };

    // Grafik komparasi: capaian akumulasi tiap indikator dibanding target.
    window.simutuRsBarChart = () => ({
        async initChart() {
            const Chart = await window.simutuLoadChart();
            const rows = JSON.parse(this.$root.dataset.rows || '[]');
            const labels = rows.map(r => r.judul && r.judul.length > 35 ? r.judul.substring(0, 35) + '...' : (r.judul || ''));
            // Data kosong tetap kosong, jangan digambar sebagai 0.
            const capaian = rows.map(r => r.akumulasi_capaian ?? null);
            const target = rows.map(r => r.target_value ?? null);
            const suffixes = rows.map(r => r.satuan_suffix ?? '%');
            const uniqSuffix = [...new Set(suffixes)];
            const axisSuffix = uniqSuffix.length === 1 ? uniqSuffix[0] : '';

            const { gridColor, labelColor, sysFont, tooltip } = window.simutuRsTheme();
            const ctx = this.$refs.barCanvas.getContext('2d');
            const existing = Chart.getChart(ctx);
            if (existing) existing.destroy();

            new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: labels,
                    datasets: [
                        { label: 'Target', data: target, backgroundColor: '#1e3a5f', borderRadius: 4 },
                        { label: 'Capaian Akumulasi RS', data: capaian, backgroundColor: '#d97706', borderRadius: 4 },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', axis: 'y', intersect: false },
                    layout: { padding: { top: 10, right: 10, bottom: 10, left: 10 } },
                    indexAxis: 'y',
                    scales: {
                        y: {
                            grid: { display: false },
                            ticks: { autoSkip: false, color: labelColor, font: { family: sysFont, size: 11 } },
                        },
                        x: {
                            beginAtZero: true,
                            grace: axisSuffix === '%' ? 0 : '5%',
                            suggestedMax: axisSuffix === '%' ? 100 : undefined,
                            grid: { color: gridColor },
                            ticks: { color: labelColor, font: { family: sysFont, size: 12 }, callback: v => v + axisSuffix },
                        },
                    },
                    plugins: {
                        legend: {
                            display: true,
                            position: 'top',
                            labels: { color: labelColor, font: { family: sysFont, size: 13 }, usePointStyle: true, boxWidth: 8, padding: 20 },
                        },
                        tooltip: {
                            ...tooltip,
                            callbacks: {
                                title: items => rows[items[0].dataIndex]?.judul ?? '',
                                label: ctx => ' ' + ctx.dataset.label + ': ' + (ctx.raw === null ? '-' : ctx.parsed.x + (suffixes[ctx.dataIndex] ?? '')),
                            },
                        },
                    },
                },
            });
        },
    });

    // Grafik tren per indikator, digambar saat baris detail dibuka.
    window.simutuRsTrendChart = () => ({
        async initChart() {
            const Chart = await window.simutuLoadChart();
            const { labels, data, target, suffix } = JSON.parse(this.$root.dataset.trend);

            // Skala Y adaptif: zoom ke rentang data, tapi target tetap tampak.
            const points = data.filter(v => v !== null && v !== undefined);
            if (target !== null && target !== undefined) points.push(target);
            let yMin, yMax;
            if (points.length) {
                const lo = Math.min(...points);
                const hi = Math.max(...points);
                const pad = Math.max((hi - lo) * 0.15, 2); // min padding 2% agar tak terlalu sempit
                yMin = Math.max(0, Math.floor(lo - pad));
                yMax = Math.ceil(hi + pad);
                // Sumbu berhenti di 100% kecuali datanya memang di atas itu (rasio keuangan).
                if (suffix === '%' && hi <= 100) yMax = Math.min(yMax, 100);
            }

            const { gridColor, labelColor, sysFont, tooltip } = window.simutuRsTheme();
            const ctx = this.$refs.canvas.getContext('2d');
            const existing = Chart.getChart(ctx);
            if (existing) existing.destroy();

            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [
                        {
                            label: 'Target' + (target !== null ? ' (' + target + suffix + ')' : ''),
                            data: labels.map(() => target),
                            borderColor: '#1e3a5f',
                            borderWidth: 2,
                            borderDash: [5, 5],
                            pointRadius: 0,
                            fill: false,
                            hidden: target === null,
                            order: 2,
                        },
                        {
                            label: 'Capaian RS' + (suffix.trim() ? ' (' + suffix.trim() + ')' : ''),
                            data: data,
                            borderColor: '#d97706',
                            borderWidth: 2.5,
                            tension: 0,
                            fill: false,
                            pointBackgroundColor: '#ffffff',
                            pointBorderColor: '#d97706',
                            pointBorderWidth: 2,
                            pointRadius: 5,
                            pointHoverRadius: 7,
                            spanGaps: true,
                            order: 1,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    layout: { padding: { top: 10, right: 20, bottom: 10, left: 10 } },
                    scales: {
                        x: {
                            grid: { color: gridColor, drawBorder: false },
                            ticks: { color: labelColor, font: { family: sysFont, size: 12 } },
                        },
                        y: {
                            min: yMin,
                            max: yMax,
                            grid: { color: gridColor, drawBorder: false },
                            ticks: { color: labelColor, font: { family: sysFont, size: 12 }, callback: v => v + suffix },
                        },
                    },
                    plugins: {
                        legend: {
                            display: true,
                            position: 'bottom',
                            labels: { color: labelColor, font: { family: sysFont, size: 13 }, usePointStyle: true, boxWidth: 8, padding: 20 },
                        },
                        tooltip: {
                            ...tooltip,
                            callbacks: { label: ctx => ' ' + ctx.dataset.label + ': ' + ctx.parsed.y + suffix },
                        },
                    },
                },
            });
        },
    });
</script>
