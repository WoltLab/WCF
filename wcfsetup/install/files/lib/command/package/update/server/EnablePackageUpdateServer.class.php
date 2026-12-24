<?php

namespace wcf\command\package\update\server;

use wcf\data\package\update\server\PackageUpdateServer;
use wcf\data\package\update\server\PackageUpdateServerBuilder;
use wcf\event\package\update\server\PackageUpdateServerEnabled;
use wcf\system\cache\builder\PackageUpdateCacheBuilder;
use wcf\system\event\EventHandler;

/**
 * Enables a package update server.
 *
 * @author Olaf Braun
 * @copyright 2001-2025 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 */
final class EnablePackageUpdateServer
{
    public function __construct(private readonly PackageUpdateServer $server) {}

    public function __invoke(): void
    {
        $server = PackageUpdateServerBuilder::forUpdate($this->server)
            ->setIsDisabled(false)
            ->update();

        PackageUpdateCacheBuilder::getInstance()->reset();

        $event = new PackageUpdateServerEnabled($server);
        EventHandler::getInstance()->fire($event);
    }
}
