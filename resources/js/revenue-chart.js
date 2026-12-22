import { BarController, BarElement, CategoryScale, Chart, LinearScale, Tooltip } from 'chart.js';

Chart.register(BarController, BarElement, CategoryScale, LinearScale, Tooltip);

// Bar colours were checked for 3:1 against the white and navy sheets.
const themes = {
    light: { bar: '#646f58', grid: '#e0e0e0', text: '#525a6f' },
    dark: { bar: '#b2bd9a', grid: '#35415f', text: '#b8becb' },
};

const rupiah = (amount) => 'Rp ' + new Intl.NumberFormat('id-ID').format(amount);
const compact = new Intl.NumberFormat('id-ID', { notation: 'compact' });

const theme = () => (document.documentElement.dataset.bsTheme === 'dark' ? themes.dark : themes.light);

export function renderRevenueChart(canvas) {
    if (Chart.getChart(canvas)) {
        return;
    }

    const allDays = JSON.parse(canvas.dataset.revenueChart);
    let days = allDays;

    const chart = new Chart(canvas, {
        type: 'bar',
        data: {
            labels: days.map((day) => day.label),
            datasets: [{ data: days.map((day) => day.amount), backgroundColor: () => theme().bar, borderRadius: 8, maxBarThickness: 24 }],
        },
        options: {
            animation: false,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                tooltip: {
                    displayColors: false,
                    callbacks: {
                        title: (items) => days[items[0].dataIndex].long,
                        label: (item) => rupiah(item.raw),
                    },
                },
            },
            scales: {
                x: {
                    grid: { display: false },
                    border: { color: () => theme().grid },
                    ticks: { color: () => theme().text, maxRotation: 0, autoSkipPadding: 12 },
                },
                y: {
                    beginAtZero: true,
                    border: { display: false },
                    grid: { color: () => theme().grid },
                    ticks: { color: () => theme().text, maxTicksLimit: 5, callback: (value) => compact.format(value) },
                },
            },
        },
    });

    const show = (count) => {
        days = allDays.slice(-count);
        chart.data.labels = days.map((day) => day.label);
        chart.data.datasets[0].data = days.map((day) => day.amount);
        chart.update();
    };

    document.querySelectorAll('input[name="revenue-range"]').forEach((input) => {
        input.addEventListener('change', () => show(Number(input.value)));

        // The chart loads late, so a range may already be chosen.
        if (input.checked) {
            show(Number(input.value));
        }
    });
}

// Colours are read from the theme on every update, so redraw when the appearance changes.
new MutationObserver(() => Object.values(Chart.instances).forEach((chart) => chart.update('none'))).observe(document.documentElement, {
    attributes: true,
    attributeFilter: ['data-bs-theme'],
});
