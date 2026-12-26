<?php

namespace wcf\event\bbcode;

use wcf\data\bbcode\BBCode;
use wcf\data\bbcode\BBCodeBuilder;
use wcf\event\IPsr14Event;

/**
 * Indicates that a bbcode has been updated.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class BBCodeUpdated implements IPsr14Event
{
    public function __construct(
        public readonly BBCode $bbcode,
        public readonly BBCodeBuilder $builder,
    ) {}
}
