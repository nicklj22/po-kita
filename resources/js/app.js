import * as bootstrap from 'bootstrap';
import './demo.js';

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

    // The error may be inside a dialog, so open it again.
    const dialog = document.querySelector('.modal[data-open]');

    if (dialog) {
        dialog.addEventListener('shown.bs.modal', () => dialog.querySelector('.is-invalid')?.focus(), { once: true });
        bootstrap.Modal.getOrCreateInstance(dialog).show();
    }
});

// Bootstrap gives the focus back only to a button that opened the dialog itself, so do the same for a dialog opened by a script.
document.addEventListener('show.bs.modal', ({ target, relatedTarget }) => {
    if (!relatedTarget) {
        const opener = document.querySelector(`[data-bs-target="#${target.id}"]`) ?? document.activeElement;

        target.addEventListener('hidden.bs.modal', () => opener.focus(), { once: true });
    }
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

// A small pop on a number that just changed, so the eye finds what a tap did.
window.bump = (element) => {
    if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        element.animate([{ transform: 'scale(1.35)' }, { transform: 'scale(1)' }], { duration: 180, easing: 'ease-out' });
    }
};

// The cart is drawn by the server, so watch its numbers instead.
new MutationObserver((changes) => {
    changes.map((change) => change.target.parentElement?.closest('[data-bump]')).forEach((element) => element && window.bump(element));
}).observe(document.documentElement, { characterData: true, subtree: true });

// One dialog shows whichever product photo was tapped.
document.getElementById('photo')?.addEventListener('show.bs.modal', ({ currentTarget, relatedTarget }) => {
    const { photo, name } = relatedTarget.dataset;

    currentTarget.querySelector('img').src = photo;
    currentTarget.querySelector('img').alt = name;
    currentTarget.querySelector('.modal-title').textContent = name;
});

// On the last day the closing time counts down. It counts from the server's remaining seconds, because a phone's clock can be wrong.
document.querySelectorAll('[data-countdown]').forEach((element) => {
    const end = performance.now() + Number(element.dataset.countdown) * 1000;

    const timer = setInterval(() => {
        const seconds = Math.max(0, Math.round((end - performance.now()) / 1000));

        element.textContent = [seconds / 3600, (seconds / 60) % 60, seconds % 60].map((part) => String(Math.floor(part)).padStart(2, '0')).join(':');

        if (seconds === 0) {
            clearInterval(timer);
            setTimeout(() => window.location.reload(), 1500);
        }
    }, 1000);
});

// Livewire pages say "saved" with $this->dispatch('toast', text: '…').
window.addEventListener('toast', ({ detail }) => {
    const toast = document.getElementById('toast');

    toast.querySelector('.toast-body').textContent = detail.text;
    bootstrap.Toast.getOrCreateInstance(toast).show();
});
