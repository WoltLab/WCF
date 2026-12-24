<?php

namespace wcf\command\package\update\server;

use wcf\data\package\update\server\PackageUpdateServer;
use wcf\data\package\update\server\PackageUpdateServerBuilder;
use wcf\event\package\update\server\PackageUpdateServerCreated;
use wcf\system\cache\builder\PackageUpdateCacheBuilder;
use wcf\system\event\EventHandler;

/**
 * Creates a package update server.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class CreatePackageUpdateServer
{
    public function __construct(
        private readonly PackageUpdateServerBuilder $builder,
    ) {}

    public function __invoke(): PackageUpdateServer
    {
        $server = $this->builder->create();

        PackageUpdateCacheBuilder::getInstance()->reset();

        EventHandler::getInstance()->fire(new PackageUpdateServerCreated(
            $server,
            $this->builder
        ));

        return $server;
    }
}
