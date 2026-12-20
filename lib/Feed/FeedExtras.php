<?php
/** @license MIT
 * Copyright 2017 J. King, Dustin Wilson et al.
 * See LICENSE and AUTHORS files for details */

declare(strict_types=1);

namespace JKingWeb\Arsse\Feed;

use MensBeam\Lax\Icon;

class FeedExtras {
    public \DateTimeImmutable $nextFetch;
    public ?Icon $icon = null;
    public array $newEntries = [];
    public array $updatedEntries = [];
    public bool $modified = true;
    public ?string $title = null;
    public ?string $author = null;
}
