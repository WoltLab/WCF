<?php

namespace wcf\system\interaction\admin;

use wcf\acp\action\ToggleArticleI18nAction;
use wcf\data\article\Article;
use wcf\data\article\ViewableArticle;
use wcf\event\interaction\admin\ArticleInteractionCollecting;
use wcf\system\event\EventHandler;
use wcf\system\interaction\AbstractInteractionProvider;
use wcf\system\interaction\DeleteInteraction;
use wcf\system\interaction\Divider;
use wcf\system\interaction\FormBuilderDialogInteraction;
use wcf\system\interaction\InteractionConfirmationType;
use wcf\system\interaction\InteractionEffect;
use wcf\system\interaction\LinkableObjectInteraction;
use wcf\system\interaction\RestoreInteraction;
use wcf\system\interaction\RpcInteraction;
use wcf\system\interaction\SoftDeleteInteraction;
use wcf\system\language\LanguageFactory;
use wcf\system\request\LinkHandler;
use wcf\system\WCF;

/**
 * Interaction provider for articles.
 *
 * @author      Olaf Braun
 * @copyright   2001-2025 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.2
 */
final class ArticleInteractions extends AbstractInteractionProvider
{
    public function __construct()
    {
        if (
            \MODULE_ARTICLE === 0
            || (
                !WCF::getSession()->hasPermission('admin.content.article.canManageArticle')
                && !WCF::getSession()->hasPermission('admin.content.article.canManageOwnArticles')
                && !WCF::getSession()->hasPermission('admin.content.article.canContributeArticle')
            )
        ) {
            return;
        }

        $this->addInteractions([
            new LinkableObjectInteraction('view', 'wcf.acp.article.button.viewArticle'),
            new Divider(),
            new RpcInteraction(
                'publish',
                'core/articles/%s/publish',
                'wcf.article.button.publish',
                isAvailableCallback: static function (Article $article): bool {
                    if (!$article->canPublish()) {
                        return false;
                    }

                    return $article->publicationStatus !== Article::PUBLISHED;
                }
            ),
            new RpcInteraction(
                'unpublish',
                'core/articles/%s/unpublish',
                'wcf.article.button.unpublish',
                isAvailableCallback: static function (Article $article): bool {
                    if (!$article->canPublish()) {
                        return false;
                    }

                    return $article->publicationStatus === Article::PUBLISHED;
                }
            ),
            new RpcInteraction(
                'set-as-featured',
                'core/articles/%s/set-as-featured',
                'wcf.article.button.setAsFeatured',
                isAvailableCallback: static function (Article $article): bool {
                    if (!Article::canFeature()) {
                        return false;
                    }

                    return $article->isFeatured === 0;
                }
            ),
            new RpcInteraction(
                'unset-as-featured',
                'core/articles/%s/unset-as-featured',
                'wcf.article.button.unsetAsFeatured',
                isAvailableCallback: static function (Article $article): bool {
                    if (!Article::canFeature()) {
                        return false;
                    }

                    return $article->isFeatured !== 0;
                }
            ),
            new FormBuilderDialogInteraction(
                'toggle-i18n',
                LinkHandler::getInstance()->getControllerLink(
                    ToggleArticleI18nAction::class,
                    ['id' => '%s']
                ),
                'wcf.acp.article.button.toggleI18n',
                static function (Article $article): bool {
                    return WCF::getSession()->hasPermission('admin.content.article.canManageArticle')
                        && (\count(LanguageFactory::getInstance()->getLanguages()) > 1 || $article->isMultilingual !== 0);
                },
                InteractionEffect::ReloadPage
            ),
            new RpcInteraction(
                'copy',
                'core/articles/%s/copy',
                'wcf.acp.article.button.copy',
                InteractionConfirmationType::Custom,
                static fn(Article $article): string => WCF::getLanguage()->getDynamicVariable(
                    'wcf.acp.article.copy.confirmMessage',
                    ['article' => $article]
                ),
                static fn(Article $article): bool => $article->canEdit() && $article->isDeleted === 0,
                InteractionEffect::Redirect
            ),
            new Divider(),
            new SoftDeleteInteraction('core/articles/%s/soft-delete', function (ViewableArticle|Article $article): bool {
                if (!$article->canDelete()) {
                    return false;
                }

                return $article->isDeleted !== 1;
            }),
            new RestoreInteraction('core/articles/%s/restore', function (ViewableArticle|Article $article): bool {
                if (!$article->canDelete()) {
                    return false;
                }

                return $article->isDeleted === 1;
            }),
            new DeleteInteraction('core/articles/%s', function (ViewableArticle|Article $article): bool {
                if (!$article->canDelete()) {
                    return false;
                }
                return $article->isDeleted === 1;
            }),
        ]);

        EventHandler::getInstance()->fire(
            new ArticleInteractionCollecting($this)
        );
    }

    #[\Override]
    public function getObjectClassName(): string
    {
        return Article::class;
    }
}
