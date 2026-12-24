<?php

namespace wcf\data\template;

use wcf\data\DatabaseObjectBuilder;
use wcf\data\template\group\TemplateGroup;
use wcf\util\FileUtil;

/**
 * Builder for creating and updating customized templates including their files.
 *
 * Default templates are managed by the package system and are rejected.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends DatabaseObjectBuilder<Template>
 */
final class TemplateBuilder extends DatabaseObjectBuilder
{
    public private(set) string $source;

    public function setPackageID(int $packageID): static
    {
        $this->properties['packageID'] = $packageID;

        return $this;
    }

    /**
     * @param string $application abbreviation of the application, for example `wcf`
     */
    public function setApplication(string $application): static
    {
        $this->properties['application'] = $application;

        return $this;
    }

    public function setTemplateName(string $templateName): static
    {
        if (!Template::isValidName($templateName)) {
            throw new \InvalidArgumentException("Invalid template name '{$templateName}'.");
        }

        $this->assertIsCustomized();

        $this->properties['templateName'] = $templateName;

        return $this;
    }

    public function setTemplateGroup(TemplateGroup $templateGroup): static
    {
        // The file is moved after the row has been updated, which is too late
        // to reject the template group.
        if (!TemplateGroup::isCustomFolder($templateGroup->templateGroupFolderName ?? '')) {
            throw new \InvalidArgumentException(
                "The template group '{$templateGroup->templateGroupID}' has no folder for customized templates."
            );
        }

        $this->assertIsCustomized();

        $this->properties['templateGroupID'] = $templateGroup->templateGroupID;

        return $this;
    }

    public function setLastModificationTime(int $lastModificationTime): static
    {
        $this->properties['lastModificationTime'] = $lastModificationTime;

        return $this;
    }

    /**
     * Sets the source that is written to the file of the template. Omit it if
     * the file is already in place.
     */
    public function setSource(string $source): static
    {
        $this->assertIsCustomized();

        $this->source = $source;
        $this->setLastModificationTime(\TIME_NOW);

        return $this;
    }

    #[\Override]
    protected function getRequiredProperties(): array
    {
        return ['packageID', 'application', 'templateName', 'templateGroupID'];
    }

    private function assertIsCustomized(): void
    {
        if ($this->isUpdate()) {
            $this->getExistingObject()->getCustomizedPath();
        }
    }

    #[\Override]
    protected function afterValidateCreate(): void
    {
        // Fails before the template is created if the file must not be written.
        new Template(null, $this->properties)->getCustomizedPath();
    }

    #[\Override]
    protected function afterCreate(): void
    {
        $this->saveSource();
    }

    #[\Override]
    protected function afterUpdate(): void
    {
        $this->moveFile();
        $this->saveSource();
    }

    /**
     * Moves the file to the path that matches the new name and template group.
     */
    private function moveFile(): void
    {
        if (
            !\array_key_exists('templateName', $this->properties)
            && !\array_key_exists('templateGroupID', $this->properties)
        ) {
            return;
        }

        $oldPath = $this->getExistingObject()->getCustomizedPath();
        $newPath = $this->getObject()->getCustomizedPath();
        if ($oldPath === $newPath || !\file_exists($oldPath)) {
            return;
        }

        // The template engine uses every file that exists in the folder of a
        // template group, the old file must not be left behind.
        FileUtil::makePath(\dirname($newPath));
        \rename($oldPath, $newPath);
    }

    private function saveSource(): void
    {
        if (!isset($this->source)) {
            return;
        }

        $path = $this->getObject()->getCustomizedPath();

        FileUtil::makePath(\dirname($path));
        \file_put_contents($path, $this->source);
        FileUtil::makeWritable($path);
    }
}
