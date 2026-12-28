<?php

namespace wcf\data\object\type;

use wcf\data\AbstractDatabaseObjectAction;

/**
 * Executes object type-related actions.
 *
 * @author  Alexander Ebert
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @deprecated 6.3 Use `ObjectTypeBuilder` and the commands in `wcf\command\object\type` instead.
 *
 * @extends AbstractDatabaseObjectAction<ObjectType, ObjectTypeEditor>
 */
class ObjectTypeAction extends AbstractDatabaseObjectAction
{
    /**
     * @inheritDoc
     */
    protected $className = ObjectTypeEditor::class;
}
