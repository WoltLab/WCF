<?php

namespace wcf\acp\form;

use wcf\acp\page\BBCodeListPage;
use wcf\data\bbcode\BBCode;
use wcf\http\Helper;
use wcf\system\interaction\admin\BBCodeInteractions;
use wcf\system\interaction\StandaloneInteractionContextMenuComponent;
use wcf\system\request\LinkHandler;
use wcf\system\WCF;

/**
 * Shows the bbcode edit form.
 *
 * @author      Tim Duesterhus, Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
class BBCodeEditForm extends BBCodeAddForm
{
    /**
     * @inheritDoc
     */
    public $activeMenuItem = 'wcf.acp.menu.link.bbcode.list';

    /**
     * @inheritDoc
     */
    public string $formAction = 'edit';

    /**
     * list of native bbcodes
     * @var string[]
     */
    public static $nativeBBCodes = [
        'b',
        'i',
        'u',
        's',
        'sub',
        'sup',
        'list',
        'align',
        'color',
        'size',
        'font',
        'url',
        'img',
        'email',
        'table',
    ];

    #[\Override]
    public function readParameters(): void
    {
        parent::readParameters();

        $this->formObject = Helper::fetchObjectFromQueryParameter(BBCode::class);
    }

    #[\Override]
    protected function getButtonFormFields(): array
    {
        // The buttons of native bbcodes are provided by the editor itself.
        if (\in_array($this->formObject->bbcodeTag, self::$nativeBBCodes, true)) {
            return [];
        }

        return parent::getButtonFormFields();
    }

    #[\Override]
    public function assignVariables(): void
    {
        parent::assignVariables();

        WCF::getTPL()->assign([
            'interactionContextMenu' => StandaloneInteractionContextMenuComponent::forContentHeaderButton(
                new BBCodeInteractions(),
                $this->formObject,
                LinkHandler::getInstance()->getControllerLink(BBCodeListPage::class)
            ),
        ]);
    }
}
