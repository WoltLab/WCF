<?php

namespace wcf\command\package\update\server;

use wcf\data\package\update\server\PackageUpdateServer;
use wcf\data\package\update\server\PackageUpdateServerBuilder;
use wcf\event\package\update\server\PackageUpdateServerUpdated;
use wcf\system\cache\builder\PackageUpdateCacheBuilder;
use wcf\system\event\EventHandler;

/**
 * Updates a package update server.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class UpdatePackageUpdateServer
{
    public function __construct(
        private readonly PackageUpdateServerBuilder $builder,
    ) {}

    public function __invoke(): PackageUpdateServer
    {
        $server = $this->builder->update();

        PackageUpdateCacheBuilder::getInstance()->reset();

        EventHandler::getInstance()->fire(new PackageUpdateServerUpdated(
            $server,
            $this->builder
        ));

        return $server;
    }
}
