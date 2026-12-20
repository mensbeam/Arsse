<?php
/** @license MIT
 * Copyright 2017 J. King, Dustin Wilson et al.
 * See LICENSE and AUTHORS files for details */

declare(strict_types=1);

namespace JKingWeb\Arsse\Feed;

class EntryExtras {
    public string $urlContentHash;
    public string $urlTitleHash;
    public string $titleContentHash;
    public ?string $title = null;
    public ?string $content = null;
    public ?string $scrapedContent = null;
    public ?string $id = null;
}
