<?php

namespace wcf\data\package\installation\plugin;

use wcf\data\AbstractDatabaseObjectAction;

/**
 * Executes package installation plugin-related actions.
 *
 * @author  Alexander Ebert
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @deprecated 6.3 Use `PackageInstallationPluginBuilder` instead.
 *
 * @extends AbstractDatabaseObjectAction<PackageInstallationPlugin, PackageInstallationPluginEditor>
 */
class PackageInstallationPluginAction extends AbstractDatabaseObjectAction
{
    /**
     * @inheritDoc
     */
    protected $className = PackageInstallationPluginEditor::class;
}
