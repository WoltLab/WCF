<?php

namespace wcf\command\package\installation\queue;

use wcf\data\package\installation\queue\PackageInstallationQueue;
use wcf\data\package\installation\queue\PackageInstallationQueueBuilder;

/**
 * Creates a single package installation queue entry.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class CreatePackageInstallationQueue
{
    public function __construct(
        private readonly PackageInstallationQueueBuilder $builder,
    ) {}

    public function __invoke(): PackageInstallationQueue
    {
        return $this->builder->create();
    }
}
