<?php

declare(strict_types=1);

use ZirkelDesign\AutoFocalPoint\Crop\CacheBust;
use ZirkelDesign\AutoFocalPoint\Crop\Recrop;
use ZirkelDesign\AutoFocalPoint\Crop\RestRecrop;
use ZirkelDesign\AutoFocalPoint\FocalPoint;
use ZirkelDesign\AutoFocalPoint\FocalPointStore;

beforeEach(function () {
    afp_reset_meta();

    $this->dir = sys_get_temp_dir().'/afp-test-'.uniqid();
    mkdir($this->dir);

    foreach (['photo.jpg', 'photo-300x200.jpg', 'photo-300x200.jpg.webp', 'photo-300x200.webp', 'photo-300x200.avif', 'photo-1024x683.jpg', 'photo-1024x683@2x.jpg', 'photo-1024x683@2x.jpg.webp', 'photo-1024x683@2x.webp', 'photo.jpg.webp', 'photo@2x.jpg', 'other-300x200.jpg.webp'] as $file) {
        touch("{$this->dir}/{$file}");
    }

    $GLOBALS['__afp_uploads'] = $this->dir;
    $GLOBALS['__afp_files'][7] = "{$this->dir}/photo.jpg";
    $GLOBALS['__afp_attachment_meta'][7] = ['file' => 'photo.jpg', 'sizes' => [
        'medium' => ['file' => 'photo-300x200.jpg'],
        'large' => ['file' => 'photo-1024x683.jpg'],
    ]];
});

afterEach(function () {
    array_map('unlink', glob("{$this->dir}/*"));
    rmdir($this->dir);
});

it('deletes stale optimiser and retina siblings of sub-sizes only', function () {
    Recrop::run(7);

    expect(glob("{$this->dir}/*"))->toEqualCanonicalizing([
        "{$this->dir}/photo.jpg",
        "{$this->dir}/photo-300x200.jpg",
        "{$this->dir}/photo-1024x683.jpg",
        "{$this->dir}/photo.jpg.webp",
        "{$this->dir}/photo@2x.jpg",
        "{$this->dir}/other-300x200.jpg.webp",
    ]);
});

it('bumps the revision on every recrop', function () {
    Recrop::run(7);
    Recrop::run(7);

    expect(CacheBust::revision(7))->toBe(2);
});

it('does nothing when the original upload is missing', function () {
    expect(Recrop::run(8))->toBeFalse()
        ->and(CacheBust::revision(8))->toBe(0);
});

it('recrops only when the point moved', function () {
    FocalPointStore::set(7, new FocalPoint(0.3, 0.4));

    expect(Recrop::ifMoved(7, new FocalPoint(0.3, 0.4, FocalPoint::SOURCE_IMPORTED)))->toBeFalse()
        ->and(Recrop::ifMoved(7, null))->toBeTrue()
        ->and($GLOBALS['__afp_generated'])->toBe([7]);
});

it('recrops after a REST update that moved the point', function () {
    $request = new WP_REST_Request(['id' => 7, 'meta' => [FocalPointStore::META_KEY => ['x' => 0.2, 'y' => 0.8]]]);

    RestRecrop::remember(new stdClass, $request);
    FocalPointStore::set(7, new FocalPoint(0.2, 0.8));
    RestRecrop::recrop(new WP_Post(7), $request, false);

    expect($GLOBALS['__afp_generated'])->toBe([7]);
});

it('leaves REST requests alone that do not touch the point or create the image', function () {
    $other = new WP_REST_Request(['id' => 7, 'alt_text' => 'x']);
    RestRecrop::remember(new stdClass, $other);
    FocalPointStore::set(7, new FocalPoint(0.2, 0.8));
    RestRecrop::recrop(new WP_Post(7), $other, false);

    $create = new WP_REST_Request(['meta' => [FocalPointStore::META_KEY => ['x' => 0.1, 'y' => 0.1]]]);
    RestRecrop::remember(new stdClass, $create);
    RestRecrop::recrop(new WP_Post(7), $create, true);

    expect($GLOBALS['__afp_generated'])->toBe([]);
});

it('does not recrop on the import path', function () {
    FocalPointStore::set(7, new FocalPoint(0.1, 0.9, FocalPoint::SOURCE_IMPORTED));

    expect($GLOBALS['__afp_generated'])->toBe([]);
});

it('defers a recrop while another one runs on the same image', function () {
    add_post_meta(7, '_auto_focal_point_lock', time(), true);

    expect(Recrop::run(7))->toBeFalse()
        ->and($GLOBALS['__afp_generated'])->toBe([])
        ->and($GLOBALS['__afp_scheduled'])->toBe([[Recrop::RETRY_HOOK, [7]]]);
});

it('takes over a lock left by a request that died', function () {
    add_post_meta(7, '_auto_focal_point_lock', time() - 3600, true);

    expect(Recrop::run(7))->toBeTrue()
        ->and(get_post_meta(7, '_auto_focal_point_lock', true))->toBe('');
});

it('releases the lock after a run', function () {
    Recrop::run(7);

    expect(get_post_meta(7, '_auto_focal_point_lock', true))->toBe('');
});

it('recrops an image edited in core\'s editor from the edited file', function () {
    touch("{$this->dir}/photo-e123.jpg");
    $GLOBALS['__afp_attached'][7] = "{$this->dir}/photo-e123.jpg";
    update_post_meta(7, '_wp_attachment_backup_sizes', ['full-orig' => ['file' => 'photo.jpg']]);
    unset($GLOBALS['__afp_attachment_meta'][7]);

    Recrop::run(7);

    expect($GLOBALS['__afp_attachment_meta'][7]['file'])->toBe('photo-e123.jpg');
});

it('never deletes siblings outside the uploads directory', function () {
    $GLOBALS['__afp_uploads'] = sys_get_temp_dir().'/afp-elsewhere';

    expect(CacheBust::deleteSiblings($this->dir, $GLOBALS['__afp_attachment_meta'][7]))->toBe([])
        ->and(file_exists("{$this->dir}/photo-300x200.jpg.webp"))->toBeTrue();
});

it('bumps the revision when someone else regenerates a cropped image', function () {
    FocalPointStore::set(7, new FocalPoint(0.2, 0.8));

    expect(Recrop::regenerated(['file' => 'photo.jpg'], 7))->toBe(['file' => 'photo.jpg'])
        ->and(CacheBust::revision(7))->toBe(1);
});

it('leaves the revision alone when a regenerated image has no point', function (mixed $id) {
    Recrop::regenerated(['file' => 'photo.jpg'], $id);

    expect(CacheBust::revision(7))->toBe(0);
})->with([
    'no point' => 7,
    'no id' => null,
]);
