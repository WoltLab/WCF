<?php

namespace wcf\page;

use wcf\data\article\AccessibleArticleList;
use wcf\data\article\category\ArticleCategory;
use wcf\data\article\CategoryArticleList;
use wcf\data\media\Media;
use wcf\data\tag\Tag;
use wcf\system\exception\IllegalLinkException;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\rssFeed\RssFeed;
use wcf\system\rssFeed\RssFeedItem;
use wcf\system\tagging\TagEngine;
use wcf\system\WCF;
use wcf\util\StringUtil;

/**
 * Outputs a list of cms articles of a certain category as a rss feed.
 *
 * @author      Marcel Werk
 * @copyright   2001-2024 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.1
 */
class ArticleRssFeedPage extends AbstractRssFeedPage
{
    /**
     * @inheritDoc
     */
    public $neededModules = ['MODULE_ARTICLE'];

    public ArticleCategory $category;
    public int $categoryID = 0;
    public AccessibleArticleList $articles;

    #[\Override]
    public function readParameters()
    {
        parent::readParameters();

        if ($this->objectIDs !== []) {
            $this->categoryID = \reset($this->objectIDs);
            $category = ArticleCategory::getCategory($this->categoryID);
            if ($category === null) {
                throw new IllegalLinkException();
            }
            if (!$category->isAccessible()) {
                throw new PermissionDeniedException();
            }
            $this->category = $category;
        }
    }

    #[\Override]
    public function readData()
    {
        parent::readData();

        if ($this->categoryID !== 0) {
            $this->articles = new CategoryArticleList($this->categoryID);
        } else {
            $this->articles = new AccessibleArticleList();
        }
        $this->articles->sqlOrderBy = 'article.lastUpdateTime ' . \ARTICLE_SORT_ORDER;
        $this->articles->sqlLimit = 20;
        $this->articles->readObjects();
    }

    #[\Override]
    protected function getRssFeed(): RssFeed
    {
        $feed = new RssFeed();
        $channel = $this->getDefaultChannel();
        if (isset($this->category)) {
            $channel->title(\sprintf(
                '%s - %s',
                $this->category->getTitle(),
                WCF::getLanguage()->get(\PAGE_TITLE)
            ));
            $description = $this->category->getDecoratedObject()->getDescription();
            if ($this->category->descriptionUseHtml === 1) {
                $description = StringUtil::decodeHTML(StringUtil::stripHTML($description));
            }
            $channel->description($description);
        } else {
            $channel->title(\sprintf(
                '%s - %s',
                WCF::getLanguage()->get('wcf.article.articles'),
                WCF::getLanguage()->get(\PAGE_TITLE)
            ));
        }

        if ($this->articles->valid()) {
            $channel->lastBuildDateFromTimestamp($this->articles->current()->lastUpdateTime);
        }
        $feed->channel($channel);

        $tags = $this->getTags();

        foreach ($this->articles as $article) {
            $content = $article->getArticleContent();
            if ($content === null) {
                continue;
            }

            $link = $content->getLink();

            $item = new RssFeedItem();
            $item
                ->title($content->getTitle())
                ->link($link)
                ->description($content->getFormattedTeaser())
                ->pubDateFromTimestamp($article->time)
                ->creator($article->username)
                ->guid($link)
                ->contentEncoded($content->getSimplifiedFormattedContent())
                ->slashComments($content->comments);

            $image = $article->getTeaserImage();
            if ($image !== null) {
                $this->addEnclosure($item, $image);
            }

            $category = $article->getCategory();
            if ($category !== null) {
                $item->category($category->getTitle());
                foreach ($category->getParentCategories() as $category) {
                    $item->category($category->getTitle());
                }
            }

            foreach ($tags[$content->articleContentID] ?? [] as $tag) {
                $item->category($tag->name);
            }

            $channel->item($item);
        }

        return $feed;
    }

    /**
     * @return array<int, array<int, Tag>>
     */
    private function getTags(): array
    {
        if (\MODULE_TAGGING === 0 || !WCF::getSession()->hasPermission('user.tag.canViewTag')) {
            return [];
        }

        $articleContentIDs = [];
        foreach ($this->articles as $article) {
            $content = $article->getArticleContent();
            if ($content !== null) {
                $articleContentIDs[] = $content->articleContentID;
            }
        }

        if ($articleContentIDs === []) {
            return [];
        }

        return TagEngine::getInstance()->getObjectsTags('com.woltlab.wcf.article', $articleContentIDs);
    }

    /**
     * The `length` and `type` must describe the file behind the URL, which is the
     * large thumbnail or, for images smaller than that, the full size image.
     */
    private function addEnclosure(RssFeedItem $item, Media $image): void
    {
        $file = $image->getFile();
        if ($file === null) {
            return;
        }

        $thumbnail = $file->getThumbnail('large');
        if ($thumbnail !== null) {
            $item->enclosure(
                $thumbnail->getLink(),
                $this->getFilesize($thumbnail->getPathname()),
                $thumbnail->getMimeType()
            );

            return;
        }

        $fullSizeImageSource = $file->getFullSizeImageSource();
        if ($fullSizeImageSource === null) {
            $item->enclosure($file->getLink(), $file->fileSize, $file->mimeType);

            return;
        }

        $pathnameWebp = $file->getPathnameWebp();
        if ($pathnameWebp !== null) {
            $item->enclosure($fullSizeImageSource, $this->getFilesize($pathnameWebp), 'image/webp');
        } else {
            $item->enclosure($fullSizeImageSource, $file->fileSize, $file->mimeType);
        }
    }

    /**
     * Returns `0` for a missing file, the value the RSS Advisory Board recommends
     * for an unknown enclosure length.
     */
    private function getFilesize(string $pathname): int
    {
        if (!\is_file($pathname)) {
            return 0;
        }

        return (int)\filesize($pathname);
    }
}
