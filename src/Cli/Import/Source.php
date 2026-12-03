<?php

declare(strict_types=1);

namespace ZirkelDesign\AutoFocalPoint\Cli\Import;

use ZirkelDesign\AutoFocalPoint\FocalPoint;

/**
 * Another plugin's focal points, stored in one attachment meta key.
 */
interface Source
{
    /** The name used with --from. */
    public function slug(): string;

    public function name(): string;

    public function metaKey(): string;

    public function point(mixed $value, int $attachmentId): ?FocalPoint;
}
