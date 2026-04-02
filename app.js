// === DOM Elements ===
const form = document.getElementById('analysisForm');
const dashboard = document.getElementById('dashboard');
const placeholder = document.getElementById('placeholder');
const loading = document.getElementById('loading');
const errorToast = document.getElementById('errorToast');
const btnAnalizar = document.getElementById('btnAnalizar');

// Metric elements
const metPrecio = document.getElementById('metPrecio');
const metVol = document.getElementById('metVol');
const metProb = document.getElementById('metProb');
const metMaxGan = document.getElementById('metMaxGan');
const metBreakeven = document.getElementById('metBreakeven');
const metPrima = document.getElementById('metPrima');
const percentilesRow = document.getElementById('percentilesRow');

// Chart instances
let chartPnL = null;
let chartDist = null;

// === Form Submit ===
form.addEventListener('submit', async (e) => {
    e.preventDefault();
    hideError();

    const payload = {
        ticker: document.getElementById('ticker').value.trim().toUpperCase(),
        mercado: document.getElementById('mercado').value,
        cantAcciones: parseInt(document.getElementById('cantAcciones').value),
        cantCalls: parseInt(document.getElementById('cantCalls').value),
        strike: parseFloat(document.getElementById('strike').value),
        primaPorLote: parseFloat(document.getElementById('primaPorLote').value),
        diasVencimiento: parseInt(document.getElementById('diasVencimiento').value),
    };

    showLoading(true);

    try {
        const res = await fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        });

        const data = await res.json();

        if (data.error) {
            throw new Error(data.error);
        }

        renderDashboard(data);
    } catch (err) {
        showError(err.message || 'Error al conectar con el servidor');
    } finally {
        showLoading(false);
    }
});

// === Render Dashboard ===
function renderDashboard(data) {
    placeholder.style.display = 'none';
    dashboard.classList.remove('hidden');

    // Metrics
    metPrecio.textContent = '$' + formatNum(data.precioActual);
    metVol.textContent = data.volAnual.toFixed(1) + '%';
    metProb.textContent = data.probSuperarStrike.toFixed(1) + '%';
    metMaxGan.textContent = '$' + formatNum(data.maxGanancia);
    metBreakeven.textContent = data.breakevenSuperior != null
        ? '$' + formatNum(data.breakevenSuperior)
        : 'N/A';
    metPrima.textContent = '$' + formatNum(data.primaTotal);

    // Percentiles
    const percs = data.percentiles;
    const keys = [5, 10, 25, 50, 75, 90, 95];
    percentilesRow.innerHTML = keys
        .map(k => `<td>$${formatNum(percs[k] || 0)}</td>`)
        .join('');

    // Charts
    renderPnLChart(data);
    renderDistChart(data);
}

// === P&L Chart ===
function renderPnLChart(data) {
    const ctx = document.getElementById('chartPnL').getContext('2d');

    if (chartPnL) chartPnL.destroy();

    const labels = data.pnlCurva.map(p => p.precio);
    const pnlData = data.pnlCurva.map(p => p.pnlTotal);

    // Split into positive/negative for coloring
    const positiveData = pnlData.map(v => v >= 0 ? v : null);
    const negativeData = pnlData.map(v => v < 0 ? v : null);

    chartPnL = new Chart(ctx, {
        type: 'line',
        data: {
            labels,
            datasets: [
                {
                    label: 'Ganancia',
                    data: positiveData,
                    borderColor: '#3fb950',
                    backgroundColor: 'rgba(63, 185, 80, 0.1)',
                    fill: 'origin',
                    pointRadius: 0,
                    borderWidth: 2,
                    spanGaps: false,
                },
                {
                    label: 'Perdida',
                    data: negativeData,
                    borderColor: '#f85149',
                    backgroundColor: 'rgba(248, 81, 73, 0.1)',
                    fill: 'origin',
                    pointRadius: 0,
                    borderWidth: 2,
                    spanGaps: false,
                },
                {
                    label: 'P&L Total',
                    data: pnlData,
                    borderColor: '#58a6ff',
                    backgroundColor: 'transparent',
                    pointRadius: 0,
                    borderWidth: 1.5,
                    borderDash: [],
                },
            ],
        },
        options: {
            responsive: true,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: {
                    display: true,
                    labels: { color: '#8b949e', font: { size: 10 } },
                },
                annotation: undefined,
                tooltip: {
                    backgroundColor: '#161b22',
                    borderColor: '#30363d',
                    borderWidth: 1,
                    titleColor: '#c9d1d9',
                    bodyColor: '#c9d1d9',
                    callbacks: {
                        title: (items) => 'Precio: $' + formatNum(items[0].label),
                        label: (item) => {
                            if (item.datasetIndex === 2) {
                                return 'P&L: $' + formatNum(item.raw);
                            }
                            return null;
                        },
                    },
                },
            },
            scales: {
                x: {
                    type: 'linear',
                    title: { display: true, text: 'Precio Futuro ($)', color: '#8b949e' },
                    ticks: { color: '#8b949e', callback: v => '$' + formatNum(v) },
                    grid: { color: 'rgba(48,54,61,0.5)' },
                },
                y: {
                    title: { display: true, text: 'P&L ($)', color: '#8b949e' },
                    ticks: { color: '#8b949e', callback: v => '$' + formatNum(v) },
                    grid: { color: 'rgba(48,54,61,0.5)' },
                },
            },
        },
        plugins: [verticalLinesPlugin(data)],
    });
}

// === Distribution Chart ===
function renderDistChart(data) {
    const ctx = document.getElementById('chartDist').getContext('2d');

    if (chartDist) chartDist.destroy();

    const labels = data.distribucion.map(d => d.precio);
    const densidades = data.distribucion.map(d => d.densidad);

    chartDist = new Chart(ctx, {
        type: 'line',
        data: {
            labels,
            datasets: [{
                label: 'Densidad',
                data: densidades,
                borderColor: '#58a6ff',
                backgroundColor: 'rgba(88, 166, 255, 0.15)',
                fill: true,
                pointRadius: 0,
                borderWidth: 2,
            }],
        },
        options: {
            responsive: true,
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#161b22',
                    borderColor: '#30363d',
                    borderWidth: 1,
                    titleColor: '#c9d1d9',
                    bodyColor: '#c9d1d9',
                    callbacks: {
                        title: (items) => 'Precio: $' + formatNum(items[0].label),
                    },
                },
            },
            scales: {
                x: {
                    type: 'linear',
                    title: { display: true, text: 'Precio al Vencimiento ($)', color: '#8b949e' },
                    ticks: { color: '#8b949e', callback: v => '$' + formatNum(v) },
                    grid: { color: 'rgba(48,54,61,0.5)' },
                },
                y: {
                    title: { display: true, text: 'Densidad', color: '#8b949e' },
                    ticks: { color: '#8b949e' },
                    grid: { color: 'rgba(48,54,61,0.5)' },
                },
            },
        },
        plugins: [{
            id: 'strikeLineDist',
            afterDraw(chart) {
                const strike = data.strike;
                const xScale = chart.scales.x;
                const yScale = chart.scales.y;
                const x = xScale.getPixelForValue(strike);

                if (x >= xScale.left && x <= xScale.right) {
                    const ctx = chart.ctx;
                    ctx.save();
                    ctx.beginPath();
                    ctx.strokeStyle = '#f85149';
                    ctx.lineWidth = 1.5;
                    ctx.setLineDash([6, 4]);
                    ctx.moveTo(x, yScale.top);
                    ctx.lineTo(x, yScale.bottom);
                    ctx.stroke();

                    ctx.fillStyle = '#f85149';
                    ctx.font = '10px monospace';
                    ctx.textAlign = 'center';
                    ctx.fillText('Strike', x, yScale.top - 4);
                    ctx.restore();
                }
            },
        }],
    });
}

// === Chart Plugin: Vertical Reference Lines ===
function verticalLinesPlugin(data) {
    return {
        id: 'verticalLines',
        afterDraw(chart) {
            const xScale = chart.scales.x;
            const yScale = chart.scales.y;
            const ctx = chart.ctx;

            const lines = [
                { value: data.precioActual, color: '#58a6ff', label: 'Actual' },
                { value: data.strike, color: '#f85149', label: 'Strike' },
            ];

            if (data.breakevenSuperior != null) {
                lines.push({ value: data.breakevenSuperior, color: '#d29922', label: 'B/E' });
            }

            lines.forEach(line => {
                const x = xScale.getPixelForValue(line.value);
                if (x < xScale.left || x > xScale.right) return;

                ctx.save();
                ctx.beginPath();
                ctx.strokeStyle = line.color;
                ctx.lineWidth = 1.5;
                ctx.setLineDash([6, 4]);
                ctx.moveTo(x, yScale.top);
                ctx.lineTo(x, yScale.bottom);
                ctx.stroke();

                ctx.fillStyle = line.color;
                ctx.font = '10px monospace';
                ctx.textAlign = 'center';
                ctx.fillText(line.label, x, yScale.top - 4);
                ctx.restore();
            });

            // Zero line
            const y0 = yScale.getPixelForValue(0);
            if (y0 >= yScale.top && y0 <= yScale.bottom) {
                ctx.save();
                ctx.beginPath();
                ctx.strokeStyle = '#484f58';
                ctx.lineWidth = 1;
                ctx.setLineDash([4, 4]);
                ctx.moveTo(xScale.left, y0);
                ctx.lineTo(xScale.right, y0);
                ctx.stroke();
                ctx.restore();
            }
        },
    };
}

// === Helpers ===
function formatNum(n) {
    if (n == null) return '-';
    const num = parseFloat(n);
    if (isNaN(num)) return '-';
    return num.toLocaleString('es-AR', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
}

function showLoading(show) {
    loading.classList.toggle('hidden', !show);
    btnAnalizar.disabled = show;
    btnAnalizar.textContent = show ? 'Analizando...' : 'Analizar';
}

function showError(msg) {
    errorToast.textContent = msg;
    errorToast.classList.remove('hidden');
    setTimeout(() => errorToast.classList.add('hidden'), 6000);
}

function hideError() {
    errorToast.classList.add('hidden');
}

// =============================================
// === Config Modal ===
// =============================================
const configModal = document.getElementById('configModal');
const btnConfig = document.getElementById('btnConfig');
const btnCloseModal = document.getElementById('btnCloseModal');
const btnSaveIOL = document.getElementById('btnSaveIOL');
const btnSaveDB = document.getElementById('btnSaveDB');
const iolStatus = document.getElementById('iolStatus');
const dbStatus = document.getElementById('dbStatus');

btnConfig.addEventListener('click', () => openConfigModal());
btnCloseModal.addEventListener('click', () => closeConfigModal());
configModal.addEventListener('click', (e) => {
    if (e.target === configModal) closeConfigModal();
});

function openConfigModal() {
    configModal.classList.remove('hidden');
    loadConfigStatus();
}

function closeConfigModal() {
    configModal.classList.add('hidden');
}

async function loadConfigStatus() {
    try {
        const res = await fetch('config_api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'get' }),
        });
        const data = await res.json();

        // IOL
        if (data.iol) {
            document.getElementById('iolUsername').value = data.iol.username || '';
            if (data.iol.hasPassword) {
                document.getElementById('iolPassword').placeholder = '(guardada)';
            }
            setStatus(iolStatus, data.tokenActive ? 'ok' : (data.iol.hasPassword ? 'pending' : ''));
        }

        // DB
        if (data.db) {
            document.getElementById('dbHost').value = data.db.host || 'localhost';
            document.getElementById('dbPort').value = data.db.port || 3306;
            document.getElementById('dbDatabase').value = data.db.database || '';
            document.getElementById('dbUsername').value = data.db.username || 'root';
            if (data.db.hasPassword) {
                document.getElementById('dbPassword').placeholder = '(guardada)';
            }
            setStatus(dbStatus, data.db.database ? 'pending' : '');
        }
    } catch (err) {
        // Config file might not exist yet
    }
}

function setStatus(el, status) {
    el.className = 'status-badge';
    el.textContent = '';
    if (status === 'ok') {
        el.classList.add('ok');
        el.textContent = 'OK';
    } else if (status === 'error') {
        el.classList.add('error');
        el.textContent = 'ERROR';
    } else if (status === 'pending') {
        el.classList.add('pending');
        el.textContent = 'SIN TESTEAR';
    }
}

function showFeedback(btn, message, isError) {
    let fb = btn.nextElementSibling;
    if (!fb || !fb.classList.contains('config-feedback')) {
        fb = document.createElement('div');
        fb.className = 'config-feedback';
        btn.parentNode.insertBefore(fb, btn.nextSibling);
    }
    fb.textContent = message;
    fb.className = 'config-feedback ' + (isError ? 'error' : 'success');
    setTimeout(() => fb.remove(), 5000);
}

// Save IOL
btnSaveIOL.addEventListener('click', async () => {
    const username = document.getElementById('iolUsername').value.trim();
    const password = document.getElementById('iolPassword').value;

    if (!username || !password) {
        showFeedback(btnSaveIOL, 'Usuario y contrasena son requeridos', true);
        return;
    }

    btnSaveIOL.disabled = true;
    btnSaveIOL.textContent = 'Conectando...';

    try {
        const res = await fetch('config_api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'save_iol', username, password }),
        });
        const data = await res.json();

        if (data.error) {
            setStatus(iolStatus, 'error');
            showFeedback(btnSaveIOL, data.error, true);
        } else {
            setStatus(iolStatus, 'ok');
            showFeedback(btnSaveIOL, data.message, false);
            document.getElementById('iolPassword').value = '';
            document.getElementById('iolPassword').placeholder = '(guardada)';
        }
    } catch (err) {
        setStatus(iolStatus, 'error');
        showFeedback(btnSaveIOL, 'Error de conexion', true);
    } finally {
        btnSaveIOL.disabled = false;
        btnSaveIOL.textContent = 'Guardar y testear';
    }
});

// Save DB
btnSaveDB.addEventListener('click', async () => {
    const host = document.getElementById('dbHost').value.trim();
    const port = parseInt(document.getElementById('dbPort').value) || 3306;
    const database = document.getElementById('dbDatabase').value.trim();
    const username = document.getElementById('dbUsername').value.trim();
    const password = document.getElementById('dbPassword').value;

    if (!database) {
        showFeedback(btnSaveDB, 'El nombre de la base de datos es requerido', true);
        return;
    }

    btnSaveDB.disabled = true;
    btnSaveDB.textContent = 'Conectando...';

    try {
        const res = await fetch('config_api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'save_db', host, port, database, username, password }),
        });
        const data = await res.json();

        if (data.error) {
            setStatus(dbStatus, 'error');
            showFeedback(btnSaveDB, data.error, true);
        } else {
            setStatus(dbStatus, 'ok');
            showFeedback(btnSaveDB, data.message, false);
            document.getElementById('dbPassword').value = '';
            document.getElementById('dbPassword').placeholder = '(guardada)';
        }
    } catch (err) {
        setStatus(dbStatus, 'error');
        showFeedback(btnSaveDB, 'Error de conexion', true);
    } finally {
        btnSaveDB.disabled = false;
        btnSaveDB.textContent = 'Guardar y testear';
    }
});
