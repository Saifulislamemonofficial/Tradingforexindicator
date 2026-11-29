/**
 * Theme store: 'light' | 'dark' | 'system'.
 *
 * The initial class is applied by an inline script in the <head> (see
 * components/layouts/partials/head.blade.php) to avoid a flash of the wrong
 * theme. This store keeps that state in sync, persists the preference and
 * broadcasts a `theme-changed` window event that charts listen to.
 */
export const THEME_KEY = 'tradepilot.theme';
const VALID = ['light', 'dark', 'system'];

function readPreference() {
    try {
        const value = localStorage.getItem(THEME_KEY);
        return VALID.includes(value) ? value : 'system';
    } catch {
        return 'system';
    }
}

function systemPrefersDark() {
    return window.matchMedia('(prefers-color-scheme: dark)').matches;
}

export function resolveTheme(preference) {
    return preference === 'system' ? (systemPrefersDark() ? 'dark' : 'light') : preference;
}

export function applyTheme(preference) {
    const resolved = resolveTheme(preference);
    document.documentElement.classList.toggle('dark', resolved === 'dark');
    window.dispatchEvent(new CustomEvent('theme-changed', { detail: { theme: resolved, preference } }));
    return resolved;
}

export default function registerThemeStore(Alpine) {
    Alpine.store('theme', {
        preference: readPreference(),
        resolved: resolveTheme(readPreference()),

        init() {
            window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
                if (this.preference === 'system') {
                    this.resolved = applyTheme('system');
                }
            });
        },

        get isDark() {
            return this.resolved === 'dark';
        },

        set(preference) {
            if (!VALID.includes(preference)) return;
            this.preference = preference;
            try {
                localStorage.setItem(THEME_KEY, preference);
            } catch {
                /* storage unavailable: keep in-memory preference */
            }
            this.resolved = applyTheme(preference);
        },

        toggle() {
            this.set(this.isDark ? 'light' : 'dark');
        },
    });
}

// wire:navigate replaces the <html> attributes with the server's markup,
// which has no theme class. Re-apply the saved theme on every swap.
document.addEventListener('livewire:navigating', (event) => {
    event.detail?.onSwap?.(() => applyTheme(readPreference()));
});
document.addEventListener('livewire:navigated', () => applyTheme(readPreference()));
