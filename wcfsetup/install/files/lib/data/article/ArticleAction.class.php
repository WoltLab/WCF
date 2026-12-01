<?php

namespace wcf\data\article;

use wcf\acp\page\ArticleListPage;
use wcf\command\article\DisableI18n;
use wcf\command\article\EnableI18n;
use wcf\command\article\MarkAllArticlesAsRead;
use wcf\command\article\MarkArticleAsRead;
use wcf\command\article\PublishArticle;
use wcf\command\article\ResetUserStorageForUnreadArticles;
use wcf\command\article\RestoreArticle;
use wcf\command\article\SetArticleCategory;
use wcf\command\article\SoftDeleteArticle;
use wcf\command\article\UnpublishArticle;
use wcf\command\reaction\DeleteObjectReactions;
use wcf\data\AbstractDatabaseObjectAction;
use wcf\data\article\category\ArticleCategory;
use wcf\data\article\content\ArticleContent;
use wcf\data\article\content\ArticleContentEditor;
use wcf\data\language\Language;
use wcf\system\attachment\AttachmentHandler;
use wcf\system\comment\CommentHandler;
use wcf\system\exception\IllegalLinkException;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\exception\UserInputException;
use wcf\system\language\LanguageFactory;
use wcf\system\message\embedded\object\MessageEmbeddedObjectManager;
use wcf\system\request\LinkHandler;
use wcf\system\search\SearchIndexManager;
use wcf\system\tagging\TagEngine;
use wcf\system\user\activity\event\UserActivityEventHandler;
use wcf\system\user\notification\object\ArticleUserNotificationObject;
use wcf\system\user\notification\UserNotificationHandler;
use wcf\system\user\object\watch\UserObjectWatchHandler;
use wcf\system\version\VersionTracker;
use wcf\system\WCF;
use wcf\util\StringUtil;

/**
 * Executes article related actions.
 *
 * @author  Marcel Werk
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @deprecated 6.3 Use `ArticleBuilder` and commands instead.
 *
 * @extends AbstractDatabaseObjectAction<Article, ArticleEditor>
 */
class ArticleAction extends AbstractDatabaseObjectAction
{
    /**
     * article editor instance
     * @var ?ArticleEditor
     */
    public $articleEditor;

    /**
     * language object
     * @var ?Language
     */
    public $language;

    /**
     * @inheritDoc
     */
    protected $className = ArticleEditor::class;

    /**
     * @inheritDoc
     */
    protected $permissionsCreate = ['admin.content.article.canManageArticle'];

    /**
     * @inheritDoc
     */
    protected $permissionsDelete = ['admin.content.article.canManageArticle'];

    /**
     * @inheritDoc
     */
    protected $permissionsUpdate = ['admin.content.article.canManageArticle'];

    /**
     * @inheritDoc
     */
    protected $requireACP = ['create', 'update'];

    /**
     * @inheritDoc
     */
    protected $allowGuestAccess = ['markAllAsRead'];

    #[\Override]
    public function create()
    {
        if (!isset($this->parameters['data']['lastUpdateTime'])) {
            $this->parameters['data']['lastUpdateTime'] = $this->parameters['data']['time'] ?? \TIME_NOW;
        }

        $article = parent::create();

        // save article content
        if (!empty($this->parameters['content'])) {
            foreach ($this->parameters['content'] as $languageID => $content) {
                if (!empty($content['htmlInputProcessor'])) {
                    $content['content'] = $content['htmlInputProcessor']->getHtml();
                }

                /** @var ArticleContent $articleContent */
                $articleContent = ArticleContentEditor::create([
                    'articleID' => $article->articleID,
                    'languageID' => $languageID ?: null,
                    'title' => $content['title'],
                    'slug' => $content['slug'] ?? '',
                    'teaser' => $content['teaser'],
                    'content' => $content['content'],
                    'numberOfWords' => StringUtil::countWords($content['content']),
                    'imageID' => $content['imageID'],
                    'teaserImageID' => $content['teaserImageID'],
                    'metaTitle' => $content['metaTitle'] ?? '',
                    'metaDescription' => $content['metaDescription'] ?? '',
                    'attachments' => isset($content['attachmentHandler'])
                        ? \count($content['attachmentHandler'])
                        : 0,
                ]);
                $articleContentEditor = new ArticleContentEditor($articleContent);

                // update attachments
                $attachmentHandler = $content['attachmentHandler'] ?? null;
                /** @var ?AttachmentHandler $attachmentHandler */
                $attachmentHandler?->updateObjectID($articleContent->getObjectID());

                // save tags
                if (!empty($content['tags'])) {
                    TagEngine::getInstance()->addObjectTags(
                        'com.woltlab.wcf.article',
                        $articleContent->articleContentID,
                        $content['tags'],
                        ($languageID ?: LanguageFactory::getInstance()->getDefaultLanguageID())
                    );
                }

                // update search index
                SearchIndexManager::getInstance()->set(
                    'com.woltlab.wcf.article',
                    $articleContent->articleContentID,
                    $articleContent->content,
                    $articleContent->title,
                    $article->time,
                    $article->userID,
                    $article->username,
                    $languageID ?: null,
                    $articleContent->teaser ?? ''
                );

                // save embedded objects
                if (!empty($content['htmlInputProcessor'])) {
                    $content['htmlInputProcessor']->setObjectID($articleContent->articleContentID);
                    if (MessageEmbeddedObjectManager::getInstance()->registerObjects($content['htmlInputProcessor'])) {
                        $articleContentEditor->update(['hasEmbeddedObjects' => 1]);
                    }
                }
            }
        }

        new ResetUserStorageForUnreadArticles()();

        if ($article->publicationStatus === Article::PUBLISHED) {
            ArticleEditor::updateArticleCounter([$article->userID => 1]);

            UserObjectWatchHandler::getInstance()->updateObject(
                'com.woltlab.wcf.article.category',
                $article->getCategory()->categoryID,
                'article',
                'com.woltlab.wcf.article.notification',
                new ArticleUserNotificationObject($article)
            );

            UserActivityEventHandler::getInstance()->fireEvent(
                'com.woltlab.wcf.article.recentActivityEvent',
                $article->articleID,
                null,
                $article->userID,
                $article->time,
                username: $article->username
            );
        }

        return $article;
    }

    #[\Override]
    public function update()
    {
        parent::update();

        $isRevert = (!empty($this->parameters['isRevert']));

        // update article content
        if (!empty($this->parameters['content'])) {
            foreach ($this->getObjects() as $article) {
                $versionData = [];
                $hasChanges = false;

                foreach ($this->parameters['content'] as $languageID => $content) {
                    if (!empty($content['htmlInputProcessor'])) {
                        $content['content'] = $content['htmlInputProcessor']->getHtml();
                    }

                    $articleContent = ArticleContent::getArticleContent($article->articleID, ($languageID ?: null));
                    $articleContentEditor = null;
                    if ($articleContent !== null) {
                        $updateData = [
                            'title' => $content['title'],
                            'slug' => $isRevert ? $articleContent->slug : ($content['slug'] ?? ''),
                            'teaser' => $content['teaser'],
                            'content' => $content['content'],
                            'numberOfWords' => StringUtil::countWords($content['content']),
                            'imageID' => ($isRevert) ? $articleContent->imageID : $content['imageID'],
                            'teaserImageID' => ($isRevert) ? $articleContent->teaserImageID : $content['teaserImageID'],
                            'metaTitle' => $content['metaTitle'] ?? '',
                            'metaDescription' => $content['metaDescription'] ?? '',
                        ];
                        if (isset($content['attachmentHandler'])) {
                            $updateData['attachments'] = \count($content['attachmentHandler']);
                        }

                        $articleContentEditor = new ArticleContentEditor($articleContent);
                        $articleContentEditor->update($updateData);

                        $versionData[] = $articleContent;
                        if ($articleContent->content !== $content['content'] || $articleContent->teaser !== $content['teaser'] || $articleContent->title !== $content['title']) {
                            $hasChanges = true;
                        }

                        // delete tags
                        if (!$isRevert && empty($content['tags'])) {
                            TagEngine::getInstance()->deleteObjectTags(
                                'com.woltlab.wcf.article',
                                $articleContent->articleContentID,
                                ($languageID ?: null)
                            );
                        }
                    } else {
                        /** @var ArticleContent $articleContent */
                        $articleContent = ArticleContentEditor::create([
                            'articleID' => $article->articleID,
                            'languageID' => $languageID ?: null,
                            'title' => $content['title'],
                            'slug' => $isRevert ? '' : ($content['slug'] ?? ''),
                            'teaser' => $content['teaser'],
                            'content' => $content['content'],
                            'numberOfWords' => StringUtil::countWords($content['content']),
                            'imageID' => ($isRevert) ? null : $content['imageID'],
                            'teaserImageID' => ($isRevert) ? null : $content['teaserImageID'],
                            'metaTitle' => $content['metaTitle'] ?? '',
                            'metaDescription' => $content['metaDescription'] ?? '',
                            'attachments' => isset($content['attachmentHandler'])
                                ? \count($content['attachmentHandler'])
                                : 0,
                        ]);
                        $articleContentEditor = new ArticleContentEditor($articleContent);

                        // update attachments
                        if (isset($content['attachmentHandler'])) {
                            /** @var AttachmentHandler $content['attachmentHandler'] */
                            $content['attachmentHandler']->updateObjectID($articleContent->getObjectID());
                        }

                        $versionData[] = $articleContent;
                        $hasChanges = true;
                    }

                    // save tags
                    if (!$isRevert && !empty($content['tags'])) {
                        TagEngine::getInstance()->addObjectTags(
                            'com.woltlab.wcf.article',
                            $articleContent->articleContentID,
                            $content['tags'],
                            ($languageID ?: LanguageFactory::getInstance()->getDefaultLanguageID())
                        );
                    }

                    // update search index
                    SearchIndexManager::getInstance()->set(
                        'com.woltlab.wcf.article',
                        $articleContent->articleContentID,
                        $content['content'] ?? $articleContent->content,
                        $content['title'] ?? $articleContent->title,
                        $this->parameters['data']['time'] ?? $article->time,
                        $this->parameters['data']['userID'] ?? $article->userID,
                        $this->parameters['data']['username'] ?? $article->username,
                        $languageID ?: null,
                        $content['teaser'] ?? $articleContent->teaser
                    );

                    // save embedded objects
                    if (!empty($content['htmlInputProcessor'])) {
                        $content['htmlInputProcessor']->setObjectID($articleContent->articleContentID);
                        if ((bool)$articleContent->hasEmbeddedObjects !== MessageEmbeddedObjectManager::getInstance()->registerObjects($content['htmlInputProcessor'])) {
                            $articleContentEditor->update(['hasEmbeddedObjects' => $articleContent->hasEmbeddedObjects !== 0 ? 0 : 1]);
                        }
                    }
                }

                if ($hasChanges) {
                    $articleObj = new ArticleVersionTracker($article->getDecoratedObject());
                    $articleObj->setContent($versionData);
                    VersionTracker::getInstance()->add('com.woltlab.wcf.article', $articleObj);
                }
            }
        }

        new ResetUserStorageForUnreadArticles()();

        $publicationStatus = (isset($this->parameters['data']['publicationStatus'])) ? $this->parameters['data']['publicationStatus'] : null;
        if ($publicationStatus !== null) {
            $publicationStatus = (int)$publicationStatus;
            $usersToArticles = $resetArticleIDs = [];
            /** @var ArticleEditor $articleEditor */
            foreach ($this->objects as $articleEditor) {
                if ($publicationStatus !== $articleEditor->publicationStatus) {
                    // The article was published before or was now published.
                    if ($publicationStatus === Article::PUBLISHED || $articleEditor->publicationStatus === Article::PUBLISHED) {
                        if (!isset($usersToArticles[$articleEditor->userID])) {
                            $usersToArticles[$articleEditor->userID] = 0;
                        }

                        $usersToArticles[$articleEditor->userID] += ($publicationStatus === Article::PUBLISHED) ? 1 : -1;
                    }

                    if ($publicationStatus === Article::PUBLISHED) {
                        UserObjectWatchHandler::getInstance()->updateObject(
                            'com.woltlab.wcf.article.category',
                            $articleEditor->getCategory()->categoryID,
                            'article',
                            'com.woltlab.wcf.article.notification',
                            new ArticleUserNotificationObject($articleEditor->getDecoratedObject())
                        );

                        UserActivityEventHandler::getInstance()->fireEvent(
                            'com.woltlab.wcf.article.recentActivityEvent',
                            $articleEditor->articleID,
                            null,
                            $this->parameters['data']['userID'] ?? $articleEditor->userID,
                            $this->parameters['data']['time'] ?? $articleEditor->time,
                            username: $this->parameters['data']['username'] ?? $articleEditor->username
                        );
                    } else {
                        $resetArticleIDs[] = $articleEditor->articleID;
                    }
                }
            }

            if ($resetArticleIDs !== []) {
                // delete user notifications
                UserNotificationHandler::getInstance()->removeNotifications(
                    'com.woltlab.wcf.article.notification',
                    $resetArticleIDs
                );
                // delete recent activity events
                UserActivityEventHandler::getInstance()->removeEvents(
                    'com.woltlab.wcf.article.recentActivityEvent',
                    $resetArticleIDs
                );
            }

            if ($usersToArticles !== []) {
                ArticleEditor::updateArticleCounter($usersToArticles);
            }
        }

        // update author in recent activities
        if (\array_key_exists('userID', $this->parameters['data'] ?? [])) {
            $sql = "UPDATE  wcf1_user_activity_event
                    SET     userID = ?,
                            username = ?
                    WHERE   objectTypeID = ?
                        AND objectID = ?";
            $statement = WCF::getDB()->prepare($sql);

            foreach ($this->objects as $articleEditor) {
                if ($articleEditor->userID !== $this->parameters['data']['userID']) {
                    $statement->execute([
                        $this->parameters['data']['userID'],
                        $this->parameters['data']['userID'] === null
                            ? ($this->parameters['data']['username'] ?? $articleEditor->username)
                            : null,
                        UserActivityEventHandler::getInstance()->getObjectTypeID('com.woltlab.wcf.article.recentActivityEvent'),
                        $articleEditor->articleID,
                    ]);
                }
            }
        }
    }

    /**
     * Validates parameters to delete articles.
     *
     * @return void
     * @throws  PermissionDeniedException
     * @throws  UserInputException
     */
    #[\Override]
    public function validateDelete()
    {
        if ($this->objects === []) {
            $this->readObjects();

            if ($this->objects === []) {
                throw new UserInputException('objectIDs');
            }
        }

        foreach ($this->getObjects() as $article) {
            if (!$article->canDelete()) {
                throw new PermissionDeniedException();
            }

            if ($article->isDeleted === 0) {
                throw new UserInputException('objectIDs');
            }
        }
    }

    #[\Override]
    public function delete()
    {
        if ($this->objects === []) {
            $this->readObjects();
        }

        $usersToArticles = $articleIDs = $articleContentIDs = $attachmentArticleContentIDs = [];
        foreach ($this->getObjects() as $article) {
            $articleIDs[] = $article->articleID;
            foreach ($article->getArticleContents() as $articleContent) {
                $articleContentIDs[] = $articleContent->articleContentID;

                if ($articleContent->attachments !== 0) {
                    $attachmentArticleContentIDs[] = $articleContent->articleContentID;
                }
            }

            if ($article->publicationStatus === Article::PUBLISHED) {
                if (!isset($usersToArticles[$article->userID])) {
                    $usersToArticles[$article->userID] = 0;
                }
                $usersToArticles[$article->userID]--;
            }
        }

        // delete articles
        parent::delete();

        if ($articleIDs !== []) {
            // delete like data
            new DeleteObjectReactions('com.woltlab.wcf.likeableArticle', $articleIDs)();
            // delete comments
            CommentHandler::getInstance()->deleteObjects('com.woltlab.wcf.articleComment', $articleContentIDs);
            // delete tag to object entries
            TagEngine::getInstance()->deleteObjects('com.woltlab.wcf.article', $articleContentIDs);
            // delete entry from search index
            SearchIndexManager::getInstance()->delete('com.woltlab.wcf.article', $articleContentIDs);
            // delete user notifications
            UserNotificationHandler::getInstance()->removeNotifications(
                'com.woltlab.wcf.article.notification',
                $articleIDs
            );
            // delete recent activity events
            UserActivityEventHandler::getInstance()->removeEvents(
                'com.woltlab.wcf.article.recentActivityEvent',
                $articleIDs
            );
            // delete embedded object references
            MessageEmbeddedObjectManager::getInstance()->removeObjects(
                'com.woltlab.wcf.article.content',
                $articleContentIDs
            );
            // update wcf1_user.articles
            ArticleEditor::updateArticleCounter($usersToArticles);
            // delete attachments
            if ($attachmentArticleContentIDs !== []) {
                AttachmentHandler::removeAttachments(
                    'com.woltlab.wcf.article.content',
                    $attachmentArticleContentIDs
                );
            }
        }

        return [
            'objectIDs' => $this->objectIDs,
            'redirectURL' => LinkHandler::getInstance()->getControllerLink(ArticleListPage::class),
        ];
    }

    /**
     * Validates parameters to move articles to the trash bin.
     *
     *
     * @return void
     * @throws  PermissionDeniedException
     * @throws  UserInputException
     *
     * @deprecated 6.3
     */
    public function validateTrash()
    {
        if ($this->objects === []) {
            $this->readObjects();

            if ($this->objects === []) {
                throw new UserInputException('objectIDs');
            }
        }

        foreach ($this->getObjects() as $article) {
            if (!$article->canDelete()) {
                throw new PermissionDeniedException();
            }

            if ($article->isDeleted !== 0) {
                throw new UserInputException('objectIDs');
            }
        }
    }

    /**
     * Moves articles to the trash bin.
     *
     * @return array{objectIDs: int[]}
     *
     * @deprecated 6.3 use `SoftDeleteArticle`
     */
    public function trash()
    {
        foreach ($this->getObjects() as $articleEditor) {
            new SoftDeleteArticle($articleEditor->getDecoratedObject())();
        }

        return ['objectIDs' => $this->objectIDs];
    }

    /**
     * Validates parameters to restore articles.
     *
     * @return void
     * @throws  UserInputException
     *
     * @deprecated 6.3
     */
    public function validateRestore()
    {
        $this->validateDelete();
    }

    /**
     * Restores articles.
     *
     * @return array{objectIDs: int[]}
     *
     * @deprecated 6.3 use `RestoreArticle`
     */
    public function restore()
    {
        foreach ($this->getObjects() as $articleEditor) {
            new RestoreArticle($articleEditor->getDecoratedObject())();
        }

        return ['objectIDs' => $this->objectIDs];
    }

    /**
     * Validates parameters to toggle between i18n and monolingual mode.
     *
     * @return void
     * @throws      UserInputException
     *
     * @deprecated 6.3
     */
    public function validateToggleI18n()
    {
        WCF::getSession()->checkPermissions(['admin.content.article.canManageArticle']);

        $this->articleEditor = $this->getSingleObject();
        if ($this->articleEditor->getDecoratedObject()->isMultilingual !== 0) {
            $this->readInteger('languageID');
            $this->language = LanguageFactory::getInstance()->getLanguage($this->parameters['languageID']);
            if ($this->language === null) {
                throw new UserInputException('languageID');
            }

            $contents = $this->articleEditor->getArticleContents();
            if (!isset($contents[$this->language->languageID])) {
                // there is no content
                throw new UserInputException('languageID');
            }
        }
    }

    /**
     * Toggles between i18n and monolingual mode.
     *
     * @return void
     *
     * @deprecated 6.3 use `EnableI18n` or `DisableI18n`
     */
    public function toggleI18n()
    {
        if ($this->articleEditor->isMultilingual !== 0) {
            new DisableI18n($this->articleEditor->getDecoratedObject(), $this->language)();
        } else {
            new EnableI18n($this->articleEditor->getDecoratedObject())();
        }
    }

    /**
     * Marks articles as read.
     *
     * @return void
     *
     * @deprecated 6.3 use `MarkArticleAsRead`
     */
    public function markAsRead()
    {
        if (WCF::getUser()->isGuest()) {
            return;
        }

        if (empty($this->parameters['visitTime'])) {
            $this->parameters['visitTime'] = \TIME_NOW;
        }

        if ($this->objects === []) {
            $this->readObjects();
        }

        foreach ($this->getObjects() as $articleEditor) {
            new MarkArticleAsRead($articleEditor->getDecoratedObject(), $this->parameters['visitTime'])();
        }
    }

    /**
     * Marks all articles as read.
     *
     * @return void
     *
     * @deprecated 6.3 use `MarkAllArticleAsRead`
     */
    public function markAllAsRead()
    {
        new MarkAllArticlesAsRead()();
    }

    /**
     * Validates the mark all as read action.
     *
     * @return void
     *
     * @deprecated 6.3
     */
    public function validateMarkAllAsRead()
    {
        // does nothing
    }

    /**
     * Validates the `setCategory` action.
     *
     * @return void
     * @throws  UserInputException
     *
     * @deprecated 6.3
     */
    public function validateSetCategory()
    {
        WCF::getSession()->checkPermissions(['admin.content.article.canManageArticle']);

        if ($this->objects === []) {
            $this->readObjects();

            if ($this->objects === []) {
                throw new UserInputException('objectIDs');
            }
        }

        $this->readInteger('categoryID');
        $category = ArticleCategory::getCategory($this->parameters['categoryID']);
        if ($category === null) {
            throw new UserInputException('categoryID');
        }
        if (!$category->canUseCategory()) {
            throw new UserInputException('categoryID');
        }
    }

    /**
     * Sets the category of articles.
     *
     * @return void
     *
     * @deprecated 6.3 use `SetArticleCategory`
     */
    public function setCategory()
    {
        $category = ArticleCategory::getCategory($this->parameters['categoryID']);

        foreach ($this->getObjects() as $articleEditor) {
            new SetArticleCategory($articleEditor->getDecoratedObject(), $category)();
        }
    }

    /**
     * Validates the `publish` action.
     *
     * @return void
     * @throws  PermissionDeniedException
     * @throws  UserInputException
     *
     * @deprecated 6.3
     */
    public function validatePublish()
    {
        if ($this->objects === []) {
            $this->readObjects();

            if ($this->objects === []) {
                throw new UserInputException('objectIDs');
            }
        }

        foreach ($this->getObjects() as $article) {
            if (!$article->canPublish()) {
                throw new PermissionDeniedException();
            }

            if ($article->publicationStatus === Article::PUBLISHED) {
                throw new UserInputException('objectIDs');
            }
        }
    }

    /**
     * Publishes articles.
     *
     * @return void
     *
     * @deprecated 6.3 use `PublishArticle`
     */
    public function publish()
    {
        foreach ($this->getObjects() as $articleEditor) {
            new PublishArticle($articleEditor->getDecoratedObject())();
        }
    }

    /**
     * Validates the `unpublish` action.
     *
     * @return void
     * @throws  PermissionDeniedException
     * @throws  UserInputException
     *
     * @deprecated 6.3
     */
    public function validateUnpublish()
    {
        if ($this->objects === []) {
            $this->readObjects();

            if ($this->objects === []) {
                throw new UserInputException('objectIDs');
            }
        }

        foreach ($this->getObjects() as $article) {
            if (!$article->canPublish()) {
                throw new PermissionDeniedException();
            }

            if ($article->publicationStatus !== Article::PUBLISHED) {
                throw new UserInputException('objectIDs');
            }
        }
    }

    /**
     * Unpublishes articles.
     *
     * @return void
     *
     * @deprecated 6.3 use `UnpublishArticle`
     */
    public function unpublish()
    {
        foreach ($this->getObjects() as $articleEditor) {
            new UnpublishArticle($articleEditor->getDecoratedObject())();
        }
    }

    /**
     * Validates parameters to search for an article by its localized title.
     *
     * @return void
     */
    public function validateSearch()
    {
        if (\MODULE_ARTICLE === 0) {
            throw new IllegalLinkException();
        }

        $this->readString('searchString');
    }

    /**
     * Searches for an article by its localized title.
     *
     * @return list<array{
     *  displayLink: string,
     *  name: string,
     *  articleID: int,
     * }> list of matching articles
     */
    public function search()
    {
        $articleList = new AccessibleArticleList();
        if ($articleList->sqlSelects !== '') {
            $articleList->sqlSelects .= ',';
        }
        $articleList->sqlSelects .= "(
            SELECT  title
            FROM    wcf1_article_content
            WHERE   articleID = article.articleID
                AND (
                        languageID IS NULL
                     OR languageID = " . WCF::getLanguage()->languageID . "
                    )
            LIMIT   1
        ) AS title";
        $articleList->getConditionBuilder()->add(
            "article.articleID IN (
                SELECT  articleID
                FROM    wcf1_article_content
                WHERE   title LIKE ?
                    AND (
                            languageID = ?
                         OR languageID IS NULL
                        )
            )",
            [
                '%' . WCF::getDB()->escapeLikeValue($this->parameters['searchString']) . '%',
                WCF::getLanguage()->languageID,
            ]
        );
        $articleList->sqlOrderBy = 'title';
        $articleList->sqlLimit = 5;
        $articleList->readObjects();

        $articles = [];
        foreach ($articleList as $article) {
            $articles[] = [
                'displayLink' => $article->getLink(),
                'name' => $article->getTitle(),
                'articleID' => $article->articleID,
            ];
        }

        return $articles;
    }
}
