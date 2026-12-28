<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Patch;

/** The simple types that the Unbound 512 app has built in. A new head can be one of these without a fixture file. */
enum SimpleHead: string
{
    case Dimmer = 'dimmer';
    case Rgb = 'rgb';
    case Rgbw = 'rgbw';
    case Rgba = 'rgba';
    case Rgbaw = 'rgbaw';
    case RgbwaUv = 'rgbwa_uv';
    case DimmerRgb = 'dimmer_rgb';
    case DimmerRgbw = 'dimmer_rgbw';

    /** As in the app, so it isn't translated. */
    public function label(): string
    {
        return match ($this) {
            self::Dimmer => 'Dimmer',
            self::Rgb => 'RGB',
            self::Rgbw => 'RGBW',
            self::Rgba => 'RGBA',
            self::Rgbaw => 'RGBAW',
            self::RgbwaUv => 'RGBWA+UV',
            self::DimmerRgb => 'Dimmer + RGB',
            self::DimmerRgbw => 'Dimmer + RGBW',
        };
    }

    /** @return non-empty-list<string> what each channel does */
    public function roles(): array
    {
        return match ($this) {
            self::Dimmer => ['dimmer'],
            self::Rgb => ['red', 'green', 'blue'],
            self::Rgbw => ['red', 'green', 'blue', 'white'],
            self::Rgba => ['red', 'green', 'blue', 'amber'],
            self::Rgbaw => ['red', 'green', 'blue', 'amber', 'white'],
            self::RgbwaUv => ['red', 'green', 'blue', 'white', 'amber', 'uv'],
            self::DimmerRgb => ['dimmer', 'red', 'green', 'blue'],
            self::DimmerRgbw => ['dimmer', 'red', 'green', 'blue', 'white'],
        };
    }
}
