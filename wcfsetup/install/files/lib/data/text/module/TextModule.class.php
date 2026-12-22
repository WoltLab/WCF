<?php

namespace wcf\data\text\module;

use wcf\data\DatabaseObject;
use wcf\data\ITitledObject;
use wcf\data\language\Language;
use wcf\system\html\output\HtmlOutputProcessor;
use wcf\system\language\LanguageFactory;
use wcf\system\request\RequestHandler;
use wcf\system\WCF;

/**
 * Represents a text module, a reusable snippet that can be inserted into
 * messages.
 *
 * @author      Matthias Schmidt, Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @property-read   int     $textModuleID   unique id of the text module
 * @property-read   ?int    $languageID     id of the language the text module is written in or `null` if it applies to all languages
 * @property-read   ?int    $userID         id of the user who created the text module or `null` if the user does not exist anymore
 * @property-read   string  $username       name of the user who created the text module
 * @property-read   string  $title          title of the text module
 * @property-read   string  $message        HTML of the text module
 * @property-read   string  $visibility     visibility of the text module, one of `TextModule::VISIBILITIES`
 */
final class TextModule extends DatabaseObject implements ITitledObject
{
    /**
     * The text module is only visible to the user who created it.
     */
    public const VISIBILITY_PRIVATE = 'private';

    /**
     * The text module is visible to all users who can use shared text modules.
     */
    public const VISIBILITY_SHARED = 'shared';

    public const VISIBILITIES = [
        self::VISIBILITY_PRIVATE,
        self::VISIBILITY_SHARED,
    ];

    /**
     * Maximum number of private text modules per user.
     */
    public const MAX_PRIVATE_TEXT_MODULES = 1_000;

    /**
     * Maximum length of the text of a private text module, excluding markup.
     */
    public const MAX_PRIVATE_MESSAGE_LENGTH = 10_000;

    /**
     * @inheritDoc
     */
    protected static $databaseTableIndexName = 'textModuleID';

    #[\Override]
    public function getTitle(): string
    {
        return $this->title;
    }

    /**
     * Returns the language the text module is written in or `null` if it
     * applies to all languages.
     */
    public function getLanguage(): ?Language
    {
        if ($this->languageID === null) {
            return null;
        }

        return LanguageFactory::getInstance()->getLanguage($this->languageID);
    }

    /**
     * Returns the message as plain text.
     */
    public function getPlainTextMessage(): string
    {
        $processor = new HtmlOutputProcessor();
        $processor->setOutputType('text/plain');
        $processor->process($this->message, 'com.woltlab.wcf.textModule', $this->textModuleID);

        return $processor->getHtml();
    }

    /**
     * Returns true if the text module is only visible to the user who created it.
     */
    public function isPrivate(): bool
    {
        return $this->visibility === self::VISIBILITY_PRIVATE;
    }

    /**
     * Returns true if the active user may use, edit and delete this text module.
     */
    public function isAccessible(): bool
    {
        if (!self::canUse()) {
            return false;
        }

        if ($this->isPrivate()) {
            return $this->userID === WCF::getUser()->userID;
        }

        return self::canUseShared();
    }

    /**
     * Returns true if the active user may use text modules, regardless of
     * whether these are shared or private.
     */
    public static function canUse(): bool
    {
        if (\MODULE_TEXT_MODULE === 0) {
            return false;
        }

        if (RequestHandler::getInstance()->isACPRequest()) {
            return false;
        }

        return self::canUseShared() || self::canCreatePrivate();
    }

    /**
     * Returns true if the active user has the permission to use and manage the
     * shared text modules.
     */
    public static function canUseShared(): bool
    {
        return WCF::getSession()->hasPermission('mod.general.canUseTextModule');
    }

    /**
     * Returns true if the active user has the permission to create private text
     * modules.
     */
    public static function canCreatePrivate(): bool
    {
        return WCF::getSession()->hasPermission('user.message.canCreatePrivateTextModule');
    }
}
