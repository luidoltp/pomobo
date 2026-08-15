<?php

namespace App\Services;

class ColorContrastService
{
    public function ratio(string $first, string $second): float
    {
        $lighter = max($this->luminance($first), $this->luminance($second));
        $darker = min($this->luminance($first), $this->luminance($second));

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    /**
     * @param  array<string, string>  $colors
     * @return array<string, float>
     */
    public function checks(array $colors): array
    {
        return [
            'text_background' => $this->ratio($colors['text_color'], $colors['background_color']),
            'text_surface' => $this->ratio($colors['text_color'], $colors['surface_color']),
            'white_primary' => $this->ratio('#FFFFFF', $colors['primary_color']),
            'positive_surface' => $this->ratio($colors['positive_color'], $colors['surface_color']),
            'focus_background' => $this->ratio($colors['focus_color'], $colors['background_color']),
        ];
    }

    /**
     * @param  array<string, string>  $colors
     * @return list<string>
     */
    public function failures(array $colors): array
    {
        $failures = [];
        foreach ($this->checks($colors) as $key => $ratio) {
            $minimum = $key === 'focus_background' ? 3.0 : 4.5;
            if ($ratio < $minimum) {
                $failures[] = __('ui.themes.contrast_failure', [
                    'label' => __('ui.themes.contrast_'.$key),
                    'ratio' => number_format($ratio, 2, '.', ''),
                    'minimum' => number_format($minimum, 1, '.', ''),
                ]);
            }
        }

        return $failures;
    }

    private function luminance(string $hex): float
    {
        $channels = sscanf(ltrim($hex, '#'), '%02x%02x%02x');
        $linear = array_map(static function (?int $channel): float {
            $channel ??= 0;
            $value = $channel / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, $channels ?: [0, 0, 0]);

        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    }
}
