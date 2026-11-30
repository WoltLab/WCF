<?php

namespace wcf\data\template\listener;

use wcf\data\DatabaseObjectEditor;
use wcf\data\IEditableCachedObject;
use wcf\system\cache\builder\TemplateListenerCodeCacheBuilder;
use wcf\system\language\LanguageFactory;

/**
 * Provides functions to edit template listeners.
 *
 * @author  Alexander Ebert
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @deprecated 6.3 Use `TemplateListenerBuilder` instead.
 *
 * @mixin       TemplateListener
 * @extends DatabaseObjectEditor<TemplateListener>
 * @implements IEditableCachedObject<TemplateListener>
 */
class TemplateListenerEditor extends DatabaseObjectEditor implements IEditableCachedObject
{
    /**
     * @inheritDoc
     */
    protected static $baseClass = TemplateListener::class;

    /**
     * @since   5.2
     */
    #[\Override]
    public static function resetCache()
    {
        TemplateListenerCodeCacheBuilder::getInstance()->reset();

        // delete compiled templates
        LanguageFactory::getInstance()->deleteLanguageCache();
    }
}
