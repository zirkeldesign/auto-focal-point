<?php

declare(strict_types=1);

use ZirkelDesign\AutoFocalPoint\Cli\ImportMediaFocusPointCommand;
use ZirkelDesign\AutoFocalPoint\Cli\ImportSmartCropCommand;
use ZirkelDesign\AutoFocalPoint\Cli\ImportTheiaCommand;
use ZirkelDesign\AutoFocalPoint\FocalPoint;

it('clamps coordinates into the image', function () {
    $point = new FocalPoint(-0.2, 1.7);

    expect($point->x)->toBe(0.0)->and($point->y)->toBe(1.0);
});

it('treats NaN as the centre', function () {
    expect((new FocalPoint(NAN, 0.3))->x)->toBe(0.5);
});

it('reads its own meta format', function () {
    $point = FocalPoint::fromMeta(['x' => 0.25, 'y' => '0.75', 'source' => FocalPoint::SOURCE_DETECTED]);

    expect($point?->x)->toBe(0.25)
        ->and($point?->y)->toBe(0.75)
        ->and($point?->source)->toBe(FocalPoint::SOURCE_DETECTED);
});

it('rejects malformed meta', function (mixed $value) {
    expect(FocalPoint::fromMeta($value))->toBeNull();
})->with([
    'empty string' => [''],
    'missing y' => [['x' => 0.3]],
    'not numeric' => [['x' => 'left', 'y' => 0.3]],
    'list' => [[0.3, 0.4]],
]);

it('falls back to manual for an unknown source', function () {
    expect(FocalPoint::fromMeta(['x' => 0.1, 'y' => 0.2, 'source' => 'magic'])?->source)->toBe(FocalPoint::SOURCE_MANUAL);
});

it('round-trips through meta', function () {
    $meta = (new FocalPoint(0.123456, 0.9, FocalPoint::SOURCE_IMPORTED))->toMeta();

    expect($meta)->toBe(['x' => 0.1235, 'y' => 0.9, 'source' => FocalPoint::SOURCE_IMPORTED]);
});

it('formats a CSS object-position without trailing zeros', function () {
    expect((new FocalPoint(0.2904, 0.41))->cssPosition())->toBe('29.04% 41%')
        ->and((new FocalPoint(0.0, 1.0))->cssPosition())->toBe('0% 100%');
});

it('knows the centre', function () {
    expect(FocalPoint::center()->isCenter())->toBeTrue()
        ->and((new FocalPoint(0.5, 0.51))->isCenter())->toBeFalse();
});

it('reads Theia Smart Thumbnails points, x first', function () {
    $point = ImportTheiaCommand::fromTheia([0.2888225289337795, 0.4090121341592248]);

    expect($point?->x)->toBe(0.2888225289337795)
        ->and($point?->y)->toBe(0.4090121341592248)
        ->and($point?->source)->toBe(FocalPoint::SOURCE_IMPORTED);
});

it('skips unreadable Theia values', function (mixed $value) {
    expect(ImportTheiaCommand::fromTheia($value))->toBeNull();
})->with([
    'string' => ['a:2:{i:0;d:0.5;}'],
    'one value' => [[0.5]],
    'not numeric' => [['x', 'y']],
]);

it('reads Media Focus Point positions, x first', function () {
    $point = ImportMediaFocusPointCommand::fromMediaFocusPoint('60.5% 20%');

    expect($point?->x)->toBe(0.605)
        ->and($point?->y)->toBe(0.2)
        ->and($point?->source)->toBe(FocalPoint::SOURCE_IMPORTED);
});

it('skips unusable Media Focus Point values', function (mixed $value) {
    expect(ImportMediaFocusPointCommand::fromMediaFocusPoint($value))->toBeNull();
})->with([
    'keywords' => ['left top'],
    'pixels' => ['10px 20px'],
    'one value' => ['50%'],
    'not a string' => [[50, 50]],
]);

it('reads WP SmartCrop points in percent when SmartCrop is on', function () {
    $point = ImportSmartCropCommand::fromSmartCrop(['left' => '60.00', 'top' => '20.00'], '1');

    expect($point?->x)->toBe(0.6)
        ->and($point?->y)->toBe(0.2)
        ->and($point?->source)->toBe(FocalPoint::SOURCE_IMPORTED);
});

it('skips WP SmartCrop points that are off or unusable', function (mixed $value, mixed $enabled) {
    expect(ImportSmartCropCommand::fromSmartCrop($value, $enabled))->toBeNull();
})->with([
    'switched off' => [['left' => 60, 'top' => 20], ''],
    'cleared' => [false, '1'],
    'one value' => [['left' => 60], '1'],
]);
