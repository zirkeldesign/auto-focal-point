<?php

declare(strict_types=1);

namespace ZirkelDesign\AutoFocalPoint;

/**
 * A point in an image, as fractions of its width and height (0 = left/top, 1 = right/bottom).
 */
final readonly class FocalPoint
{
    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_DETECTED = 'detected';

    public const SOURCE_IMPORTED = 'imported';

    public float $x;

    public float $y;

    public function __construct(float $x, float $y, public string $source = self::SOURCE_MANUAL)
    {
        $this->x = self::clamp($x);
        $this->y = self::clamp($y);
    }

    public static function center(): self
    {
        return new self(0.5, 0.5);
    }

    /**
     * Read the stored meta value; anything malformed counts as "no focal point".
     */
    public static function fromMeta(mixed $value): ?self
    {
        if (! is_array($value)) {
            return null;
        }

        if (! is_numeric($value['x'] ?? null) || ! is_numeric($value['y'] ?? null)) {
            return null;
        }

        $source = in_array($value['source'] ?? null, [self::SOURCE_MANUAL, self::SOURCE_DETECTED, self::SOURCE_IMPORTED], true)
            ? $value['source']
            : self::SOURCE_MANUAL;

        return new self((float) $value['x'], (float) $value['y'], $source);
    }

    /**
     * @return array{x: float, y: float, source: string}
     */
    public function toMeta(): array
    {
        return [
            'x' => round($this->x, 4),
            'y' => round($this->y, 4),
            'source' => $this->source,
        ];
    }

    /**
     * Whether two points give the same crop; no point crops from the centre.
     */
    public static function samePosition(?self $a, ?self $b): bool
    {
        $a = ($a ?? self::center())->toMeta();
        $b = ($b ?? self::center())->toMeta();

        return $a['x'] === $b['x'] && $a['y'] === $b['y'];
    }

    public function isCenter(): bool
    {
        return abs($this->x - 0.5) < 0.0001 && abs($this->y - 0.5) < 0.0001;
    }

    /**
     * The value for CSS object-position, e.g. "29.04% 41.2%".
     */
    public function cssPosition(): string
    {
        return self::percent($this->x).' '.self::percent($this->y);
    }

    private static function percent(float $fraction): string
    {
        return rtrim(rtrim(number_format($fraction * 100, 2, '.', ''), '0'), '.').'%';
    }

    private static function clamp(float $value): float
    {
        if (is_nan($value)) {
            return 0.5;
        }

        return max(0.0, min(1.0, $value));
    }
}
