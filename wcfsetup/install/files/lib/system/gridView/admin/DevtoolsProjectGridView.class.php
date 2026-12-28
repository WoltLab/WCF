<?php

namespace wcf\system\gridView\admin;

use wcf\acp\form\DevtoolsProjectEditForm;
use wcf\acp\page\DevtoolsProjectPipListPage;
use wcf\acp\page\DevtoolsProjectSyncPage;
use wcf\data\DatabaseObject;
use wcf\data\devtools\project\DevtoolsProject;
use wcf\data\devtools\project\DevtoolsProjectList;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\gridView\AbstractGridView;
use wcf\system\gridView\GridViewColumn;
use wcf\system\gridView\GridViewRowLink;
use wcf\system\gridView\renderer\DefaultColumnRenderer;
use wcf\system\gridView\renderer\ObjectIdColumnRenderer;
use wcf\system\interaction\admin\DevtoolsProjectInteractions;
use wcf\system\interaction\Divider;
use wcf\system\interaction\EditInteraction;
use wcf\system\interaction\IInteraction;
use wcf\system\interaction\LinkInteraction;
use wcf\system\WCF;
use wcf\util\StringUtil;

/**
 * Grid view for the list of devtools projects.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends AbstractGridView<DevtoolsProject, DevtoolsProjectList>
 */
#[RequiresAcpAuthentication]
final class DevtoolsProjectGridView extends AbstractGridView
{
    public function __construct()
    {
        $this->addColumns([
            GridViewColumn::for('projectID')
                ->label('wcf.global.objectID')
                ->renderer(new ObjectIdColumnRenderer())
                ->sortable(),
            GridViewColumn::for('name')
                ->label('wcf.acp.devtools.project.name')
                ->titleColumn()
                ->sortable(),
            GridViewColumn::for('path')
                ->label('wcf.acp.devtools.project.path')
                ->renderer(
                    new class extends DefaultColumnRenderer {
                        #[\Override]
                        public function getClasses(): string
                        {
                            return parent::getClasses() . ' gridView__column-smallText devtoolsProject__path';
                        }
                    }
                )
                ->sortable(),
        ]);

        $provider = new DevtoolsProjectInteractions();
        $provider->prependInteractions([
            new EditInteraction(DevtoolsProjectEditForm::class),
            new Divider(),
        ]);
        $this->setInteractionProvider($provider);

        $this->addQuickInteraction($this->getLinkButton(
            'sync',
            DevtoolsProjectSyncPage::class,
            'wcf.acp.devtools.project.sync',
            'devtoolsProjectSync'
        ));
        $this->addQuickInteraction($this->getLinkButton(
            'pips',
            DevtoolsProjectPipListPage::class,
            'wcf.acp.devtools.project.pips'
        ));

        $this->setDefaultSortField('name');
        $this->addRowLink(new GridViewRowLink(DevtoolsProjectEditForm::class));

        // The filter by name runs in the browser and must know all projects.
        $this->setRowsPerPage(\PHP_INT_MAX);
    }

    #[\Override]
    public function isAccessible(): bool
    {
        return \ENABLE_DEVELOPER_TOOLS !== 0
            && WCF::getSession()->hasPermission('admin.configuration.package.canInstallPackage');
    }

    #[\Override]
    protected function createObjectList(): DevtoolsProjectList
    {
        return new DevtoolsProjectList();
    }

    private function getLinkButton(
        string $identifier,
        string $controllerClass,
        string $languageItem,
        string $cssClass = ''
    ): IInteraction {
        return new class($identifier, $controllerClass, $languageItem, $cssClass) extends LinkInteraction {
            public function __construct(
                string $identifier,
                string $controllerClass,
                string $languageItem,
                private readonly string $cssClass
            ) {
                parent::__construct($identifier, $controllerClass, $languageItem);
            }

            #[\Override]
            public function render(DatabaseObject $object): string
            {
                return \sprintf(
                    '<a href="%s" class="button small %s">%s</a>',
                    StringUtil::encodeHTML($this->getLink($object)),
                    StringUtil::encodeHTML($this->cssClass),
                    $this->getTitle($object)
                );
            }
        };
    }
}
