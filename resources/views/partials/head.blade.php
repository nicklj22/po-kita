<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>
    {{ filled($title ?? null) ? $title.' - '.config('app.name', 'Laravel') : config('app.name', 'Laravel') }}
</title>

<link rel="icon" href="/favicon.ico" sizes="32x32">
<link rel="icon" href="/logo-mark.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">

{{-- Bootstrap's theme is an attribute on <html>. It is set here, before the page is drawn, so a dark page does not flash white first. --}}
<script>
    window.appearance = {
        get: () => localStorage.getItem('appearance') ?? 'system',
        set(choice) {
            localStorage.setItem('appearance', choice);
            this.apply();
        },
        apply() {
            const dark = this.get() === 'dark' || (this.get() === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.dataset.bsTheme = dark ? 'dark' : 'light';
        },
    };
    window.appearance.apply();
    matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => window.appearance.apply());
</script>

@fonts

@vite(['resources/scss/app.scss', 'resources/js/app.js'])
@livewireStyles
