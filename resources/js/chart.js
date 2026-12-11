let chartPromise;

window.simutuLoadChart = () => {
    chartPromise ??= import('chart.js/auto').then(({ default: Chart }) => {
        window.Chart = Chart;

        return Chart;
    });

    return chartPromise;
};

// Unduh grafik sebagai PNG. Sumbernya boleh <svg> (grafik buatan server) atau
// <canvas> (Chart.js). Judul dan keterangan ikut digambar di atas gambar supaya
// file yang dibagikan lewat WhatsApp tetap jelas isinya tanpa layar aslinya.
const namaFile = (teks) => {
    const dasar = (teks || 'grafik')
        .toString()
        .normalize('NFKD')
        .replace(/[^\w\s-]/g, '')
        .trim()
        .replace(/[\s_]+/g, '-')
        .toLowerCase()
        .slice(0, 80);

    return (dasar || 'grafik') + '.png';
};

const muatSvg = (svg) => new Promise((resolve, reject) => {
    const kotak = (svg.getAttribute('viewBox') || '').split(/[\s,]+/).map(Number);
    const lebar = kotak[2] || svg.clientWidth || 1100;
    const tinggi = kotak[3] || svg.clientHeight || 300;
    const salinan = svg.cloneNode(true);
    salinan.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
    salinan.setAttribute('width', lebar);
    salinan.setAttribute('height', tinggi);
    const url = URL.createObjectURL(new Blob([new XMLSerializer().serializeToString(salinan)], { type: 'image/svg+xml;charset=utf-8' }));
    const img = new Image();
    img.onload = () => {
        URL.revokeObjectURL(url);
        resolve({ gambar: img, lebar, tinggi });
    };
    img.onerror = (e) => {
        URL.revokeObjectURL(url);
        reject(e);
    };
    img.src = url;
});

window.simutuUnduhGrafik = async (sumber, { judul = '', keterangan = '', legenda = [], file = '' } = {}) => {
    if (!sumber) {
        return;
    }

    const { gambar, lebar, tinggi } = sumber instanceof HTMLCanvasElement
        ? { gambar: sumber, lebar: sumber.clientWidth || sumber.width, tinggi: sumber.clientHeight || sumber.height }
        : await muatSvg(sumber);

    const skala = 2;
    const tepi = 32;
    const font = 'Inter, "Segoe UI", system-ui, sans-serif';
    const kepala = (judul ? 30 : 0) + (keterangan ? 24 : 0) + (judul || keterangan ? 12 : 0);
    const kaki = legenda.length ? 36 : 0;

    const kanvas = document.createElement('canvas');
    kanvas.width = (lebar + tepi * 2) * skala;
    kanvas.height = (tinggi + tepi * 2 + kepala + kaki) * skala;
    const ctx = kanvas.getContext('2d');
    ctx.scale(skala, skala);
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, lebar + tepi * 2, tinggi + tepi * 2 + kepala + kaki);

    let y = tepi;
    ctx.textBaseline = 'top';
    if (judul) {
        ctx.fillStyle = '#111827';
        ctx.font = `600 20px ${font}`;
        ctx.fillText(judul, tepi, y, lebar);
        y += 30;
    }
    if (keterangan) {
        ctx.fillStyle = '#4b5563';
        ctx.font = `14px ${font}`;
        ctx.fillText(keterangan, tepi, y, lebar);
        y += 24;
    }
    if (judul || keterangan) {
        y += 12;
    }

    ctx.drawImage(gambar, tepi, y, lebar, tinggi);
    y += tinggi + 16;

    let x = tepi;
    ctx.font = `13px ${font}`;
    ctx.textBaseline = 'middle';
    legenda.forEach(({ label, warna = '#625d56', putus = false }) => {
        ctx.strokeStyle = warna;
        ctx.lineWidth = 3;
        ctx.setLineDash(putus ? [5, 4] : []);
        ctx.beginPath();
        ctx.moveTo(x, y + 8);
        ctx.lineTo(x + 20, y + 8);
        ctx.stroke();
        ctx.setLineDash([]);
        ctx.fillStyle = '#4b5563';
        ctx.fillText(label, x + 28, y + 8);
        x += 28 + ctx.measureText(label).width + 24;
    });

    kanvas.toBlob((blob) => {
        if (!blob) {
            return;
        }
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = namaFile(file || judul);
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    }, 'image/png');
};
