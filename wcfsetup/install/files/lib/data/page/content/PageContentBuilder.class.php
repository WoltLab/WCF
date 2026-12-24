<?php

namespace wcf\data\page\content;

use wcf\data\DatabaseObjectBuilder;
use wcf\data\page\Page;
use wcf\system\html\input\HtmlInputProcessor;
use wcf\system\message\embedded\object\MessageEmbeddedObjectManager;

/**
 * Builder for creating and updating page contents.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @extends DatabaseObjectBuilder<PageContent>
 */
final class PageContentBuilder extends DatabaseObjectBuilder
{
    public private(set) HtmlInputProcessor $htmlInputProcessor;

    public function setPage(Page $page): static
    {
        $this->properties['pageID'] = $page->pageID;

        return $this;
    }

    public function setLanguageID(?int $languageID): static
    {
        $this->properties['languageID'] = $languageID;

        return $this;
    }

    public function setTitle(string $title): static
    {
        $this->properties['title'] = $title;

        return $this;
    }

    public function setContent(string $content): static
    {
        $this->properties['content'] = $content;

        return $this;
    }

    public function setHtmlInputProcessor(HtmlInputProcessor $htmlInputProcessor): static
    {
        $this->htmlInputProcessor = $htmlInputProcessor;

        return $this->setContent($htmlInputProcessor->getHtml());
    }

    public function setMetaDescription(string $metaDescription): static
    {
        $this->properties['metaDescription'] = $metaDescription;

        return $this;
    }

    public function setCustomURL(string $customURL): static
    {
        $this->properties['customURL'] = $customURL;

        return $this;
    }

    public function setHasEmbeddedObjects(bool $hasEmbeddedObjects): static
    {
        $this->properties['hasEmbeddedObjects'] = $hasEmbeddedObjects ? 1 : 0;

        return $this;
    }

    public function getTitle(): ?string
    {
        return $this->properties['title'] ?? null;
    }

    public function getContent(): ?string
    {
        return $this->properties['content'] ?? null;
    }

    public function getMetaDescription(): ?string
    {
        return $this->properties['metaDescription'] ?? null;
    }

    public function getCustomURL(): ?string
    {
        return $this->properties['customURL'] ?? null;
    }

    #[\Override]
    protected function afterCreate(): void
    {
        $this->registerEmbeddedObjects();
    }

    #[\Override]
    protected function afterUpdate(): void
    {
        $this->registerEmbeddedObjects();
    }

    private function registerEmbeddedObjects(): void
    {
        if (!isset($this->htmlInputProcessor)) {
            return;
        }

        $pageContent = $this->getObject();
        $this->htmlInputProcessor->setObjectID($pageContent->pageContentID);
        $hasEmbeddedObjects = MessageEmbeddedObjectManager::getInstance()->registerObjects($this->htmlInputProcessor);

        if (($pageContent->hasEmbeddedObjects !== 0) !== $hasEmbeddedObjects) {
            PageContentBuilder::forUpdate($pageContent)
                ->setHasEmbeddedObjects($hasEmbeddedObjects)
                ->update();
        }
    }

    #[\Override]
    protected function getRequiredProperties(): array
    {
        return ['pageID', 'title', 'customURL'];
    }
}
