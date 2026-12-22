import * as bootstrap from 'bootstrap';

// Livewire pages open and close Bootstrap's modals from their own scripts.
window.bootstrap = bootstrap;

// A second click while the first request is still loading would save the form twice.
document.addEventListener('submit', (event) => {
    const form = event.target;

    if (event.defaultPrevented || !(form instanceof HTMLFormElement)) {
        return;
    }

    if (form.dataset.submitted !== undefined) {
        event.preventDefault();

        return;
    }

    form.dataset.submitted = '';
});

// After a refused form the page starts at the top, so go to the first field with an error, which may be out of view.
document.addEventListener('DOMContentLoaded', () => {
    const field = document.querySelector('form .is-invalid');

    field?.scrollIntoView({ block: 'center' });
    field?.focus({ preventScroll: true });
});

// The Clipboard API exists only over HTTPS or on localhost, so a phone on http://192.168… selects the text and copies it the old way.
// Resolves to whether the text was copied; if not, it stays selected for the buyer to copy by hand.
window.copyText = async (element) => {
    const text = element instanceof HTMLInputElement ? element.value : element.textContent.trim();

    if (navigator.clipboard) {
        try {
            await navigator.clipboard.writeText(text);

            return true;
        } catch {
            // Denied or unavailable: fall back to selecting the text.
        }
    }

    if (element instanceof HTMLInputElement) {
        element.select();
    } else {
        window.getSelection().selectAllChildren(element);
    }

    return document.execCommand('copy');
};

// A page restored with the back button keeps the flag, so clear it.
window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        document.querySelectorAll('form[data-submitted]').forEach((form) => delete form.dataset.submitted);
    }
});

// Chart.js loads only on pages that have a revenue chart.
const canvases = document.querySelectorAll('canvas[data-revenue-chart]');

if (canvases.length > 0) {
    import('./revenue-chart.js').then(({ renderRevenueChart }) => canvases.forEach(renderRevenueChart));
}

// Livewire pages say "saved" with $this->dispatch('toast', text: '…').
window.addEventListener('toast', ({ detail }) => {
    const toast = document.getElementById('toast');

    toast.querySelector('.toast-body').textContent = detail.text;
    bootstrap.Toast.getOrCreateInstance(toast).show();
});
