<?php

// The one Elementor class the plugin touches, for PHPStan only. Elementor is optional at runtime.

namespace Elementor;

class Plugin
{
    public static ?self $instance = null;

    public ?object $files_manager = null;
}
