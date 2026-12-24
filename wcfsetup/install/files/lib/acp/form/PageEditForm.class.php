<?php

namespace wcf\acp\form;

use wcf\acp\page\PageListPage;
use wcf\data\page\Page;
use wcf\data\page\PageBuilder;
use wcf\form\AbstractDatabaseObjectBuilderForm;
use wcf\http\Helper;
use wcf\system\interaction\admin\PageInteractions;
use wcf\system\interaction\StandaloneInteractionContextMenuComponent;
use wcf\system\request\LinkHandler;
use wcf\system\version\VersionTracker;
use wcf\system\WCF;

/**
 * Shows the page edit form.
 *
 * @author  Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
class PageEditForm extends PageAddForm
{
    /**
     * @inheritDoc
     */
    public $activeMenuItem = 'wcf.acp.menu.link.cms.page.list';

    /**
     * @inheritDoc
     */
    public string $formAction = 'edit';

    #[\Override]
    public function readParameters(): void
    {
        parent::readParameters();

        $this->formObject = Helper::fetchObjectFromQueryParameter(Page::class);
        $this->pageType = $this->formObject->pageType;
        $this->isMultilingual = $this->formObject->isMultilingual;
    }

    #[\Override]
    protected function readPageType(): void
    {
        // not required for editing
    }

    #[\Override]
    protected function setFormAction(): void
    {
        AbstractDatabaseObjectBuilderForm::setFormAction();
    }

    #[\Override]
    protected function getDatabaseObjectBuilder(): PageBuilder
    {
        $builder = PageBuilder::forUpdate($this->formObject)
            ->setLastUpdateTime(\TIME_NOW);

        // Plugins can remove the field for pages that do not support custom urls.
        if (
            $this->pageType === 'system'
            && $this->form->getFormField('customURL')?->isAvailable() !== true
        ) {
            $builder
                ->setControllerCustomURL('')
                ->setOverrideApplicationPackageID(null);
        }

        return $builder;
    }

    #[\Override]
    public function assignVariables(): void
    {
        parent::assignVariables();

        WCF::getTPL()->assign([
            'pageID' => $this->formObject->pageID,
            'page' => $this->object ?? $this->formObject,
            'lastVersion' => VersionTracker::getInstance()->getLastVersion(
                'com.woltlab.wcf.page',
                $this->formObject->pageID
            ),
            'interactionContextMenu' => StandaloneInteractionContextMenuComponent::forContentHeaderButton(
                new PageInteractions(),
                $this->formObject,
                LinkHandler::getInstance()->getControllerLink(PageListPage::class)
            ),
        ]);
    }
}
