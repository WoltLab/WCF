<?php

namespace wcf\acp\form;

use wcf\acp\page\SmileyListPage;
use wcf\data\smiley\Smiley;
use wcf\http\Helper;
use wcf\system\interaction\admin\SmileyInteractions;
use wcf\system\interaction\StandaloneInteractionContextMenuComponent;
use wcf\system\request\LinkHandler;
use wcf\system\WCF;

/**
 * Shows the smiley edit form.
 *
 * @author      Tim Duesterhus, Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
class SmileyEditForm extends SmileyAddForm
{
    /**
     * @inheritDoc
     */
    public $activeMenuItem = 'wcf.acp.menu.link.smiley.list';

    /**
     * @inheritDoc
     */
    public string $formAction = 'edit';

    #[\Override]
    public function readParameters(): void
    {
        parent::readParameters();

        $this->formObject = Helper::fetchObjectFromQueryParameter(Smiley::class);
    }

    #[\Override]
    public function saved(): void
    {
        parent::saved();

        // An uploaded image has been moved, the form must no longer offer the
        // upload and has to show the new path instead.
        $this->form->cleanup();
        $this->formObject = $this->object;
        $this->buildForm();
        $this->form->updatedObject($this->formObject);
        $this->form->showSuccessMessage(true);
    }

    #[\Override]
    public function assignVariables(): void
    {
        parent::assignVariables();

        WCF::getTPL()->assign([
            'interactionContextMenu' => StandaloneInteractionContextMenuComponent::forContentHeaderButton(
                new SmileyInteractions(),
                $this->formObject,
                LinkHandler::getInstance()->getControllerLink(SmileyListPage::class)
            ),
        ]);
    }
}
