<?php

namespace wcf\acp\form;

use wcf\acp\page\TemplateListPage;
use wcf\data\template\Template;
use wcf\form\AbstractDatabaseObjectBuilderForm;
use wcf\http\Helper;
use wcf\system\exception\IllegalLinkException;
use wcf\system\interaction\admin\TemplateInteractions;
use wcf\system\interaction\StandaloneInteractionContextMenuComponent;
use wcf\system\request\LinkHandler;
use wcf\system\WCF;

/**
 * Shows the form for adding new templates.
 *
 * @author  Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
class TemplateEditForm extends TemplateAddForm
{
    /**
     * @inheritDoc
     */
    public $activeMenuItem = 'wcf.acp.menu.link.template.list';

    public string $formAction = 'edit';

    #[\Override]
    public function readParameters()
    {
        AbstractDatabaseObjectBuilderForm::readParameters();

        $this->formObject = Helper::fetchObjectFromQueryParameter(Template::class);

        if ($this->formObject->templateGroupID === null) {
            throw new IllegalLinkException();
        }
    }

    #[\Override]
    public function readData(): void
    {
        AbstractDatabaseObjectBuilderForm::readData();
    }

    #[\Override]
    public function assignVariables()
    {
        parent::assignVariables();

        WCF::getTPL()->assign([
            'interactionContextMenu' => StandaloneInteractionContextMenuComponent::forContentHeaderButton(
                new TemplateInteractions(),
                $this->formObject,
                LinkHandler::getInstance()->getControllerLink(TemplateListPage::class)
            ),
        ]);
    }
}
