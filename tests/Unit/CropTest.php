<?php

declare(strict_types=1);

use ZirkelDesign\AutoFocalPoint\Crop\CropCalculator;
use ZirkelDesign\AutoFocalPoint\Crop\CropHooks;
use ZirkelDesign\AutoFocalPoint\FocalPoint;
use ZirkelDesign\AutoFocalPoint\FocalPointStore;

beforeEach(function () {
    afp_reset_meta();
    CropHooks::forget([]);
});

it('keeps core\'s position for a centred focal point', function (int $w, int $h, int $dw, int $dh) {
    $core = image_resize_dimensions($w, $h, $dw, $dh, true);

    expect(CropCalculator::focus($core, $w, $h, FocalPoint::center()))->toBe($core);
})->with([
    'landscape to square' => [2400, 1600, 150, 150],
    'portrait to square' => [1600, 2400, 300, 300],
    'odd sizes' => [1201, 577, 768, 400],
    'wide banner' => [2400, 1600, 1920, 450],
]);

it('centres the crop on the focal point', function () {
    // 2400x1600 to a square: the window is 1600 wide, so it can move 800 px.
    $core = image_resize_dimensions(2400, 1600, 150, 150, true);
    $focused = CropCalculator::focus($core, 2400, 1600, new FocalPoint(0.6, 0.5));

    expect($focused[2])->toBe(640) // 0.6 * 2400 - 1600 / 2
        ->and($focused[3])->toBe(0)
        ->and(array_slice($focused, 4))->toBe(array_slice($core, 4));
});

it('pushes the window back inside the image at the edges', function () {
    $core = image_resize_dimensions(2400, 1600, 150, 150, true);

    expect(CropCalculator::focus($core, 2400, 1600, new FocalPoint(0.0, 0.5))[2])->toBe(0)
        ->and(CropCalculator::focus($core, 2400, 1600, new FocalPoint(1.0, 0.5))[2])->toBe(800);
});

it('keeps the focal point inside every crop', function (float $fx, float $fy) {
    foreach ([[150, 150], [1920, 450], [300, 900], [1024, 683]] as [$dw, $dh]) {
        $d = CropCalculator::focus(image_resize_dimensions(2400, 1600, $dw, $dh, true), 2400, 1600, new FocalPoint($fx, $fy));
        $px = $fx * 2400;
        $py = $fy * 1600;

        expect($px)->toBeGreaterThanOrEqual($d[2])->toBeLessThanOrEqual($d[2] + $d[6])
            ->and($py)->toBeGreaterThanOrEqual($d[3])->toBeLessThanOrEqual($d[3] + $d[7]);
    }
})->with([[0.05, 0.05], [0.33, 0.31], [0.82, 0.35], [0.95, 0.97]]);

it('crops around the remembered attachment\'s focal point', function () {
    FocalPointStore::set(7, new FocalPoint(0.82, 0.35));
    CropHooks::remember([], ['width' => 2400, 'height' => 1600], 7);

    $d = CropHooks::dimensions(null, 2400, 1600, 150, 150, true);

    expect($d[2])->toBe(800)->and($d[6])->toBe(1600);
});

it('leaves resizes alone that are not the remembered image', function () {
    FocalPointStore::set(7, new FocalPoint(0.82, 0.35));
    CropHooks::remember([], ['width' => 2400, 'height' => 1600], 7);

    expect(CropHooks::dimensions(null, 1200, 800, 150, 150, true))->toBeNull();
});

it('respects an explicit crop anchor and soft resizes', function (bool|array $crop) {
    FocalPointStore::set(7, new FocalPoint(0.82, 0.35));
    CropHooks::remember([], ['width' => 2400, 'height' => 1600], 7);

    expect(CropHooks::dimensions(null, 2400, 1600, 150, 150, $crop))->toBeNull();
})->with([[false], [['left', 'top']]]);

it('does nothing without a focal point or after the attachment is done', function () {
    CropHooks::remember([], ['width' => 2400, 'height' => 1600], 7);
    expect(CropHooks::dimensions(null, 2400, 1600, 150, 150, true))->toBeNull();

    FocalPointStore::set(7, new FocalPoint(0.82, 0.35));
    CropHooks::forget([]);
    expect(CropHooks::dimensions(null, 2400, 1600, 150, 150, true))->toBeNull();
});

it('moves a crop that an earlier filter already sized', function () {
    FocalPointStore::set(7, new FocalPoint(0.0, 0.5));
    CropHooks::remember([], ['width' => 2400, 'height' => 1600], 7);

    $earlier = [0, 0, 400, 0, 150, 150, 1600, 1600, 150, 150];

    expect(CropHooks::dimensions($earlier, 2400, 1600, 150, 150, true))
        ->toBe([0, 0, 0, 0, 150, 150, 1600, 1600, 150, 150]);
});

it('passes on core\'s refusal to crop', function () {
    FocalPointStore::set(7, new FocalPoint(0.82, 0.35));
    CropHooks::remember([], ['width' => 2400, 'height' => 1600], 7);

    expect(CropHooks::dimensions(false, 2400, 1600, 3000, 3000, true))->toBeFalse();
});

it('does not fail on a height-only resize or an empty attachment id', function () {
    CropHooks::remember([], ['width' => 1200, 'height' => 800], '');

    expect(CropHooks::dimensions(null, 1200, 800, null, 300, false))->toBeNull()
        ->and(CropHooks::dimensions(null, '1200', '800', '', 300, 1))->toBeNull();
});
