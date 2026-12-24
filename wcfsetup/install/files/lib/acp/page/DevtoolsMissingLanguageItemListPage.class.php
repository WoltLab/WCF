<?php

namespace wcf\acp\page;

use wcf\page\AbstractGridViewPage;
use wcf\system\gridView\admin\DevtoolsMissingLanguageItemGridView;

/**
 * Shows the list of missing language item log entries.
 *
 * @author  Matthias Schmidt
 * @copyright   2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since   5.3
 *
 * @extends AbstractGridViewPage<DevtoolsMissingLanguageItemGridView>
 */
class DevtoolsMissingLanguageItemListPage extends AbstractGridViewPage
{
    /**
     * @inheritDoc
     */
    public $activeMenuItem = 'wcf.acp.menu.link.devtools.missingLanguageItem.list';

    /**
     * @inheritDoc
     */
    public $neededModules = ['ENABLE_DEVELOPER_TOOLS'];

    /**
     * @inheritDoc
     */
    public $neededPermissions = ['admin.configuration.package.canInstallPackage'];

    #[\Override]
    protected function createGridView(): DevtoolsMissingLanguageItemGridView
    {
        return new DevtoolsMissingLanguageItemGridView();
    }
}
