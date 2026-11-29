@once
    @php
        $resolvedColorName = $t['name'] ?? null;
        if (empty($resolvedColorName)) {
            try {
                $appThemeSetting = \Modules\Settings\Entities\Setting::where('key', 'app_theme')->value('value') ?: 'properties';
                $themeColorsJson = \Modules\Settings\Entities\Setting::where('key', 'theme_colors')->value('value');
                $savedThemeColors = $themeColorsJson ? (is_string($themeColorsJson) ? json_decode($themeColorsJson, true) : $themeColorsJson) : [];
                $resolvedColorName = $savedThemeColors['mrvilalafoor'] ?? ($savedThemeColors[$appThemeSetting] ?? ($savedThemeColors['properties'] ?? 'emerald'));
            } catch (\Throwable $e) {
                $resolvedColorName = 'emerald';
            }
        }

        $mrvilaColorPalette = [
            'indigo'  => ['primary' => '#4f46e5', 'hover' => '#4338ca', 'light' => '#eef2ff', 'light_dark' => 'rgba(79, 70, 229, 0.18)', 'border' => '#c7d2fe', 'dark_text' => '#818cf8', 'rgb' => '79, 70, 229'],
            'blue'    => ['primary' => '#2563eb', 'hover' => '#1d4ed8', 'light' => '#eff6ff', 'light_dark' => 'rgba(37, 99, 235, 0.18)', 'border' => '#bfdbfe', 'dark_text' => '#60a5fa', 'rgb' => '37, 99, 235'],
            'sky'     => ['primary' => '#0ea5e9', 'hover' => '#0284c7', 'light' => '#f0f9ff', 'light_dark' => 'rgba(14, 165, 233, 0.18)', 'border' => '#bae6fd', 'dark_text' => '#38bdf8', 'rgb' => '14, 165, 233'],
            'cyan'    => ['primary' => '#06b6d4', 'hover' => '#0891b2', 'light' => '#ecfeff', 'light_dark' => 'rgba(6, 182, 212, 0.18)', 'border' => '#a5f3fc', 'dark_text' => '#22d3ee', 'rgb' => '6, 182, 212'],
            'teal'    => ['primary' => '#0d9488', 'hover' => '#0f766e', 'light' => '#f0fdfa', 'light_dark' => 'rgba(13, 148, 136, 0.18)', 'border' => '#99f6e4', 'dark_text' => '#2dd4bf', 'rgb' => '13, 148, 136'],
            'emerald' => ['primary' => '#10b981', 'hover' => '#059669', 'light' => '#ecfdf5', 'light_dark' => 'rgba(16, 185, 129, 0.18)', 'border' => '#a7f3d0', 'dark_text' => '#34d399', 'rgb' => '16, 185, 129'],
            'green'   => ['primary' => '#16a34a', 'hover' => '#15803d', 'light' => '#f0fdf4', 'light_dark' => 'rgba(22, 163, 74, 0.18)', 'border' => '#bbf7d0', 'dark_text' => '#4ade80', 'rgb' => '22, 163, 74'],
            'lime'    => ['primary' => '#65a30d', 'hover' => '#4d7c0f', 'light' => '#f7fee7', 'light_dark' => 'rgba(101, 163, 13, 0.18)', 'border' => '#d9f99d', 'dark_text' => '#a3e635', 'rgb' => '101, 163, 13'],
            'orange'  => ['primary' => '#ea580c', 'hover' => '#c2410c', 'light' => '#fff7ed', 'light_dark' => 'rgba(234, 88, 12, 0.18)', 'border' => '#fed7aa', 'dark_text' => '#fb923c', 'rgb' => '234, 88, 12'],
            'amber'   => ['primary' => '#d97706', 'hover' => '#b45309', 'light' => '#fffbeb', 'light_dark' => 'rgba(217, 119, 6, 0.18)', 'border' => '#fde68a', 'dark_text' => '#fbbf24', 'rgb' => '217, 119, 6'],
            'red'     => ['primary' => '#dc2626', 'hover' => '#b91c1c', 'light' => '#fef2f2', 'light_dark' => 'rgba(220, 38, 38, 0.18)', 'border' => '#fecaca', 'dark_text' => '#f87171', 'rgb' => '220, 38, 38'],
            'rose'    => ['primary' => '#e11d48', 'hover' => '#be123c', 'light' => '#fff1f2', 'light_dark' => 'rgba(225, 29, 72, 0.18)', 'border' => '#fecdd3', 'dark_text' => '#fb7185', 'rgb' => '225, 29, 72'],
            'purple'  => ['primary' => '#9333ea', 'hover' => '#7e22ce', 'light' => '#faf5ff', 'light_dark' => 'rgba(147, 51, 234, 0.18)', 'border' => '#e9d5ff', 'dark_text' => '#c084fc', 'rgb' => '147, 51, 234'],
            'fuchsia' => ['primary' => '#c026d3', 'hover' => '#a21caf', 'light' => '#fdf4ff', 'light_dark' => 'rgba(192, 38, 211, 0.18)', 'border' => '#f5d0fe', 'dark_text' => '#e879f9', 'rgb' => '192, 38, 211'],
            'pink'    => ['primary' => '#db2777', 'hover' => '#be185d', 'light' => '#fdf2f8', 'light_dark' => 'rgba(219, 39, 119, 0.18)', 'border' => '#fbcfe8', 'dark_text' => '#f472b6', 'rgb' => '219, 39, 119'],
            'slate'   => ['primary' => '#475569', 'hover' => '#334155', 'light' => '#f8fafc', 'light_dark' => 'rgba(71, 85, 105, 0.18)', 'border' => '#cbd5e1', 'dark_text' => '#94a3b8', 'rgb' => '71, 85, 105'],
        ];

        $brandTheme = $mrvilaColorPalette[$resolvedColorName] ?? $mrvilaColorPalette['emerald'];
    @endphp
    <style>
        :root {
            --theme-primary: {{ $brandTheme['primary'] }};
            --theme-primary-hover: {{ $brandTheme['hover'] }};
            --theme-primary-light: {{ $brandTheme['light'] }};
            --theme-primary-light-dark: {{ $brandTheme['light_dark'] }};
            --theme-primary-border: {{ $brandTheme['border'] }};
            --theme-primary-dark-text: {{ $brandTheme['dark_text'] }};
            --theme-primary-rgb: {{ $brandTheme['rgb'] }};
        }

        .btn-theme-primary {
            background-color: var(--theme-primary) !important;
            color: #ffffff !important;
            border-color: var(--theme-primary) !important;
        }
        .btn-theme-primary:hover {
            background-color: var(--theme-primary-hover) !important;
            border-color: var(--theme-primary-hover) !important;
        }

        .btn-theme-soft {
            background-color: var(--theme-primary-light) !important;
            color: var(--theme-primary) !important;
            border-color: var(--theme-primary-border) !important;
        }
        .dark .btn-theme-soft {
            background-color: var(--theme-primary-light-dark) !important;
            color: var(--theme-primary-dark-text) !important;
            border-color: rgba(var(--theme-primary-rgb), 0.35) !important;
        }
        .btn-theme-soft:hover {
            background-color: var(--theme-primary) !important;
            color: #ffffff !important;
            border-color: var(--theme-primary) !important;
        }

        .bg-theme-primary {
            background-color: var(--theme-primary) !important;
        }
        .hover-bg-theme-primary:hover {
            background-color: var(--theme-primary) !important;
            color: #ffffff !important;
        }
        .hover-bg-theme-hover:hover {
            background-color: var(--theme-primary-hover) !important;
        }

        .bg-theme-light {
            background-color: var(--theme-primary-light) !important;
        }
        .dark .bg-theme-light {
            background-color: var(--theme-primary-light-dark) !important;
        }
        .hover-bg-theme-light:hover {
            background-color: var(--theme-primary-light) !important;
        }
        .dark .hover-bg-theme-light:hover {
            background-color: var(--theme-primary-light-dark) !important;
        }

        .bg-theme-soft {
            background-color: rgba(var(--theme-primary-rgb), 0.1) !important;
        }
        .dark .bg-theme-soft {
            background-color: rgba(var(--theme-primary-rgb), 0.18) !important;
        }

        .text-theme-primary {
            color: var(--theme-primary) !important;
        }
        .dark .text-theme-primary {
            color: var(--theme-primary-dark-text) !important;
        }
        .hover-text-theme-primary:hover {
            color: var(--theme-primary) !important;
        }
        .dark .hover-text-theme-primary:hover {
            color: var(--theme-primary-dark-text) !important;
        }
        .group:hover .group-hover-text-theme-primary {
            color: var(--theme-primary) !important;
        }
        .dark .group:hover .group-hover-text-theme-primary {
            color: var(--theme-primary-dark-text) !important;
        }
        .group:hover .group-hover-bg-theme-light {
            background-color: var(--theme-primary-border) !important;
        }
        .dark .group:hover .group-hover-bg-theme-light {
            background-color: rgba(var(--theme-primary-rgb), 0.28) !important;
        }

        .border-theme-primary {
            border-color: var(--theme-primary) !important;
        }
        .border-theme-light {
            border-color: var(--theme-primary-border) !important;
        }
        .dark .border-theme-light {
            border-color: rgba(var(--theme-primary-rgb), 0.35) !important;
        }
        .border-theme-soft {
            border-color: rgba(var(--theme-primary-rgb), 0.3) !important;
        }
        .hover-border-theme-primary:hover {
            border-color: var(--theme-primary) !important;
        }
        .focus-theme-primary:focus {
            border-color: var(--theme-primary) !important;
            outline: none;
            box-shadow: 0 0 0 3px rgba(var(--theme-primary-rgb), 0.15) !important;
        }
        .shadow-theme-primary {
            box-shadow: 0 8px 20px -4px rgba(var(--theme-primary-rgb), 0.25) !important;
        }
    </style>
@endonce
