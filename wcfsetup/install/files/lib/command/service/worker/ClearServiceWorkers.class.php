<?php

namespace wcf\command\service\worker;

use wcf\data\service\worker\ServiceWorkerBuilder;

/**
 * Deletes all service workers.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class ClearServiceWorkers
{
    public function __invoke(): void
    {
        ServiceWorkerBuilder::clearAll();
    }
}
