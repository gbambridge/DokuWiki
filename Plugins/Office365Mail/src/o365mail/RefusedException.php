<?php

namespace dokuwiki\plugin\o365mail;

/**
 * Microsoft answered and said no, so trying again without an admin's help is pointless
 *
 * @license GPL 2 https://www.gnu.org/licenses/gpl-2.0.html
 */
class RefusedException extends \RuntimeException
{
}
