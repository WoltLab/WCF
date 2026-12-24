<?php

namespace wcf\event\package\update\server;

use wcf\data\package\update\server\PackageUpdateServer;
use wcf\data\package\update\server\PackageUpdateServerBuilder;
use wcf\event\IPsr14Event;

/**
 * Indicates that a package update server has been created.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class PackageUpdateServerCreated implements IPsr14Event
{
    public function __construct(
        public readonly PackageUpdateServer $server,
        public readonly PackageUpdateServerBuilder $builder,
    ) {}
}
