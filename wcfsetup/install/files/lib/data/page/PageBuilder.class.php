<?php

namespace wcf\data\page;

use wcf\data\box\BoxEditor;
use wcf\data\DatabaseObjectBuilder;
use wcf\data\page\content\PageContent;
use wcf\data\page\content\PageContentBuilder;
use wcf\system\acl\simple\SimpleAclHandler;
use wcf\system\cache\builder\MenuCacheBuilder;
use wcf\system\cache\builder\RoutingCacheBuilder;
use wcf\system\cache\eager\PageRowCache;
use wcf\system\WCF;

/**
 * Builder for creating, updating and deleting pages.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends DatabaseObjectBuilder<Page>
 *
 * @phpstan-type AclValues array{allowAll: bool, user: list<int>, group: list<int>}
 */
final class PageBuilder extends DatabaseObjectBuilder
{
    /**
     * @var array<int, PageContentBuilder>
     */
    public private(set) array $pageContentBuilders = [];

    /**
     * @var array<int, bool>
     */
    private array $boxAssignments;

    /**
     * @var AclValues
     */
    private array $aclValues;

    private bool $isGenericIdentifier = false;

    public function setIdentifier(string $identifier): static
    {
        $this->properties['identifier'] = $identifier;
        $this->isGenericIdentifier = false;

        return $this;
    }

    /**
     * Assigns the identifier `com.woltlab.wcf.generic<pageID>` once the id is
     * known (see `afterCreate()`).
     */
    public function setGenericIdentifier(): static
    {
        if ($this->isUpdate()) {
            throw new \BadMethodCallException('setGenericIdentifier() can only be used with forCreate().');
        }

        $this->properties['identifier'] = '';
        $this->isGenericIdentifier = true;

        return $this;
    }

    public function setName(string $name): static
    {
        $this->properties['name'] = $name;

        return $this;
    }

    public function setPageType(string $pageType): static
    {
        $this->properties['pageType'] = $pageType;

        return $this;
    }

    public function setParentPageID(?int $parentPageID): static
    {
        $this->properties['parentPageID'] = $parentPageID;

        return $this;
    }

    public function setPackageID(int $packageID): static
    {
        $this->properties['packageID'] = $packageID;

        return $this;
    }

    public function setApplicationPackageID(int $applicationPackageID): static
    {
        $this->properties['applicationPackageID'] = $applicationPackageID;

        return $this;
    }

    /**
     * Sets the app that is used instead of the app the page belongs to, or
     * removes the override when passing `null`.
     */
    public function setOverrideApplicationPackageID(?int $overrideApplicationPackageID): static
    {
        $this->properties['overrideApplicationPackageID'] = $overrideApplicationPackageID;

        return $this;
    }

    /**
     * @param string $controller name of the controller of a page of the type `system`
     */
    public function setController(string $controller): static
    {
        $this->properties['controller'] = $controller;

        return $this;
    }

    /**
     * @param string $handler name of a class implementing `IMenuPageHandler` or an empty string
     */
    public function setHandler(string $handler): static
    {
        $this->properties['handler'] = $handler;

        return $this;
    }

    /**
     * Sets the custom url of a page of the type `system`. The custom urls of
     * all other pages are part of the page contents.
     */
    public function setControllerCustomURL(string $controllerCustomURL): static
    {
        $this->properties['controllerCustomURL'] = $controllerCustomURL;

        return $this;
    }

    public function setCssClassName(string $cssClassName): static
    {
        $this->properties['cssClassName'] = $cssClassName;

        return $this;
    }

    public function setIsDisabled(bool $isDisabled): static
    {
        $this->properties['isDisabled'] = $isDisabled ? 1 : 0;

        return $this;
    }

    public function setIsMultilingual(bool $isMultilingual): static
    {
        $this->properties['isMultilingual'] = $isMultilingual ? 1 : 0;

        return $this;
    }

    public function setAvailableDuringOfflineMode(bool $availableDuringOfflineMode): static
    {
        $this->properties['availableDuringOfflineMode'] = $availableDuringOfflineMode ? 1 : 0;

        return $this;
    }

    public function setAllowSpidersToIndex(bool $allowSpidersToIndex): static
    {
        $this->properties['allowSpidersToIndex'] = $allowSpidersToIndex ? 1 : 0;

        return $this;
    }

    public function setEnableShareButtons(bool $enableShareButtons): static
    {
        $this->properties['enableShareButtons'] = $enableShareButtons ? 1 : 0;

        return $this;
    }

    /**
     * Marks the page as delivered by a package, such pages cannot be deleted
     * in the ACP.
     */
    public function setOriginIsSystem(bool $originIsSystem): static
    {
        $this->properties['originIsSystem'] = $originIsSystem ? 1 : 0;

        return $this;
    }

    public function setRequireObjectID(bool $requireObjectID): static
    {
        $this->properties['requireObjectID'] = $requireObjectID ? 1 : 0;

        return $this;
    }

    public function setHasFixedParent(bool $hasFixedParent): static
    {
        $this->properties['hasFixedParent'] = $hasFixedParent ? 1 : 0;

        return $this;
    }

    public function setExcludeFromLandingPage(bool $excludeFromLandingPage): static
    {
        $this->properties['excludeFromLandingPage'] = $excludeFromLandingPage ? 1 : 0;

        return $this;
    }

    /**
     * @param string $permissions comma separated list of user group permissions
     */
    public function setPermissions(string $permissions): static
    {
        $this->properties['permissions'] = $permissions;

        return $this;
    }

    /**
     * @param string $options comma separated list of options
     */
    public function setOptions(string $options): static
    {
        $this->properties['options'] = $options;

        return $this;
    }

    public function setLastUpdateTime(int $lastUpdateTime): static
    {
        $this->properties['lastUpdateTime'] = $lastUpdateTime;

        return $this;
    }

    /**
     * Sets the users and groups that can access the page, see `SimpleAclHandler`.
     * Inverting the permissions denies them the access instead, this has no
     * effect if the page is accessible by everyone.
     *
     * @param AclValues $aclValues
     */
    public function setAclValues(array $aclValues, bool $invertPermissions = false): static
    {
        if ($aclValues['user'] === [] && $aclValues['group'] === []) {
            $aclValues['allowAll'] = true;
        }

        $this->aclValues = $aclValues;
        $this->properties['invertPermissions'] = $invertPermissions && !$aclValues['allowAll'] ? 1 : 0;

        return $this;
    }

    /**
     * Sets the complete list of boxes whose visibility on this page differs from
     * their default visibility. The keys are the ids of the boxes, the values are
     * `true` if the box is visible on this page.
     *
     * @param array<int, bool> $boxAssignments
     */
    public function setBoxAssignments(array $boxAssignments): static
    {
        $this->boxAssignments = $boxAssignments;

        return $this;
    }

    /**
     * Returns the content builder for the given language, creating it on demand.
     * Pass `null` for the monolingual content.
     */
    public function getPageContentBuilder(?int $languageID): PageContentBuilder
    {
        if (!isset($this->pageContentBuilders[$languageID ?? 0])) {
            $existingContent = $this->existingObject !== null
                ? PageContent::getPageContent($this->existingObject->pageID, $languageID)
                : null;

            if ($existingContent !== null) {
                $this->pageContentBuilders[$languageID ?? 0] = PageContentBuilder::forUpdate($existingContent);
            } else {
                $this->pageContentBuilders[$languageID ?? 0] = PageContentBuilder::forCreate()
                    ->setLanguageID($languageID)
                    ->setContent('')
                    ->setMetaDescription('')
                    ->setCustomURL('');
            }
        }

        return $this->pageContentBuilders[$languageID ?? 0];
    }

    #[\Override]
    protected function afterCreate(): void
    {
        if ($this->isGenericIdentifier) {
            $this->object = PageBuilder::forUpdate($this->getObject())
                ->setIdentifier('com.woltlab.wcf.generic' . $this->getObject()->pageID)
                ->update();
        }

        $this->savePageContents();
        $this->saveBoxAssignments();
        $this->saveAclValues();
    }

    #[\Override]
    protected function afterUpdate(): void
    {
        $this->savePageContents();
        if ($this->pageContentBuilders !== []) {
            // The existing object is reused if only the contents have been modified
            // and could have cached the previous contents.
            $this->object = new Page($this->getObject()->pageID);
        }

        $this->saveBoxAssignments();
        $this->saveAclValues();
    }

    private function savePageContents(): void
    {
        foreach ($this->pageContentBuilders as $pageContentBuilder) {
            $pageContentBuilder->setPage($this->getObject());
            if ($pageContentBuilder->isUpdate()) {
                $pageContentBuilder->update();
            } else {
                $pageContentBuilder->create();
            }
        }
    }

    private function saveBoxAssignments(): void
    {
        if (!isset($this->boxAssignments)) {
            return;
        }

        $sql = "DELETE FROM wcf1_box_to_page
                WHERE       pageID = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$this->getObject()->pageID]);

        $sql = "INSERT INTO wcf1_box_to_page
                            (boxID, pageID, visible)
                VALUES      (?, ?, ?)";
        $statement = WCF::getDB()->prepare($sql);
        foreach ($this->boxAssignments as $boxID => $isVisible) {
            $statement->execute([
                $boxID,
                $this->getObject()->pageID,
                $isVisible ? 1 : 0,
            ]);
        }
    }

    private function saveAclValues(): void
    {
        if (!isset($this->aclValues)) {
            return;
        }

        SimpleAclHandler::getInstance()->setValues(
            'com.woltlab.wcf.page',
            $this->getObject()->pageID,
            $this->aclValues
        );
    }

    public static function resetCache(): void
    {
        RoutingCacheBuilder::getInstance()->reset();
        new PageRowCache()->rebuild();
        MenuCacheBuilder::getInstance()->reset();

        // Pages carry the box assignments and custom box show order.
        BoxEditor::resetCache();
    }

    #[\Override]
    protected function getRequiredProperties(): array
    {
        return ['identifier', 'name', 'pageType', 'packageID'];
    }
}
