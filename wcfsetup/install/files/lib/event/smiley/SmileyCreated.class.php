<?php

namespace wcf\event\smiley;

use wcf\data\smiley\Smiley;
use wcf\data\smiley\SmileyBuilder;
use wcf\event\IPsr14Event;

/**
 * Indicates that a smiley has been created.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class SmileyCreated implements IPsr14Event
{
    public function __construct(
        public readonly Smiley $smiley,
        public readonly SmileyBuilder $builder,
    ) {}
}
