<?php

namespace wcf\command\service\worker;

use wcf\data\service\worker\ServiceWorker;
use wcf\data\service\worker\ServiceWorkerBuilder;

/**
 * Deletes a service worker.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class DeleteServiceWorker
{
    public function __construct(
        private readonly ServiceWorker $serviceWorker,
    ) {}

    public function __invoke(): void
    {
        ServiceWorkerBuilder::delete($this->serviceWorker);
    }
}
