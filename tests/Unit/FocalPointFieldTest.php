<?php

declare(strict_types=1);

use ZirkelDesign\AutoFocalPoint\Admin\FocalPointField;
use ZirkelDesign\AutoFocalPoint\FocalPoint;

it('turns percent inputs into a manual point', function () {
    $point = FocalPointField::parse('29.5', ' 41 ');

    expect($point)->toBeInstanceOf(FocalPoint::class)
        ->and($point->x)->toBe(0.295)
        ->and($point->y)->toBe(0.41)
        ->and($point->source)->toBe(FocalPoint::SOURCE_MANUAL);
});

it('clears the point when both inputs are empty', function () {
    expect(FocalPointField::parse('', ' '))->toBeNull();
});

it('leaves the point alone on half-filled or garbage input', function (mixed $x, mixed $y) {
    expect(FocalPointField::parse($x, $y))->toBeFalse();
})->with([
    ['50', ''],
    ['abc', '50'],
    [['50'], '50'],
]);

it('clamps out-of-range percentages', function () {
    $point = FocalPointField::parse('-10', '250');

    expect($point->x)->toBe(0.0)->and($point->y)->toBe(1.0);
});

it('treats no point and the centre as the same crop', function () {
    expect(FocalPoint::samePosition(null, FocalPoint::center()))->toBeTrue()
        ->and(FocalPoint::samePosition(null, new FocalPoint(0.3, 0.5)))->toBeFalse()
        ->and(FocalPoint::samePosition(new FocalPoint(0.30001, 0.5), new FocalPoint(0.3, 0.5)))->toBeTrue();
});
