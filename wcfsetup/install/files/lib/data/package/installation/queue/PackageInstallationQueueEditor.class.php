<?php

namespace wcf\data\package\installation\queue;

use wcf\data\DatabaseObjectEditor;

/**
 * Provides functions to edit package installation queues.
 *
 * @author  Alexander Ebert
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @deprecated 6.3 Use `PackageInstallationQueueBuilder` instead.
 *
 * @mixin       PackageInstallationQueue
 * @extends DatabaseObjectEditor<PackageInstallationQueue>
 */
class PackageInstallationQueueEditor extends DatabaseObjectEditor
{
    /**
     * @inheritDoc
     */
    protected static $baseClass = PackageInstallationQueue::class;
}
