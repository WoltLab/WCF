<?php

namespace wcf\command\bbcode\media\provider;

use wcf\data\bbcode\media\provider\BBCodeMediaProvider;
use wcf\data\bbcode\media\provider\BBCodeMediaProviderBuilder;
use wcf\event\bbcode\media\provider\BBCodeMediaProviderUpdated;
use wcf\system\cache\builder\BBCodeMediaProviderCacheBuilder;
use wcf\system\event\EventHandler;

/**
 * Updates a BBCode media provider.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class UpdateBBCodeMediaProvider
{
    public function __construct(
        private readonly BBCodeMediaProviderBuilder $builder,
    ) {}

    public function __invoke(): BBCodeMediaProvider
    {
        $mediaProvider = $this->builder->update();

        BBCodeMediaProviderCacheBuilder::getInstance()->reset();

        EventHandler::getInstance()->fire(new BBCodeMediaProviderUpdated(
            $mediaProvider,
            $this->builder
        ));

        return $mediaProvider;
    }
}
