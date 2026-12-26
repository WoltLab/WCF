<?php

namespace wcf\data\bbcode;

use wcf\data\bbcode\attribute\BBCodeAttributeBuilder;
use wcf\data\DatabaseObjectBuilder;
use wcf\system\l10n\L10nStorage;
use wcf\system\WCF;

/**
 * Builder for creating, updating and deleting bbcodes.
 *
 * The localized button label is stored in the `wcf1_bbcode_l10n` table (see
 * `L10nStorage`). `l10nIdentifier` links a bbcode delivered by a package to
 * the language variable of its button label; it is `NULL` for all other
 * bbcodes.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends DatabaseObjectBuilder<BBCode>
 *
 * @phpstan-import-type L10nValue from L10nStorage
 * @phpstan-type AttributeData array{
 *  attributeHtml: string,
 *  validationPattern: string,
 *  required: bool,
 *  useText: bool,
 * }
 */
final class BBCodeBuilder extends DatabaseObjectBuilder
{
    /**
     * @var L10nValue
     */
    private array $buttonLabel;

    /**
     * @var array<int, AttributeData>
     */
    private array $attributes;

    /**
     * @param L10nValue $buttonLabel
     */
    public function setButtonLabel(array $buttonLabel): static
    {
        $this->buttonLabel = $buttonLabel;

        return $this;
    }

    /**
     * Replaces all attributes of the bbcode.
     *
     * @param array<int, AttributeData> $attributes attributes indexed by their number
     */
    public function setAttributes(array $attributes): static
    {
        $this->attributes = $attributes;

        return $this;
    }

    public function setBbcodeTag(string $bbcodeTag): static
    {
        $this->properties['bbcodeTag'] = $bbcodeTag;

        return $this;
    }

    public function setPackageID(int $packageID): static
    {
        $this->properties['packageID'] = $packageID;

        return $this;
    }

    /**
     * @param string $htmlOpen opening tag without the angle brackets, empty if there is none
     */
    public function setHtmlOpen(string $htmlOpen): static
    {
        $this->properties['htmlOpen'] = $htmlOpen;

        return $this;
    }

    /**
     * @param string $htmlClose closing tag without the angle brackets, empty if there is none
     */
    public function setHtmlClose(string $htmlClose): static
    {
        $this->properties['htmlClose'] = $htmlClose;

        return $this;
    }

    /**
     * @param string $className name of a class implementing `IBBCode`, empty if there is none
     */
    public function setClassName(string $className): static
    {
        $this->properties['className'] = $className;

        return $this;
    }

    /**
     * @param string $wysiwygIcon serialized `FontAwesomeIcon` or a path relative to `icon/`
     */
    public function setWysiwygIcon(string $wysiwygIcon): static
    {
        $this->properties['wysiwygIcon'] = $wysiwygIcon;

        return $this;
    }

    public function setL10nIdentifier(?string $l10nIdentifier): static
    {
        $this->properties['l10nIdentifier'] = $l10nIdentifier;

        return $this;
    }

    public function setIsBlockElement(bool $isBlockElement): static
    {
        $this->properties['isBlockElement'] = (int)$isBlockElement;

        return $this;
    }

    public function setIsSourceCode(bool $isSourceCode): static
    {
        $this->properties['isSourceCode'] = (int)$isSourceCode;

        return $this;
    }

    public function setShowButton(bool $showButton): static
    {
        $this->properties['showButton'] = (int)$showButton;

        return $this;
    }

    public function setOriginIsSystem(bool $originIsSystem): static
    {
        $this->properties['originIsSystem'] = (int)$originIsSystem;

        return $this;
    }

    #[\Override]
    protected function getRequiredProperties(): array
    {
        return ['bbcodeTag', 'packageID'];
    }

    #[\Override]
    protected function afterCreate(): void
    {
        $this->saveL10nValues();
        $this->saveAttributes();
    }

    #[\Override]
    protected function afterUpdate(): void
    {
        $this->saveL10nValues();
        $this->saveAttributes();
    }

    private function saveL10nValues(): void
    {
        if (!isset($this->buttonLabel)) {
            return;
        }

        new L10nStorage(BBCode::getL10nDefinition())->setValues(
            $this->getObject()->bbcodeID,
            [
                'buttonLabel' => $this->buttonLabel,
            ]
        );
    }

    private function saveAttributes(): void
    {
        if (!isset($this->attributes)) {
            return;
        }

        if ($this->isUpdate()) {
            $sql = "DELETE FROM wcf1_bbcode_attribute
                    WHERE       bbcodeID = ?";
            $statement = WCF::getDB()->prepare($sql);
            $statement->execute([$this->getObject()->bbcodeID]);
        }

        foreach ($this->attributes as $attributeNo => $attribute) {
            BBCodeAttributeBuilder::forCreate()
                ->setBBCode($this->getObject())
                ->setAttributeNo($attributeNo)
                ->setAttributeHtml($attribute['attributeHtml'])
                ->setValidationPattern($attribute['validationPattern'])
                ->setRequired($attribute['required'])
                ->setUseText($attribute['useText'])
                ->create();
        }
    }
}
