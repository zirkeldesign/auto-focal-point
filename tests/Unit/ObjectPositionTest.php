<?php

declare(strict_types=1);

use ZirkelDesign\AutoFocalPoint\FocalPoint;
use ZirkelDesign\AutoFocalPoint\Frontend\ObjectPosition;

it('adds object-position to an empty style', function () {
    expect(ObjectPosition::withPosition('', new FocalPoint(0.29, 0.41)))->toBe('object-position: 29% 41%');
});

it('appends to an existing style', function () {
    expect(ObjectPosition::withPosition('object-fit: cover;', new FocalPoint(0.29, 0.41)))
        ->toBe('object-fit: cover; object-position: 29% 41%');
});

it('leaves an object-position that is already set', function (string $style) {
    expect(ObjectPosition::withPosition($style, new FocalPoint(0.29, 0.41)))->toBeNull();
})->with([
    'alone' => ['object-position: 10% 20%'],
    'after another rule' => ['width: 100%;object-position:10% 20%'],
    'upper case' => ['OBJECT-POSITION: center'],
]);

it('adds nothing for a centred point', function () {
    expect(ObjectPosition::withPosition('', FocalPoint::center()))->toBeNull();
});

it('does not mistake a custom property for object-position', function () {
    expect(ObjectPosition::withPosition('--my-object-position: 1px', new FocalPoint(0.2, 0.3)))
        ->toBe('--my-object-position: 1px; object-position: 20% 30%');
});

it('leaves a content tag alone when the attachment id is not a number', function (mixed $id) {
    expect(ObjectPosition::contentTag('<img src="a.jpg">', '', $id))->toBe('<img src="a.jpg">')
        ->and(ObjectPosition::contentTag(null, '', 5))->toBeNull();
})->with(['', null, 0]);
