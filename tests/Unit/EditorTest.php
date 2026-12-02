<?php

declare(strict_types=1);

use ZirkelDesign\AutoFocalPoint\Editor\CoreBlocks;
use ZirkelDesign\AutoFocalPoint\Editor\Elementor;
use ZirkelDesign\AutoFocalPoint\FocalPoint;
use ZirkelDesign\AutoFocalPoint\FocalPointStore;

beforeEach(function () {
    afp_reset_meta();
    FocalPointStore::set(9, new FocalPoint(0.6, 0.2));
});

it('replaces a declaration and keeps everything else', function (string $style, string $expected) {
    expect(CoreBlocks::withDeclaration($style, 'object-position', '60% 20%'))->toBe($expected);
})->with([
    'replaces' => ['object-position:50% 50%;', 'object-position:60% 20%;'],
    'keeps others' => ['height:10px; Object-Position : 50% 50%;color:red', 'height:10px;color:red;object-position:60% 20%;'],
    'appends' => ['', 'object-position:60% 20%;'],
    'data uri survives' => ['background-image:url(data:image/png;base64,AAA);object-position:1% 1%', 'background-image:url(data:image/png;base64,AAA);object-position:60% 20%;'],
    'custom property untouched' => ['--object-position:1% 1%', '--object-position:1% 1%;object-position:60% 20%;'],
]);

it('gives a background image without a position the focal point', function () {
    $block = ['blockName' => 'core/group', 'attrs' => ['style' => ['background' => ['backgroundImage' => ['id' => 9, 'url' => 'x.jpg']]]]];

    expect(CoreBlocks::backgroundSupport($block)['attrs']['style']['background']['backgroundPosition'])->toBe('60% 20%');
});

it('leaves a chosen background position, other images and odd input alone', function (mixed $block) {
    expect(CoreBlocks::backgroundSupport($block))->toBe($block);
})->with([
    'chosen' => [['attrs' => ['style' => ['background' => ['backgroundImage' => ['id' => 9], 'backgroundPosition' => '0% 0%']]]]],
    'no point' => [['attrs' => ['style' => ['background' => ['backgroundImage' => ['id' => 4]]]]]],
    'url only' => [['attrs' => ['style' => ['background' => ['backgroundImage' => ['url' => 'x.jpg']]]]]],
    'no attrs' => [['blockName' => 'core/paragraph']],
    'null' => [null],
]);

it('skips Media & Text and Cover that set their own focal point or do not fill', function () {
    $html = '<figure class="wp-block-media-text__media"><img style="object-position:50% 50%"></figure>';

    expect(CoreBlocks::mediaText($html, ['attrs' => ['mediaId' => 9, 'imageFill' => true, 'focalPoint' => ['x' => 0.1, 'y' => 0.1]]]))->toBe($html)
        ->and(CoreBlocks::mediaText($html, ['attrs' => ['mediaId' => 9]]))->toBe($html)
        ->and(CoreBlocks::cover('<div class="wp-block-cover__image-background"></div>', ['attrs' => ['id' => 9]]))->toBe('<div class="wp-block-cover__image-background"></div>')
        ->and(CoreBlocks::cover(null, []))->toBeNull();
});

it('sets an Elementor background to Custom at the point when its position is Default', function () {
    $changes = Elementor::positions([
        'background_background' => 'classic',
        'background_image' => ['id' => 9, 'url' => 'x.jpg'],
        'background_position' => '',
        'background_image_mobile' => ['id' => 9, 'url' => 'x.jpg'],
        'background_position_mobile' => '',
        'background_image_tablet' => ['id' => 4, 'url' => 'y.jpg'],
    ]);

    expect($changes)->toBe([
        'background_position' => 'initial',
        'background_xpos' => ['unit' => '%', 'size' => 60.0, 'sizes' => []],
        'background_ypos' => ['unit' => '%', 'size' => 20.0, 'sizes' => []],
        'background_position_mobile' => 'initial',
        'background_xpos_mobile' => ['unit' => '%', 'size' => 60.0, 'sizes' => []],
        'background_ypos_mobile' => ['unit' => '%', 'size' => 20.0, 'sizes' => []],
    ]);
});

it('leaves Elementor backgrounds with a chosen position or no image alone', function (array $settings) {
    expect(Elementor::positions($settings))->toBe([]);
})->with([
    'explicit desktop' => [['background_background' => 'classic', 'background_image' => ['id' => 9], 'background_position' => 'top left']],
    'gradient' => [['background_background' => 'gradient', 'background_image' => ['id' => 9]]],
    'no point' => [['background_background' => 'classic', 'background_image' => ['id' => 4]]],
    'nothing' => [[]],
]);

it('treats any saved Image widget object-position as the editor\'s choice', function () {
    expect(Elementor::hasOwnObjectPosition(['object-position' => 'top center']))->toBeTrue()
        ->and(Elementor::hasOwnObjectPosition(['object-position_mobile' => 'center left']))->toBeTrue()
        ->and(Elementor::hasOwnObjectPosition(['object-fit' => 'cover']))->toBeFalse();
});

it('marks images instead of positioning them while a widget with its own position renders', function () {
    $post = new WP_Post(9);

    Elementor::beforeWidget(new class
    {
        public function get_data(string $key): array
        {
            return ['object-position' => 'top center'];
        }
    });
    $inside = ZirkelDesign\AutoFocalPoint\Frontend\ObjectPosition::attributes([], $post);
    Elementor::afterWidget(null);
    $after = ZirkelDesign\AutoFocalPoint\Frontend\ObjectPosition::attributes([], $post);

    expect($inside)->toBe(['data-afp-skip' => ''])
        ->and($after)->toBe(['style' => 'object-position: 60% 20%']);
});
