<?php

namespace wcf\data\bbcode\media\provider;

use wcf\data\DatabaseObjectBuilder;
use wcf\system\WCF;
use wcf\util\StringUtil;

/**
 * Builder for creating, updating and deleting BBCode media providers.
 *
 * Media providers created without a name, i.e. in the ACP, are named
 * `com.woltlab.wcf.generic<providerID>`.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends DatabaseObjectBuilder<BBCodeMediaProvider>
 */
final class BBCodeMediaProviderBuilder extends DatabaseObjectBuilder
{
    private bool $generateName = false;

    public function setPackageID(int $packageID): static
    {
        $this->properties['packageID'] = $packageID;

        return $this;
    }

    public function setName(string $name): static
    {
        $this->properties['name'] = $name;

        return $this;
    }

    public function setTitle(string $title): static
    {
        $this->properties['title'] = $title;

        return $this;
    }

    /**
     * @param string $regex newline-separated list of regular expressions
     */
    public function setRegex(string $regex): static
    {
        $this->properties['regex'] = $regex;

        return $this;
    }

    /**
     * Sets the HTML used to render the media, it is ignored if a class name is set.
     */
    public function setHtml(string $html): static
    {
        $this->properties['html'] = $html;

        return $this;
    }

    /**
     * @param string $className name of a class implementing `IBBCodeMediaProvider` or an empty string
     */
    public function setClassName(string $className): static
    {
        $this->properties['className'] = $className;

        return $this;
    }

    public function setIsDisabled(bool $isDisabled): static
    {
        $this->properties['isDisabled'] = $isDisabled ? 1 : 0;

        return $this;
    }

    #[\Override]
    protected function getRequiredProperties(): array
    {
        return ['packageID', 'title', 'regex', 'html'];
    }

    #[\Override]
    protected function afterValidateCreate(): void
    {
        if (!isset($this->properties['name'])) {
            // The final name requires the provider's id, see `afterCreate()`. A
            // unique placeholder avoids collisions on the unique key
            // `(name, packageID)` between concurrent creations.
            $this->properties['name'] = 'com.woltlab.wcf.generic.' . StringUtil::getRandomID();
            $this->generateName = true;
        }
    }

    #[\Override]
    protected function afterCreate(): void
    {
        if ($this->generateName) {
            $sql = "UPDATE  wcf1_bbcode_media_provider
                    SET     name = ?
                    WHERE   providerID = ?";
            $statement = WCF::getDB()->prepare($sql);
            $statement->execute([
                'com.woltlab.wcf.generic' . $this->getObject()->providerID,
                $this->getObject()->providerID,
            ]);
        }
    }
}
