<?php

namespace wcf\command\bbcode\media\provider;

use wcf\data\bbcode\media\provider\BBCodeMediaProvider;
use wcf\data\bbcode\media\provider\BBCodeMediaProviderBuilder;
use wcf\event\bbcode\media\provider\BBCodeMediaProviderEnabled;
use wcf\system\cache\builder\BBCodeMediaProviderCacheBuilder;
use wcf\system\event\EventHandler;

/**
 * Enables a bbcode media provider.
 *
 * @author Olaf Braun
 * @copyright 2001-2025 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 */
final class EnableBBCodeMediaProvider
{
    public function __construct(private readonly BBCodeMediaProvider $mediaProvider) {}

    public function __invoke(): void
    {
        $mediaProvider = BBCodeMediaProviderBuilder::forUpdate($this->mediaProvider)
            ->setIsDisabled(false)
            ->update();

        BBCodeMediaProviderCacheBuilder::getInstance()->reset();

        $event = new BBCodeMediaProviderEnabled($mediaProvider);
        EventHandler::getInstance()->fire($event);
    }
}
