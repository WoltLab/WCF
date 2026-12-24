<?php

namespace wcf\event\package\update\server;

use wcf\data\package\update\server\PackageUpdateServer;
use wcf\event\IPsr14Event;

/**
 * Indicates that a package update server is about to be deleted.
 * Fired before any data is removed, allowing the cleanup of linked data.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class PackageUpdateServerDeleting implements IPsr14Event
{
    public function __construct(
        public readonly PackageUpdateServer $server,
    ) {}
}
