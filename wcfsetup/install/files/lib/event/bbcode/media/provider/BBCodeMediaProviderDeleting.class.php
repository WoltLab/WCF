<?php

namespace wcf\event\bbcode\media\provider;

use wcf\data\bbcode\media\provider\BBCodeMediaProvider;
use wcf\event\IPsr14Event;

/**
 * Indicates that a BBCode media provider is about to be deleted.
 * Fired before any data is removed, allowing the cleanup of linked data.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class BBCodeMediaProviderDeleting implements IPsr14Event
{
    public function __construct(
        public readonly BBCodeMediaProvider $mediaProvider,
    ) {}
}
