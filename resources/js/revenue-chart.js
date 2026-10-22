import { BarController, BarElement, CategoryScale, Chart, LinearScale, Tooltip } from 'chart.js';

Chart.register(BarController, BarElement, CategoryScale, LinearScale, Tooltip);

// Bar colours were checked for 3:1 against the white and zinc-800 page backgrounds.
const themes = {
    light: { bar: '#2a78d6', grid: '#e5e5e5', text: '#737373' },
    dark: { bar: '#3987e5', grid: '#404040', text: '#a3a3a3' },
};

const rupiah = (amount) => 'Rp ' + new Intl.NumberFormat('id-ID').format(amount);
const compact = new Intl.NumberFormat('id-ID', { notation: 'compact' });

const theme = () => (document.documentElement.classList.contains('dark') ? themes.dark : themes.light);

export function renderRevenueChart(canvas) {
    if (Chart.getChart(canvas)) {
        return;
    }

    const days = JSON.parse(canvas.dataset.revenueChart);

    new Chart(canvas, {
        type: 'bar',
        data: {
            labels: days.map((day) => day.label),
            datasets: [{ data: days.map((day) => day.amount), backgroundColor: () => theme().bar, borderRadius: 4, maxBarThickness: 24 }],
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
}

// Colours are read from the theme on every update, so redraw when the appearance changes.
new MutationObserver(() => Object.values(Chart.instances).forEach((chart) => chart.update('none'))).observe(document.documentElement, {
    attributes: true,
    attributeFilter: ['class'],
});

// wire:navigate swaps the page without a reload, so free the old charts first.
document.addEventListener('livewire:navigating', () => Object.values(Chart.instances).forEach((chart) => chart.destroy()));
