<?php
/** @license MIT
 * Copyright 2017 J. King, Dustin Wilson et al.
 * See LICENSE and AUTHORS files for details */

declare(strict_types=1);

namespace JKingWeb\Arsse\REST\Reader\FreshRSS;

class Reader extends \JKingWeb\Arsse\REST\Reader\Reader {
    protected int $mode = self::MODE_FRESHRSS;
}
