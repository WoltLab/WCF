<?php

namespace wcf\command\bbcode\media\provider;

use wcf\data\bbcode\media\provider\BBCodeMediaProvider;
use wcf\data\bbcode\media\provider\BBCodeMediaProviderBuilder;
use wcf\event\bbcode\media\provider\BBCodeMediaProviderDeleted;
use wcf\event\bbcode\media\provider\BBCodeMediaProviderDeleting;
use wcf\system\cache\builder\BBCodeMediaProviderCacheBuilder;
use wcf\system\event\EventHandler;

/**
 * Deletes a BBCode media provider.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class DeleteBBCodeMediaProvider
{
    public function __construct(
        private readonly BBCodeMediaProvider $mediaProvider,
    ) {}

    public function __invoke(): void
    {
        EventHandler::getInstance()->fire(new BBCodeMediaProviderDeleting($this->mediaProvider));

        BBCodeMediaProviderBuilder::delete($this->mediaProvider);

        BBCodeMediaProviderCacheBuilder::getInstance()->reset();

        EventHandler::getInstance()->fire(new BBCodeMediaProviderDeleted($this->mediaProvider));
    }
}
