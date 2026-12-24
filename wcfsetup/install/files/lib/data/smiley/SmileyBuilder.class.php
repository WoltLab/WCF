<?php

namespace wcf\data\smiley;

use wcf\data\DatabaseObjectBuilder;
use wcf\system\l10n\L10nStorage;
use wcf\system\WCF;
use wcf\util\FileUtil;

/**
 * Builder for creating and updating smilies.
 *
 * The localized title is stored in the `wcf1_smiley_l10n` table (see
 * `L10nStorage`). `l10nIdentifier` links a smiley delivered by a package to
 * its language variable; it is `NULL` for all other smilies.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends DatabaseObjectBuilder<Smiley>
 *
 * @phpstan-import-type L10nValue from L10nStorage
 */
final class SmileyBuilder extends DatabaseObjectBuilder
{
    /**
     * @var L10nValue
     */
    private array $smileyTitle;

    /**
     * @var ?array{fileLocation: string, fileExtension: string}
     */
    private ?array $imageFile = null;

    /**
     * @var ?array{fileLocation: string, fileExtension: string}
     */
    private ?array $imageFile2x = null;

    /**
     * @param L10nValue $smileyTitle
     */
    public function setSmileyTitle(array $smileyTitle): static
    {
        $this->smileyTitle = $smileyTitle;

        return $this;
    }

    public function setL10nIdentifier(?string $l10nIdentifier): static
    {
        $this->properties['l10nIdentifier'] = $l10nIdentifier;

        return $this;
    }

    public function setPackageID(int $packageID): static
    {
        $this->properties['packageID'] = $packageID;

        return $this;
    }

    /**
     * @param ?int $categoryID `null` for the default category
     */
    public function setCategoryID(?int $categoryID): static
    {
        $this->properties['categoryID'] = $categoryID;

        return $this;
    }

    public function setSmileyCode(string $smileyCode): static
    {
        $this->properties['smileyCode'] = $smileyCode;

        return $this;
    }

    /**
     * @param list<string> $aliases
     */
    public function setAliases(array $aliases): static
    {
        $this->properties['aliases'] = \implode("\n", $aliases);

        return $this;
    }

    public function setEmoji(string $emoji): static
    {
        $this->properties['emoji'] = $emoji;

        return $this;
    }

    public function setShowOrder(int $showOrder): static
    {
        $this->properties['showOrder'] = $showOrder;

        return $this;
    }

    /**
     * @param string $smileyPath path relative to `WCF_DIR`
     */
    public function setSmileyPath(string $smileyPath): static
    {
        $this->properties['smileyPath'] = $smileyPath;

        return $this;
    }

    /**
     * @param string $smileyPath2x path relative to `WCF_DIR`, empty if there is no 2x version
     */
    public function setSmileyPath2x(string $smileyPath2x): static
    {
        $this->properties['smileyPath2x'] = $smileyPath2x;

        return $this;
    }

    /**
     * Moves the given file into the smiley directory when the smiley is
     * persisted. Takes precedence over `setSmileyPath()`.
     */
    public function setImageFile(string $fileLocation, string $fileExtension): static
    {
        $this->imageFile = ['fileLocation' => $fileLocation, 'fileExtension' => $fileExtension];

        return $this;
    }

    /**
     * Moves the given file into the smiley directory when the smiley is
     * persisted. Takes precedence over `setSmileyPath2x()`.
     */
    public function setImageFile2x(string $fileLocation, string $fileExtension): static
    {
        $this->imageFile2x = ['fileLocation' => $fileLocation, 'fileExtension' => $fileExtension];

        return $this;
    }

    #[\Override]
    protected function getRequiredProperties(): array
    {
        return ['packageID', 'smileyCode', 'aliases'];
    }

    #[\Override]
    protected function afterValidateCreate(): void
    {
        // Smilies linked to a language variable receive their title through
        // `L10nLanguageItemSync`.
        if (!isset($this->smileyTitle) && ($this->properties['l10nIdentifier'] ?? null) === null) {
            throw new \BadMethodCallException("Missing value for 'smileyTitle'.");
        }
    }

    #[\Override]
    protected function afterCreate(): void
    {
        $this->saveL10nValues();
        $this->saveImageFiles();
    }

    #[\Override]
    protected function afterUpdate(): void
    {
        $this->saveL10nValues();
        $this->saveImageFiles();
    }

    private function saveL10nValues(): void
    {
        if (!isset($this->smileyTitle)) {
            return;
        }

        new L10nStorage(Smiley::getL10nDefinition())->setValues(
            $this->getObject()->smileyID,
            [
                'smileyTitle' => $this->smileyTitle,
            ]
        );
    }

    /**
     * The filenames contain the ID of the smiley, therefore the files can only
     * be moved once the smiley exists.
     */
    private function saveImageFiles(): void
    {
        if ($this->imageFile === null && $this->imageFile2x === null) {
            return;
        }

        $smileyID = $this->getObject()->smileyID;
        $smileyPath = $this->getObject()->smileyPath;
        $smileyPath2x = $this->getObject()->smileyPath2x;

        if ($this->imageFile !== null) {
            $smileyPath = $this->moveImageFile("smiley{$smileyID}", $this->imageFile);
        }
        if ($this->imageFile2x !== null) {
            $smileyPath2x = $this->moveImageFile("smiley{$smileyID}@2x", $this->imageFile2x);
        }

        $sql = "UPDATE  wcf1_smiley
                SET     smileyPath = ?,
                        smileyPath2x = ?
                WHERE   smileyID = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([
            $smileyPath,
            $smileyPath2x,
            $smileyID,
        ]);

        $this->object = new Smiley($smileyID);
    }

    /**
     * @param array{fileLocation: string, fileExtension: string} $imageFile
     * @return string path of the moved file relative to `WCF_DIR`
     */
    private function moveImageFile(string $basename, array $imageFile): string
    {
        $path = "images/smilies/{$basename}." . \mb_strtolower($imageFile['fileExtension']);

        \rename($imageFile['fileLocation'], \WCF_DIR . $path);
        FileUtil::makeWritable(\WCF_DIR . $path);

        return $path;
    }
}
