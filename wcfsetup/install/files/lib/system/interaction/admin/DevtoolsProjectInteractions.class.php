<?php

namespace wcf\system\interaction\admin;

use wcf\data\devtools\project\DevtoolsProject;
use wcf\system\interaction\AbstractInteractionProvider;
use wcf\system\interaction\DeleteInteraction;
use wcf\system\WCF;

/**
 * Interaction provider for devtools projects.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class DevtoolsProjectInteractions extends AbstractInteractionProvider
{
    public function __construct()
    {
        if (!WCF::getSession()->hasPermission('admin.configuration.package.canInstallPackage')) {
            return;
        }

        $this->addInteractions([
            new DeleteInteraction('core/devtools/projects/%s'),
        ]);
    }

    #[\Override]
    public function getObjectClassName(): string
    {
        return DevtoolsProject::class;
    }
}
