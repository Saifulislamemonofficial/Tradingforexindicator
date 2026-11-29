<?php

namespace App\Support;

use Illuminate\Support\Facades\Route;

/**
 * Resolves the sidebar navigation from config/navigation.php into a
 * render-ready structure (active state, URL, availability).
 */
class Navigation
{
    /**
     * @param  array<int, array{heading: string, items: array<int, array<string, mixed>>}>  $sections
     */
    public function __construct(private readonly array $sections) {}

    public static function fromConfig(): self
    {
        return new self(config('navigation', []));
    }

    /**
     * @return array<int, array{heading: string, items: array<int, array{label: string, icon: string, url: ?string, active: bool, available: bool}>}>
     */
    public function sections(?string $currentRoute = null, ?bool $isAdmin = null): array
    {
        $currentRoute ??= Route::currentRouteName();
        $isAdmin ??= (bool) auth()->user()?->is_admin;
        $sections = array_values(array_filter($this->sections, fn (array $section) => empty($section['admin']) || $isAdmin));

        return array_map(fn (array $section) => [
            'heading' => $section['heading'],
            'items' => array_map(
                fn (array $item) => $this->resolveItem($item, $currentRoute),
                $section['items'],
            ),
        ], $sections);
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{label: string, icon: string, url: ?string, active: bool, available: bool}
     */
    private function resolveItem(array $item, ?string $currentRoute): array
    {
        $route = $item['route'] ?? null;
        $available = $route !== null && Route::has($route);

        return [
            'label' => $item['label'],
            'icon' => $item['icon'] ?? 'square',
            'url' => $available ? route($route) : null,
            'active' => $available && $currentRoute !== null && $this->matches($route, $currentRoute),
            'available' => $available,
        ];
    }

    /**
     * A section route is active for itself and for its children,
     * e.g. "settings.appearance" activates on "settings.appearance.*", and an
     * index route covers its resource ("journal.index" on "journal.show").
     */
    private function matches(string $route, string $currentRoute): bool
    {
        if (str_ends_with($route, '.index') && str_starts_with($currentRoute, substr($route, 0, -5))) {
            return true;
        }

        return $currentRoute === $route || str_starts_with($currentRoute, $route.'.');
    }
}
