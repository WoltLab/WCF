<?php

namespace wcf\command\package\update\server;

use wcf\data\package\update\server\PackageUpdateServer;
use wcf\data\package\update\server\PackageUpdateServerBuilder;
use wcf\event\package\update\server\PackageUpdateServerDeleted;
use wcf\event\package\update\server\PackageUpdateServerDeleting;
use wcf\system\cache\builder\PackageUpdateCacheBuilder;
use wcf\system\event\EventHandler;

/**
 * Deletes a package update server.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class DeletePackageUpdateServer
{
    public function __construct(
        private readonly PackageUpdateServer $server,
    ) {}

    public function __invoke(): void
    {
        EventHandler::getInstance()->fire(new PackageUpdateServerDeleting($this->server));

        PackageUpdateServerBuilder::delete($this->server);

        PackageUpdateCacheBuilder::getInstance()->reset();

        EventHandler::getInstance()->fire(new PackageUpdateServerDeleted($this->server));
    }
}
