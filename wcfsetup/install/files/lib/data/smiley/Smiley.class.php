<?php

namespace wcf\data\smiley;

use wcf\data\CollectionDatabaseObject;
use wcf\data\ITitledObject;
use wcf\system\l10n\L10nDefinition;
use wcf\system\l10n\L10nStorage;
use wcf\system\WCF;
use wcf\util\StringUtil;

/**
 * Represents a smiley.
 *
 * The localized title is stored in the `wcf1_smiley_l10n` table.
 *
 * @author  Alexander Ebert
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @property-read   int     $smileyID       unique id of the smiley
 * @property-read   int     $packageID      id of the package which delivers the smiley
 * @property-read   ?int    $categoryID     id of the category the smiley belongs to or `null` if it belongs to the default category
 * @property-read   string  $smileyPath     path to the smiley file relative to wcf's default path
 * @property-read   string  $smileyPath2x   path to the smiley file relative to wcf's default path (2x version)
 * @property-read   string  $smileyCode     code used for displaying the smiley
 * @property-read   string  $aliases        alternative codes used for displaying the smiley
 * @property-read   int     $showOrder      position of the smiley in relation to the other smileys in the same category
 * @property-read   string  $emoji          unicode emoji that replaces this smiley when content is reprocessed
 * @property-read   ?string $l10nIdentifier name of the language variable the localized title is derived from, `null` if the title is not linked to a language variable
 *
 * @extends CollectionDatabaseObject<SmileyCollection>
 *
 * @phpstan-import-type L10nValue from L10nStorage
 */
class Smiley extends CollectionDatabaseObject implements ITitledObject
{
    /**
     * @var ?int
     */
    protected $height;

    /**
     * @var ?int
     */
    protected $width;

    /**
     * @var string[]|null
     */
    public $smileyCodes;

    /**
     * @since   5.2
     */
    #[\Override]
    public function getTitle(): string
    {
        return $this->getCollection()->getResolvedL10nValue($this, 'smileyTitle');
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
        if ($columnName !== 'smileyTitle') {
            throw new \InvalidArgumentException("Invalid column name given.");
        }

        return $this->getCollection()->getL10nValues($this, $columnName);
    }

    /**
     * Returns the url to this smiley.
     *
     * @return  string
     */
    public function getURL()
    {
        return WCF::getPath() . $this->smileyPath;
    }

    /**
     * Returns the url to the 2x version of the smiley.
     *
     * @return  string
     */
    public function getURL2x()
    {
        return ($this->smileyPath2x !== '') ? WCF::getPath() . $this->smileyPath2x : '';
    }

    /**
     * Returns all aliases for this smiley.
     *
     * @return  string[]
     */
    public function getAliases()
    {
        if ($this->aliases === '') {
            return [];
        }

        return \explode("\n", StringUtil::unifyNewlines($this->aliases));
    }

    /**
     * Returns the dimensions of the smiley.
     *
     * @since   5.4
     * @return  int[]
     */
    public function getDimensions()
    {
        if ($this->height === null) {
            $this->height = $this->width = 0;

            $file = \WCF_DIR . $this->smileyPath;
            if (\file_exists($file) && \preg_match('~\.(gif|jpe?g|png|webp)$~', $file)) {
                $data = \getimagesize($file);
                if ($data !== false) {
                    // The first two indices of `getimagesize()` represent the image dimensions.
                    [$this->width, $this->height] = $data;
                }
            }
        }

        return [
            'width' => $this->width,
            'height' => $this->height,
        ];
    }

    /**
     * Returns the height of the smiley.
     *
     * @return  int
     */
    public function getHeight()
    {
        return $this->getDimensions()['height'];
    }

    /**
     * Returns the width of the smiley.
     *
     * @since   5.4
     * @return  int
     */
    public function getWidth()
    {
        return $this->getDimensions()['width'];
    }

    /**
     * Returns the html code to render the smiley.
     *
     * @param string $class (additional) class(es) of the smiley element
     * @return  string
     */
    public function getHtml(string $class = '')
    {
        $srcset = ($this->smileyPath2x !== '') ? ' srcset="' . StringUtil::encodeHTML($this->getURL2x()) . ' 2x"' : '';
        $height = ($this->getHeight() !== 0) ? ' height="' . $this->getHeight() . '"' : '';
        $width = ($this->getWidth() !== 0) ? ' width="' . $this->getWidth() . '"' : '';

        return \sprintf(
            '<img src="%s" alt="%s" title="%s" class="%s" %s %s %s loading="lazy" translate="no">',
            StringUtil::encodeHTML($this->getURL()),
            StringUtil::encodeHTML($this->smileyCode),
            StringUtil::encodeHTML($this->getTitle()),
            'smiley' . ($class !== '' ? " {$class}" : ''),
            $srcset,
            $height,
            $width,
        );
    }

    /**
     * @since 6.3
     */
    public static function getL10nDefinition(): L10nDefinition
    {
        return new L10nDefinition(
            'wcf1_smiley',
            'wcf1_smiley_l10n',
            'smileyID',
            ['smileyTitle'],
            'l10nIdentifier',
            ['smileyTitle' => ''],
            ['smileyTitle' => 255],
        );
    }
}
