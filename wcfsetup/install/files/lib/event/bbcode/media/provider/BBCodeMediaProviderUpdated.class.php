<?php

namespace wcf\event\bbcode\media\provider;

use wcf\data\bbcode\media\provider\BBCodeMediaProvider;
use wcf\data\bbcode\media\provider\BBCodeMediaProviderBuilder;
use wcf\event\IPsr14Event;

/**
 * Indicates that a BBCode media provider has been updated.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class BBCodeMediaProviderUpdated implements IPsr14Event
{
    public function __construct(
        public readonly BBCodeMediaProvider $mediaProvider,
        public readonly BBCodeMediaProviderBuilder $builder,
    ) {}
}
