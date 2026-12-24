<?php

namespace wcf\event\smiley;

use wcf\data\smiley\Smiley;
use wcf\event\IPsr14Event;

/**
 * Indicates that a smiley has been deleted.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class SmileyDeleted implements IPsr14Event
{
    public function __construct(
        public readonly Smiley $smiley,
    ) {}
}
