<?php

namespace wcf\data\bbcode;

use wcf\data\bbcode\attribute\BBCodeAttribute;
use wcf\data\CollectionDatabaseObject;
use wcf\data\IDatabaseObjectProcessor;
use wcf\system\bbcode\IBBCode;
use wcf\system\exception\ClassNotFoundException;
use wcf\system\exception\ImplementationException;
use wcf\system\l10n\L10nDefinition;
use wcf\system\l10n\L10nStorage;
use wcf\system\request\IRouteController;
use wcf\system\SingletonFactory;
use wcf\system\WCF;

/**
 * Represents a bbcode.
 *
 * The localized button label is stored in the `wcf1_bbcode_l10n` table.
 *
 * @author  Alexander Ebert
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @property-read   int     $bbcodeID       unique id of the bbcode
 * @property-read   string  $bbcodeTag      tag of the bbcode
 * @property-read   int     $packageID      id of the package which delivers the bbcode or `1` if it has been created in the acp
 * @property-read   string  $htmlOpen       html code of the opening tag (without the less-than sign and greater-than sign) or empty if no such html code exists
 * @property-read   string  $htmlClose      html code of the closing tag (without the less-than sign and greater-than sign) or empty if no such html code exists
 * @property-read   string  $className      name of the PHP class implementing `wcf\system\bbcode\IBBCode` or empty if no such class exists
 * @property-read   0|1     $isBlockElement is `1` if the bbcode represents a block element and thus can contain multiple lines, otherwise `0`
 * @property-read   string  $wysiwygIcon    css class name used as icon for the bbcode in the editor toolbar
 * @property-read   0|1     $isSourceCode   is `1` if the bbcode's content is treated as source code, otherwise `0`
 * @property-read   0|1     $showButton     is `1` if a button for the bbcode will be shown in the editor toolbar, otherwise `0`
 * @property-read   0|1     $originIsSystem is `1` if the bbcode has been delivered by a package, otherwise `0` (if the bbcode has been created by an admin in the acp)
 * @property-read   ?string $l10nIdentifier name of the language variable the localized button label is derived from, `null` if the label is not linked to a language variable
 *
 * @extends CollectionDatabaseObject<BBCodeCollection>
 *
 * @phpstan-import-type L10nValue from L10nStorage
 */
class BBCode extends CollectionDatabaseObject implements IRouteController
{
    /**
     * list of attributes
     * @var list<BBCodeAttribute>|null
     */
    protected $attributes;

    /**
     * @inheritDoc
     */
    protected static $databaseTableName = 'bbcode';

    /**
     * @inheritDoc
     */
    protected static $databaseTableIndexName = 'bbcodeID';

    private ?IBBCode $processor = null;

    /**
     * Returns the attributes of this bbcode.
     *
     * @return list<BBCodeAttribute>
     */
    public function getAttributes()
    {
        if ($this->attributes === null) {
            $this->attributes = BBCodeCache::getInstance()->getBBCodeAttributes($this->bbcodeTag);
        }

        return $this->attributes;
    }

    /**
     * Sets the attributes of this bbcode.
     *
     * @param list<BBCodeAttribute> $attributes list of attributes
     * @return void
     */
    public function setAttributes(array $attributes)
    {
        $this->attributes = $attributes;
    }

    #[\Override]
    public function getTitle(): string
    {
        return $this->bbcodeTag;
    }

    /**
     * Returns the button label in the active user's language.
     *
     * The labels are deliberately not part of `BBCodeCacheBuilder`, because the
     * bbcodes are already read during the bootstrap to merge the permissions,
     * including requests during the update to 6.3 that precede the creation of
     * `wcf1_bbcode_l10n`.
     *
     * @return string
     * @since 5.2
     */
    public function getButtonLabel()
    {
        return $this->getCollection()->getResolvedL10nValue($this, 'buttonLabel');
    }

    /**
     * Returns the localized values of the given column as a
     * `languageID => value` map (see `L10nStorage`).
     *
     * @return L10nValue
     * @since 6.3
     */
    public function getL10nValues(string $columnName): array
    {
        if ($columnName !== 'buttonLabel') {
            throw new \InvalidArgumentException("Invalid column name given.");
        }

        return $this->getCollection()->getL10nValues($this, $columnName);
    }

    /**
     * Returns the processor of this bbcode or `null` if it has none.
     */
    public function getProcessor(): ?IBBCode
    {
        if ($this->processor === null && $this->className !== '') {
            if (!\class_exists($this->className)) {
                throw new ClassNotFoundException($this->className);
            }
            if (!\is_subclass_of($this->className, IBBCode::class)) {
                throw new ImplementationException($this->className, IBBCode::class);
            }

            if (\is_subclass_of($this->className, SingletonFactory::class)) {
                $this->processor = $this->className::getInstance();
            } else {
                if (!\is_subclass_of($this->className, IDatabaseObjectProcessor::class)) {
                    throw new ImplementationException($this->className, IDatabaseObjectProcessor::class);
                }

                $this->processor = new $this->className($this);
            }
        }

        return $this->processor;
    }

    /**
     * Returns BBCode object with the given tag.
     *
     * @return BBCode
     */
    public static function getBBCodeByTag(string $tag)
    {
        $sql = "SELECT  *
                FROM    wcf1_bbcode
                WHERE   bbcodeTag = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$tag]);
        $row = $statement->fetchArray();
        if ($row === false) {
            $row = [];
        }

        return new self(null, $row);
    }

    /**
     * Returns true if the given BBCode tag is allowed by the given list of
     * BBCode tags. If the relevant BBCode should be globally disabled or non-
     * existent, false is returned.
     *
     * @param string[] $allowedBBCodeTags
     * @return bool
     */
    public static function isAllowedBBCode(string $bbcodeTag, array $allowedBBCodeTags)
    {
        // check if bbcode is unknown or disabled
        if (BBCodeCache::getInstance()->getBBCodeByTag($bbcodeTag) === null) {
            return false;
        }

        // all BBCodes are allowed
        if (\in_array('all', $allowedBBCodeTags, true)) {
            return true;
        }

        // no BBCode are allowed
        if (\in_array('none', $allowedBBCodeTags, true)) {
            return false;
        }

        return \in_array($bbcodeTag, $allowedBBCodeTags, true);
    }

    /**
     * Returns true if this BBCode can be deleted.
     *
     * @return bool
     */
    public function canDelete()
    {
        if ($this->originIsSystem !== 0) {
            return false;
        }

        return true;
    }

    /**
     * Returns the FontAwesome icon string or the URL to the image.
     *
     * @since 6.0
     */
    public function getIcon(): string
    {
        if ($this->wysiwygIcon === '') {
            return '';
        }

        if (\str_contains($this->wysiwygIcon, ';')) {
            return $this->wysiwygIcon;
        }

        return \sprintf(
            '%sicon/%s',
            WCF::getPath(),
            $this->wysiwygIcon
        );
    }

    /**
     * @since 6.3
     */
    public static function getL10nDefinition(): L10nDefinition
    {
        return new L10nDefinition(
            'wcf1_bbcode',
            'wcf1_bbcode_l10n',
            'bbcodeID',
            ['buttonLabel'],
            'l10nIdentifier',
            ['buttonLabel' => ''],
            ['buttonLabel' => 255],
        );
    }
}
