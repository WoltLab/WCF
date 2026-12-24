<?php

namespace wcf\command\bbcode\media\provider;

use wcf\data\bbcode\media\provider\BBCodeMediaProvider;
use wcf\data\bbcode\media\provider\BBCodeMediaProviderBuilder;
use wcf\event\bbcode\media\provider\BBCodeMediaProviderCreated;
use wcf\system\cache\builder\BBCodeMediaProviderCacheBuilder;
use wcf\system\event\EventHandler;

/**
 * Creates a BBCode media provider.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class CreateBBCodeMediaProvider
{
    public function __construct(
        private readonly BBCodeMediaProviderBuilder $builder,
    ) {}

    public function __invoke(): BBCodeMediaProvider
    {
        // `BBCodeMediaProviderBuilder` may rename the provider after its creation,
        // the returned object would carry the placeholder name.
        $mediaProvider = new BBCodeMediaProvider($this->builder->create()->providerID);

        BBCodeMediaProviderCacheBuilder::getInstance()->reset();

        EventHandler::getInstance()->fire(new BBCodeMediaProviderCreated(
            $mediaProvider,
            $this->builder
        ));

        return $mediaProvider;
    }
}
