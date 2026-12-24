<?php

namespace wcf\data\page;

use wcf\data\application\Application;
use wcf\data\DatabaseObject;
use wcf\data\ILinkableObject;
use wcf\data\ITitledObject;
use wcf\data\package\PackageCache;
use wcf\data\page\content\PageContent;
use wcf\data\TDatabaseObjectOptions;
use wcf\data\TDatabaseObjectPermissions;
use wcf\data\user\User;
use wcf\system\acl\simple\SimpleAclResolver;
use wcf\system\application\ApplicationHandler;
use wcf\system\cache\builder\RoutingCacheBuilder;
use wcf\system\cache\eager\ApplicationCache;
use wcf\system\database\util\PreparedStatementConditionBuilder;
use wcf\system\exception\SystemException;
use wcf\system\language\LanguageFactory;
use wcf\system\page\handler\AbstractMenuPageHandler;
use wcf\system\request\ControllerMap;
use wcf\system\request\LinkHandler;
use wcf\system\WCF;
use wcf\util\FileUtil;

/**
 * Represents a page.
 *
 * @author  Marcel Werk
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @property-read   int     $pageID                     unique id of the page
 * @property-read   ?int    $parentPageID               id of the page's parent page or `null` if it has no parent page
 * @property-read   string  $identifier                 unique textual identifier of the page
 * @property-read   string  $name                       monolingual name of the page shown in the ACP
 * @property-read   string  $pageType                   type of the page, default types: `text`, `html`, `tpl` `system`
 * @property-read   0|1     $isDisabled                 is `1` if the page is disabled and thus cannot be accessed, otherwise `0`
 * @property-read   0|1     $isMultilingual             is `1` if the page is available in different languages, otherwise `0`
 * @property-read   0|1     $originIsSystem             is `1` if the page has been delivered by a package, otherwise `0` (i.e. the page has been created in the ACP)
 * @property-read   int     $packageID                  id of the package the which delivers the page or `1` if it has been created in the ACP
 * @property-read   ?int    $applicationPackageID       id of the package of the application the pages belongs to
 * @property-read   ?int    $overrideApplicationPackageID   id of the package of the application that the page virtually belongs to
 * @property-read   string  $controller                 name of the page controller class
 * @property-read   string  $handler                    name of the page handler class for `system` pages or empty
 * @property-read   string  $controllerCustomURL        custom url of the page
 * @property-read   0|1     $requireObjectID            is `1` if the page requires an object id parameter, otherwise `0`
 * @property-read   0|1     $hasFixedParent             is `1` if the page's parent page cannot be changed, otherwise `0`
 * @property-read   int     $lastUpdateTime             timestamp at which the page has been updated the last time
 * @property-read   string  $cssClassName               css class name(s) of the page
 * @property-read   0|1     $availableDuringOfflineMode is `1` if the page is available during offline mode, otherwise `0`
 * @property-read   0|1     $allowSpidersToIndex        is `1` if the page is accessible for search spiders, otherwise `0`
 * @property-read   0|1     $excludeFromLandingPage     is `1` if the page can never be set as landing page, otherwise `0`
 * @property-read   0|1     $enableShareButtons         is `1` if the page should display share buttons, otherwise `0`
 * @property-read   ?string $permissions                comma separated list of user group permissions of which the active user needs to have at least one to access the page
 * @property-read   ?string $options                    comma separated list of options of which at least one needs to be enabled for the page to be accessible
 * @property-read   0|1     $invertPermissions          is `1` if the permissions are inverted, otherwise `0`
 */
class Page extends DatabaseObject implements ILinkableObject, ITitledObject, \Stringable
{
    use TDatabaseObjectOptions;
    use TDatabaseObjectPermissions;

    /**
     * available page types
     * @var string[]
     */
    public static $availablePageTypes = ['text', 'html', 'tpl', 'system'];

    /**
     * @var ?\wcf\system\page\handler\IMenuPageHandler
     */
    protected $pageHandler;

    /**
     * box to page assignments
     * @var int[]|null
     */
    protected $boxIDs;

    /**
     * page content grouped by language id
     * @var PageContent[]|null
     */
    public $pageContents;

    /**
     * @var PageLanguage[]|null
     * @since 5.3
     */
    public $pageLanguages;

    /**
     * Returns true if the active user can delete this page.
     *
     * @return  bool
     */
    public function canDelete()
    {
        if (WCF::getSession()->hasPermission('admin.content.cms.canManagePage') && $this->originIsSystem === 0) {
            return true;
        }

        return false;
    }

    /**
     * Returns true if the active user can disable this page.
     *
     * @return  bool
     */
    public function canDisable()
    {
        if (WCF::getSession()->hasPermission('admin.content.cms.canManagePage') && ($this->originIsSystem === 0 || $this->pageType !== 'system')) {
            return true;
        }

        return false;
    }

    /**
     * Returns the page's content.
     *
     * @return  PageContent[]
     */
    public function getPageContents()
    {
        if ($this->pageContents === null) {
            $this->pageContents = [];

            $sql = "SELECT  *
                    FROM    wcf1_page_content
                    WHERE   pageID = ?";
            $statement = WCF::getDB()->prepare($sql);
            $statement->execute([$this->pageID]);
            while ($row = $statement->fetchArray()) {
                $this->pageContents[$row['languageID'] ?: 0] = new PageContent(null, $row);
            }
        }

        return $this->pageContents;
    }

    /**
     * Returns content for a single language, passing `null` for `$languageID` is undefined
     * for multilingual pages.
     *
     * @param int $languageID language id or `null` if there are no localized versions
     * @return  PageContent|null            page content data
     */
    public function getPageContentByLanguage(?int $languageID = null)
    {
        $conditions = new PreparedStatementConditionBuilder();
        $conditions->add("pageID = ?", [$this->pageID]);
        if ($this->isMultilingual !== 0) {
            $conditions->add("languageID = ?", [$languageID]);
        } else {
            $conditions->add("languageID IS NULL");
        }

        $sql = "SELECT  *
                FROM    wcf1_page_content
                " . $conditions;
        $statement = WCF::getDB()->prepare($sql, 1);
        $statement->execute($conditions->getParameters());
        $row = $statement->fetchSingleRow();
        if ($row !== false) {
            return new PageContent(null, $row);
        }

        return null;
    }

    #[\Override]
    public function getLink(): string
    {
        if ($this->controller !== '') {
            $controllerParts = \explode('\\', $this->controller);
            $controllerName = $controllerParts[\count($controllerParts) - 1];
            $controllerName = \preg_replace('/(page|action|form)$/i', '', $controllerName);

            $application = $controllerParts[0];
            if ($this->overrideApplicationPackageID !== null) {
                $application = ApplicationHandler::getInstance()->getApplicationByID($this->overrideApplicationPackageID)->getAbbreviation();
            }

            return LinkHandler::getInstance()->getLink($controllerName, [
                'application' => $application,
                'forceFrontend' => true,
            ]);
        } elseif ($this->applicationPackageID === null && $this->overrideApplicationPackageID === null) {
            // we cannot reliably generate a link for an orphaned page
            return '';
        }

        return LinkHandler::getInstance()->getCmsLink($this->pageID);
    }

    #[\Override]
    public function getTitle(): string
    {
        return PageCache::getInstance()->getPageTitle($this->pageID);
    }

    /**
     * Returns shortened link for acp page list.
     *
     * @return  string
     */
    public function getDisplayLink()
    {
        return \str_replace(WCF::getPath(), '', $this->getLink());
    }

    /**
     * Returns the application of this page.
     *
     * @return Application
     */
    public function getApplication()
    {
        return ApplicationHandler::getInstance()->getApplicationByID($this->overrideApplicationPackageID ?: $this->applicationPackageID);
    }

    /**
     * Returns the associated page handler or null.
     *
     * @return  \wcf\system\page\handler\IMenuPageHandler|null
     */
    public function getHandler()
    {
        if ($this->pageHandler === null && $this->handler !== '') {
            $this->pageHandler = new $this->handler();
            if ($this->pageHandler instanceof AbstractMenuPageHandler) {
                $this->pageHandler->setPage($this);
            }
        }

        return $this->pageHandler;
    }

    /**
     * Returns false if this page should be hidden from menus, but does not control the accessibility
     * of the page itself.
     *
     * @return  bool        false if the page should be hidden from menus
     */
    public function isVisible()
    {
        if ($this->isDisabled !== 0) {
            return false;
        }
        if (!$this->validateOptions()) {
            return false;
        }
        if (!$this->validatePermissions()) {
            return false;
        }

        return true;
    }

    /**
     * Returns true if this page is accessible by current user.
     *
     * @return  bool
     */
    public function isAccessible(?User $user = null)
    {
        $canAccess = SimpleAclResolver::getInstance()->canAccess('com.woltlab.wcf.page', $this->pageID, $user);

        if ($this->invertPermissions !== 0) {
            $canAccess = !$canAccess;
        }

        return $canAccess;
    }

    /**
     * @return void
     * @deprecated 6.0 The landing page is a property of the 'wcf' app.
     */
    public function setAsLandingPage()
    {
        if ($this->requireObjectID !== 0) {
            throw new SystemException('Pages requiring an object id cannot be set as landing page.');
        }

        WCF::getDB()->beginTransaction();
        $sql = "UPDATE  wcf1_application
                SET     landingPageID = ?
                WHERE   packageID = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([
            $this->pageID,
            1,
        ]);
        WCF::getDB()->commitTransaction();

        // reset caches to reflect new landing page
        new ApplicationCache()->rebuild();
        RoutingCacheBuilder::getInstance()->reset();
    }

    /**
     * Returns the page's internal name.
     */
    #[\Override]
    public function __toString(): string
    {
        return $this->name;
    }

    /**
     * Returns box to page assignments.
     *
     * @return  int[]
     */
    public function getBoxIDs()
    {
        if ($this->boxIDs === null) {
            $sql = "SELECT  boxID
                    FROM    wcf1_box_to_page
                    WHERE   pageID = ?";
            $statement = WCF::getDB()->prepare($sql);
            $statement->execute([$this->pageID]);
            $this->boxIDs = $statement->fetchAll(\PDO::FETCH_COLUMN);
        }

        return $this->boxIDs;
    }

    /**
     * Returns the parsed template.
     *
     * @param PageContent $pageContent page content
     * @return      string          parsed template
     */
    public function getParsedTemplate(PageContent $pageContent)
    {
        return $pageContent->getParsedTemplate($this->getTplName($pageContent->languageID));
    }

    /**
     * Returns the template name of this page.
     *
     * @return  string
     */
    public function getTplName(?int $languageID = null)
    {
        if ($this->pageType === 'tpl') {
            if ($this->isMultilingual !== 0) {
                return '__cms_page_' . $this->pageID . '_' . $languageID;
            }

            return '__cms_page_' . $this->pageID;
        }

        return '';
    }

    /**
     * Returns the languages of this page.
     *
     * @return PageLanguage[]
     */
    public function getPageLanguages()
    {
        if ($this->pageLanguages === null) {
            $this->pageLanguages = [];
            if ($this->isMultilingual !== 0) {
                $sql = "SELECT  languageID
                        FROM    wcf1_page_content
                        WHERE   pageID = ?";
                $statement = WCF::getDB()->prepare($sql);
                $statement->execute([$this->pageID]);
                while ($languageID = $statement->fetchColumn()) {
                    if (LanguageFactory::getInstance()->getLanguage($languageID) !== null) {
                        $this->pageLanguages[] = new PageLanguage($this->pageID, $languageID);
                    }
                }
            }
        }

        return $this->pageLanguages;
    }

    /**
     * Returns true if the share buttons are enabled and this is not a system-type page.
     *
     * @return      bool
     * @since       5.2
     */
    public function showShareButtons()
    {
        return $this->enableShareButtons !== 0 && $this->pageType !== 'system';
    }

    /**
     * Returns the page with the given identifier.
     *
     * @return ?Page
     */
    public static function getPageByIdentifier(string $identifier)
    {
        $sql = "SELECT  *
                FROM    wcf1_page
                WHERE   identifier = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$identifier]);

        return $statement->fetchObject(self::class);
    }

    /**
     * Returns the page with the given name.
     *
     * @return ?Page
     */
    public static function getPageByName(string $name)
    {
        $sql = "SELECT  *
                FROM    wcf1_page
                WHERE   name = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$name]);

        return $statement->fetchObject(self::class);
    }

    /**
     * Returns true if the given custom url is unique, ignoring the custom urls of
     * the page with the id `$excludedPageID`.
     *
     * @since 6.3
     */
    public static function isUniqueCustomUrl(string $customURL, int $packageID = 1, int $excludedPageID = 0): bool
    {
        // check controller
        $package = PackageCache::getInstance()->getPackage($packageID);
        $packageDir = FileUtil::addTrailingSlash(FileUtil::getRealPath(\WCF_DIR . $package->packageDir));

        $files = \array_merge(
            \glob($packageDir . 'lib/action/*.php'),
            \glob($packageDir . 'lib/form/*.php'),
            \glob($packageDir . 'lib/page/*.php')
        );
        foreach ($files as $file) {
            $filename = \preg_replace('/(Action|Page|Form)(\.class)?\.php$/', '', \basename($file));
            if ($customURL === ControllerMap::transformController($filename)) {
                return false;
            }
        }

        // check custom controller urls
        $sql = "SELECT  COUNT(*) AS count
                FROM    wcf1_page
                WHERE   controllerCustomURL = ?
                    AND applicationPackageID = ?
                    AND pageID <> ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$customURL, $packageID, $excludedPageID]);
        if ($statement->fetchSingleColumn() > 0) {
            return false;
        }

        // check custom urls
        $sql = "SELECT  COUNT(*) AS count
                FROM    wcf1_page_content
                WHERE   customURL = ?
                    AND pageID IN (
                        SELECT  pageID
                        FROM    wcf1_page
                        WHERE   applicationPackageID = ?
                            AND pageID <> ?
                    )";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$customURL, $packageID, $excludedPageID]);
        if ($statement->fetchSingleColumn() > 0) {
            return false;
        }

        return true;
    }
}
