<?php

declare(strict_types=1);

use ZirkelDesign\AutoFocalPoint\Crop\CacheBust;

beforeEach(fn () => afp_reset_meta());

it('leaves URLs of never-recropped images untouched', function () {
    $sources = [300 => ['url' => 'https://x.test/a-300x200.jpg', 'descriptor' => 'w', 'value' => 300]];

    expect(CacheBust::imageSrc(['https://x.test/a.jpg', 1, 1, false], 3)[0])->toBe('https://x.test/a.jpg')
        ->and(CacheBust::srcset($sources, [300, 200], '', [], 3))->toBe($sources);
});

it('versions image src and every srcset source after a recrop', function () {
    CacheBust::bump(3);
    CacheBust::bump(3);

    $sources = CacheBust::srcset([
        300 => ['url' => 'https://x.test/a-300x200.jpg', 'descriptor' => 'w', 'value' => 300],
        1024 => ['url' => 'https://x.test/a-1024x683.jpg?w=1', 'descriptor' => 'w', 'value' => 1024],
    ], [300, 200], '', [], 3);

    expect(CacheBust::imageSrc(['https://x.test/a-300x200.jpg', 300, 200, true], 3)[0])->toBe('https://x.test/a-300x200.jpg?afp=2')
        ->and(array_column($sources, 'url'))->toBe(['https://x.test/a-300x200.jpg?afp=2', 'https://x.test/a-1024x683.jpg?w=1&afp=2']);
});

it('passes a failed image lookup through', function () {
    CacheBust::bump(3);

    expect(CacheBust::imageSrc(false, 3))->toBeFalse();
});

it('does not fail on the loose values core and themes pass to the hooks', function (mixed $id) {
    CacheBust::bump(3);

    expect(CacheBust::imageSrc(['https://x.test/a.jpg', 1, 1, false], $id)[0])->toBe('https://x.test/a.jpg')
        ->and(CacheBust::srcset([['url' => 'https://x.test/a.jpg']], null, null, null, $id))->toBe([['url' => 'https://x.test/a.jpg']])
        ->and(CacheBust::contentTag(null, '', $id))->toBeNull()
        ->and(CacheBust::imageSrc(null, 3))->toBeNull();
})->with([
    'empty string' => '',
    'null' => null,
    'array' => [[]],
]);
