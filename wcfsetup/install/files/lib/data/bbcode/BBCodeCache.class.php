<?php

namespace wcf\data\bbcode;

use wcf\data\bbcode\attribute\BBCodeAttribute;
use wcf\system\cache\eager\BBCodeRowCache;
use wcf\system\SingletonFactory;

/**
 * Manages the bbcode cache.
 *
 * @author  Marcel Werk
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
class BBCodeCache extends SingletonFactory
{
    /**
     * cached bbcodes
     * @var array<string, BBCode>
     */
    protected $cachedBBCodes = [];

    /**
     * database rows of the attributes by bbcode tag
     * @var array<string, array<int, array<string, mixed>>>
     */
    private array $attributeRows = [];

    /**
     * attributes created so far
     * @var array<string, array<int, BBCodeAttribute>>
     */
    private array $attributes = [];

    #[\Override]
    protected function init()
    {
        $cache = new BBCodeRowCache()->getCache();
        $this->attributeRows = $cache['attributes'];

        if ($cache['bbcodes'] === []) {
            return;
        }

        $this->cachedBBCodes = \array_map(static fn(array $row) => new BBCode(null, $row), $cache['bbcodes']);

        // The shared collection loads the button labels of all bbcodes at once.
        $collection = new BBCodeCollection(\array_values($this->cachedBBCodes));
        foreach ($this->cachedBBCodes as $bbcode) {
            $bbcode->setCollection($collection);
        }
    }

    /**
     * Returns all bbcodes.
     *
     * @return array<string, BBCode>
     */
    public function getBBCodes()
    {
        return $this->cachedBBCodes;
    }

    /**
     * Returns the BBCode with the given tag or `null` if no such BBCode exists.
     *
     * @return ?BBCode
     */
    public function getBBCodeByTag(string $tag)
    {
        return $this->cachedBBCodes[$tag] ?? null;
    }

    /**
     * Returns all attributes of a bbcode.
     *
     * @return list<BBCodeAttribute>
     */
    public function getBBCodeAttributes(string $tag)
    {
        return $this->attributes[$tag] ??= \array_map(
            static fn(array $row) => new BBCodeAttribute(null, $row),
            $this->attributeRows[$tag] ?? []
        );
    }
}
