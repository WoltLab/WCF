<?php

namespace wcf\data\template;

use wcf\data\DatabaseObject;
use wcf\data\package\PackageCache;
use wcf\data\template\group\TemplateGroup;
use wcf\system\application\ApplicationHandler;
use wcf\system\WCF;

/**
 * Represents a template.
 *
 * @author  Alexander Ebert
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @property-read   int     $templateID             unique id of the template
 * @property-read   int     $packageID              id of the package which delivers the template
 * @property-read   string  $templateName           name of the template
 * @property-read   string  $application            abbreviation of the application to which the template belongs
 * @property-read   ?int    $templateGroupID        id of the template group to which the template belongs or `null` if the template belongs to no template group
 * @property-read   int     $lastModificationTime   timestamp at which the template has been edited the last time
 * @property-read   ?string $templateGroupFolderName   folder of the template group, `null` for default templates or if the template group has not been joined
 */
class Template extends DatabaseObject
{
    /**
     * list of system critical templates
     * @var string[]
     */
    protected static $systemCriticalTemplates = ['headIncludeJavaScript', 'shared_wysiwyg', 'wysiwygToolbar'];

    public function __construct(null|string|int $id, ?array $row = null, ?DatabaseObject $object = null)
    {
        if ($id !== null) {
            $sql = "SELECT      template.*, template_group.templateGroupFolderName,
                                package.package
                    FROM        wcf1_template template
                    LEFT JOIN   wcf1_template_group template_group
                    ON          template_group.templateGroupID = template.templateGroupID
                    LEFT JOIN   wcf1_package package
                    ON          package.packageID = template.packageID
                    WHERE       template.templateID = ?";
            $statement = WCF::getDB()->prepare($sql);
            $statement->execute([$id]);
            $row = $statement->fetchArray();

            if ($row === false) {
                $row = [];
            }
        }

        parent::__construct(null, $row, $id !== null ? null : $object);
    }

    /**
     * Returns the path to this template.
     *
     * @return  string
     */
    public function getPath()
    {
        return $this->getPackageDir() . '/templates/' . $this->getFolderName() . $this->templateName . '.tpl';
    }

    /**
     * Returns the path to the file of a customized template, must be used
     * whenever the file is written, moved or deleted. The files of default
     * templates are managed by the package system only.
     *
     * @throws  \BadMethodCallException if the path is not inside the folder of a template group
     * @since 6.3
     */
    public function getCustomizedPath(): string
    {
        if (
            $this->templateGroupID === null
            || !TemplateGroup::isCustomFolder($this->getFolderName())
            || !self::isValidName($this->templateName)
        ) {
            throw new \BadMethodCallException(
                "The template '{$this->templateName}' does not belong to the folder of a template group, its file must not be modified."
            );
        }

        return $this->getPath();
    }

    private function getFolderName(): string
    {
        if ($this->templateGroupID === null) {
            return '';
        }

        // Without the joined template group the path would silently point to
        // the default template.
        return $this->templateGroupFolderName
            ?? new TemplateGroup($this->templateGroupID)->templateGroupFolderName
            ?? '';
    }

    /**
     * @since 6.0
     */
    private function getPackageDir(): string
    {
        if ($this->application !== 'wcf') {
            $application = ApplicationHandler::getInstance()->getApplication($this->application);
        } else {
            $application = ApplicationHandler::getInstance()->getWCF();
        }

        return \realpath(\WCF_DIR . PackageCache::getInstance()->getPackage($application->packageID)->packageDir);
    }

    /**
     * Returns the source of this template.
     *
     * @return  string
     */
    public function getSource()
    {
        return @\file_get_contents($this->getPath());
    }

    /**
     * Returns false if the name could be used to leave the folder of the template.
     *
     * @since 6.3
     */
    public static function isValidName(string $templateName): bool
    {
        return $templateName !== ''
            && !\str_contains($templateName, '/')
            && !\str_contains($templateName, '\\');
    }

    /**
     * Returns true if current template is considered system critical and
     * may not be customized at any point.
     *
     * @return      bool
     */
    public function canCopy()
    {
        if (self::isSystemCritical($this->templateName)) {
            // system critical templates cannot be modified, because whatever the
            // gain of a customized version is, the damage potential is much higher
            return false;
        }

        return true;
    }

    /**
     * Returns true if current template is considered system critical and
     * may not be customized at any point. This includes every template whose
     * name starts with `system_`.
     *
     * @return      bool
     */
    public static function isSystemCritical(string $templateName)
    {
        return \str_starts_with($templateName, 'system_')
            || \in_array($templateName, self::$systemCriticalTemplates, true);
    }
}
