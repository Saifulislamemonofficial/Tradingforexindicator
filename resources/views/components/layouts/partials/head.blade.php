<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="color-scheme" content="light dark">
<title>{{ $title ? $title.' · ' : '' }}{{ config('tradepilot.name') }}</title>

{{-- Apply the saved theme before first paint to avoid a light/dark flash. --}}
<script>
    (function () {
        try {
            var pref = localStorage.getItem('tradepilot.theme') || 'system';
            var dark = pref === 'dark' || (pref === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.classList.toggle('dark', dark);
        } catch (e) {}
    })();
</script>

@vite(['resources/css/app.css', 'resources/js/app.js'])
@livewireStyles
