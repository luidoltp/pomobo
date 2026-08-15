<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ThemeContrastTest extends TestCase
{
    /** @return iterable<string, array{string, string, float}> */
    public static function themeColors(): iterable
    {
        yield 'classic primary button' => ['#176b43', '#ffffff', 4.5];
        yield 'blue primary button' => ['#075985', '#ffffff', 4.5];
        yield 'Pomobo turquoise primary button' => ['#006f73', '#ffffff', 4.5];
        yield 'purple primary button' => ['#6d28d9', '#ffffff', 4.5];
        yield 'classic body text' => ['#17211b', '#f3f7f4', 7.0];
        yield 'blue body text' => ['#102a43', '#f1f7fb', 7.0];
        yield 'Pomobo turquoise body text' => ['#102a36', '#f2f8f7', 7.0];
        yield 'purple body text' => ['#2e1f3d', '#f8f5fc', 7.0];
    }

    #[DataProvider('themeColors')]
    public function test_theme_color_pairs_meet_wcag_contrast(string $foreground, string $background, float $minimum): void
    {
        $this->assertGreaterThanOrEqual($minimum, $this->contrast($foreground, $background));
    }

    private function contrast(string $first, string $second): float
    {
        $lighter = max($this->luminance($first), $this->luminance($second));
        $darker = min($this->luminance($first), $this->luminance($second));

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    private function luminance(string $hex): float
    {
        $channels = array_map(
            static function (string $channel): float {
                $value = hexdec($channel) / 255;

                return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
            },
            str_split(ltrim($hex, '#'), 2),
        );

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }
}
