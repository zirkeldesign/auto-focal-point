<?php

declare(strict_types=1);

use ZirkelDesign\AutoFocalPoint\FocalPoint;
use ZirkelDesign\AutoFocalPoint\FocalPointStore;

beforeEach(fn () => afp_reset_meta());

it('returns the stored point as [x, y]', function () {
    FocalPointStore::set(7, new FocalPoint(0.25, 0.8));

    expect(auto_focal_point_get_position(7))->toBe([0.25, 0.8]);
});

it('returns null when no point is set', function () {
    expect(auto_focal_point_get_position(7))->toBeNull();
});
