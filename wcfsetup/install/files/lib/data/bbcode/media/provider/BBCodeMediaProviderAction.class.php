<?php

namespace wcf\data\bbcode\media\provider;

use wcf\command\bbcode\media\provider\DisableBBCodeMediaProvider;
use wcf\command\bbcode\media\provider\EnableBBCodeMediaProvider;
use wcf\data\AbstractDatabaseObjectAction;
use wcf\data\IToggleAction;

/**
 * Executes BBCode media provider-related actions.
 *
 * @author  Tim Duesterhus
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @deprecated 6.3 Use `BBCodeMediaProviderBuilder` and commands instead.
 *
 * @extends AbstractDatabaseObjectAction<BBCodeMediaProvider, BBCodeMediaProviderEditor>
 */
class BBCodeMediaProviderAction extends AbstractDatabaseObjectAction implements IToggleAction
{
    /**
     * @inheritDoc
     */
    protected $className = BBCodeMediaProviderEditor::class;

    /**
     * @inheritDoc
     */
    protected $permissionsDelete = ['admin.content.bbcode.canManageBBCode'];

    /**
     * @inheritDoc
     */
    protected $permissionsUpdate = ['admin.content.bbcode.canManageBBCode'];

    /**
     * @inheritDoc
     */
    protected $requireACP = ['delete', 'update'];

    /**
     * @deprecated 6.3
     */
    #[\Override]
    public function validateToggle()
    {
        $this->validateUpdate();
    }

    /**
     * @deprecated 6.3 use the `EnableBBCodeMediaProvider` or `DisableBBCodeMediaProvider` commands instead.
     */
    #[\Override]
    public function toggle()
    {
        if ($this->objects === []) {
            $this->readObjects();
        }

        foreach ($this->getObjects() as $editor) {
            if ($editor->isDisabled !== 0) {
                new EnableBBCodeMediaProvider($editor->getDecoratedObject())();
            } else {
                new DisableBBCodeMediaProvider($editor->getDecoratedObject())();
            }
        }
    }
}
