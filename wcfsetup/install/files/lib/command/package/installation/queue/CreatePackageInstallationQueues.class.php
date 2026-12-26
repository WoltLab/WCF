<?php

namespace wcf\command\package\installation\queue;

use wcf\data\package\installation\queue\PackageInstallationQueue;
use wcf\data\package\installation\queue\PackageInstallationQueueBuilder;
use wcf\system\package\PackageInstallationScheduler;
use wcf\system\WCF;

/**
 * Creates the package installation queue entries for a stack of packages that
 * are installed or updated in a single process and returns the first entry.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @phpstan-import-type StackEntry from PackageInstallationScheduler
 */
final class CreatePackageInstallationQueues
{
    /**
     * @param non-empty-array<int, StackEntry> $stack
     */
    public function __construct(
        private readonly int $userID,
        private readonly array $stack,
    ) {}

    public function __invoke(): PackageInstallationQueue
    {
        $firstQueue = null;
        $queue = null;

        WCF::getDB()->beginTransaction();
        $committed = false;
        try {
            foreach ($this->stack as $package) {
                $builder = PackageInstallationQueueBuilder::forCreate();
                if ($queue === null) {
                    $builder->setProcessNo(PackageInstallationQueue::getNewProcessNo());
                } else {
                    $builder->setParentQueue($queue);
                }

                $queue = $builder
                    ->setUserID($this->userID)
                    ->setPackage($package['package'])
                    ->setPackageName($package['packageName'])
                    ->setPackageID($package['packageID'] !== 0 ? $package['packageID'] : null)
                    ->setArchive($package['archive'])
                    ->setAction($package['action'])
                    ->create();

                $firstQueue ??= $queue;
            }

            WCF::getDB()->commitTransaction();
            $committed = true;
        } finally {
            if (!$committed) {
                WCF::getDB()->rollBackTransaction();
            }
        }

        return $firstQueue;
    }
}
