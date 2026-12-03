<?php

declare(strict_types=1);

namespace ZirkelDesign\AutoFocalPoint;

use ZirkelDesign\AutoFocalPoint\Admin\FocalPointField;
use ZirkelDesign\AutoFocalPoint\Cli\ImportMediaFocusPointCommand;
use ZirkelDesign\AutoFocalPoint\Cli\ImportSmartCropCommand;
use ZirkelDesign\AutoFocalPoint\Cli\ImportTheiaCommand;
use ZirkelDesign\AutoFocalPoint\Crop\CacheBust;
use ZirkelDesign\AutoFocalPoint\Crop\CropHooks;
use ZirkelDesign\AutoFocalPoint\Crop\Recrop;
use ZirkelDesign\AutoFocalPoint\Crop\RestRecrop;
use ZirkelDesign\AutoFocalPoint\Editor\CoreBlocks;
use ZirkelDesign\AutoFocalPoint\Editor\Elementor;
use ZirkelDesign\AutoFocalPoint\Frontend\ObjectPosition;

final class Plugin
{
    public static function boot(): void
    {
        add_action('init', [FocalPointStore::class, 'register']);

        FocalPointField::register();
        CropHooks::register();
        CacheBust::register();
        Recrop::register();
        RestRecrop::register();
        ObjectPosition::register();
        CoreBlocks::register();
        Elementor::register();

        if (defined('WP_CLI') && WP_CLI) {
            \WP_CLI::add_command('auto-focal-point import-theia', ImportTheiaCommand::class);
            \WP_CLI::add_command('auto-focal-point import-media-focus-point', ImportMediaFocusPointCommand::class);
            \WP_CLI::add_command('auto-focal-point import-smartcrop', ImportSmartCropCommand::class);
        }
    }
}
