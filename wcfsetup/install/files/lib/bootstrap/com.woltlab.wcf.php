<?php

use wcf\system\cronjob\CronjobScheduler;
use wcf\system\event\EventHandler;
use wcf\system\language\LanguageFactory;
use wcf\command\language\preload\ResetPreloadCache;
use wcf\system\language\preload\PhrasePreloader;
use wcf\system\package\license\LicenseApi;
use wcf\system\user\authentication\LoginRedirect;
use wcf\system\WCF;

return new class {
    public function __invoke(): void
    {
        $this->initEventListeners();
        $this->initSitemapObjects();
        $this->initACPMenuItems();
        $this->initACPSearchProviders();
        $this->initObjectFilters();
        $this->initLicenseData();
    }

    private function initEventListeners(): void
    {
        $eventHandler = EventHandler::getInstance();

        $cronjobNextExec = CronjobScheduler::getInstance()->getNextExec();
        if ($cronjobNextExec !== null) {
            WCF::getTPL()->assign(
                'executeCronjobs',
                $cronjobNextExec < \TIME_NOW && \defined('OFFLINE') && OFFLINE === 0
            );
        } else {
            WCF::getTPL()->assign('executeCronjobs', false);
        }

        $eventHandler->register(
            \wcf\event\user\authentication\UserLoggedIn::class,
            \wcf\system\event\listener\UserLoginCancelLostPasswordListener::class
        );
        $eventHandler->register(
            \wcf\event\session\PreserveVariablesCollecting::class,
            static function (\wcf\event\session\PreserveVariablesCollecting $event) {
                $event->keys[] = LoginRedirect::SESSION_VAR_KEY;
            }
        );

        $eventHandler->register(
            \wcf\event\user\UsernameValidating::class,
            \wcf\system\event\listener\UsernameValidatingCheckCharactersListener::class
        );

        $eventHandler->register(
            \wcf\event\user\UsersMerging::class,
            \wcf\acp\form\UserMergeForm::fireLegacyEvent(...)
        );
        $eventHandler->register(
            \wcf\event\user\UserRenamed::class,
            \wcf\data\user\UserAction::fireLegacyRenameEvent(...)
        );

        $eventHandler->register(
            \wcf\event\user\RegistrationSpamChecking::class,
            \wcf\system\event\listener\RegistrationSpamCheckingSfsListener::class
        );
        $eventHandler->register(
            \wcf\event\page\ContactFormSpamChecking::class,
            \wcf\system\event\listener\ContactFormSpamCheckingSfsListener::class
        );
        $eventHandler->register(
            \wcf\event\message\MessageSpamChecking::class,
            \wcf\system\event\listener\MessageSpamCheckingSfsListener::class
        );

        $eventHandler->register(
            \wcf\event\package\PackageListChanged::class,
            static function () {
                foreach (LanguageFactory::getInstance()->getLanguages() as $language) {
                    new ResetPreloadCache($language)();
                }
            }
        );
        $eventHandler->register(
            \wcf\event\package\PackageListChanged::class,
            static function () {
                new \wcf\command\package\UpdateJqueryPackages()();
            }
        );

        $eventHandler->register(
            \wcf\event\l10n\L10nDefinitionCollecting::class,
            static function (\wcf\event\l10n\L10nDefinitionCollecting $event) {
                $event->register(\wcf\data\user\option\UserOption::getL10nDefinition());
                $event->register(\wcf\data\user\option\category\UserOptionCategory::getL10nDefinition());
                $event->register(\wcf\data\reaction\type\ReactionType::getL10nDefinition());
                $event->register(\wcf\data\user\rank\UserRank::getL10nDefinition());
                $event->register(\wcf\data\contact\recipient\ContactRecipient::getL10nDefinition());
                $event->register(\wcf\data\smiley\Smiley::getL10nDefinition());
                $event->register(\wcf\data\bbcode\BBCode::getL10nDefinition());
            }
        );
        $eventHandler->register(
            \wcf\event\language\LanguageImported::class,
            static function (\wcf\event\language\LanguageImported $event) {
                new ResetPreloadCache($event->language)();

                // A new language has no localized values yet.
                new \wcf\command\l10n\SyncL10nLanguageItems()();
            }
        );
        $eventHandler->register(
            \wcf\event\language\PhraseChanged::class,
            \wcf\system\event\listener\PhraseChangedPreloadListener::class
        );
        $eventHandler->register(
            \wcf\event\package\PackageInstallationPluginSynced::class,
            \wcf\system\event\listener\PipSyncedPhrasePreloadListener::class
        );
        WCF::getTPL()->assign('phrasePreloader', new PhrasePreloader());
        $eventHandler->register(
            \wcf\event\language\PreloadPhrasesCollecting::class,
            \wcf\system\event\listener\PreloadPhrasesCollectingListener::class
        );

        $eventHandler->register(
            \wcf\event\worker\RebuildWorkerCollecting::class,
            static function (\wcf\event\worker\RebuildWorkerCollecting $event) {
                $event->register(\wcf\system\worker\LikeRebuildDataWorker::class, -100);
                $event->register(\wcf\system\worker\ArticleRebuildDataWorker::class, 50);
                $event->register(\wcf\system\worker\PageRebuildDataWorker::class, 50);
                $event->register(\wcf\system\worker\PollRebuildDataWorker::class, 60);
                $event->register(\wcf\system\worker\UserActivityPointUpdateEventsWorker::class, 65);
                $event->register(\wcf\system\worker\UserRebuildDataWorker::class, 70);
                $event->register(\wcf\system\worker\UserActivityPointItemsRebuildDataWorker::class, 75);
                $event->register(\wcf\system\worker\CommentRebuildDataWorker::class, 120);
                $event->register(\wcf\system\worker\CommentResponseRebuildDataWorker::class, 121);
                $event->register(\wcf\system\worker\AttachmentRebuildDataWorker::class, 450);
                $event->register(\wcf\system\worker\MediaRebuildDataWorker::class, 450);
                $event->register(\wcf\system\worker\UnfurlUrlRebuildDataWorker::class, 450);
                $event->register(\wcf\system\worker\FileRebuildDataWorker::class, 475);
                $event->register(\wcf\system\worker\SitemapRebuildWorker::class, 500);
                $event->register(\wcf\system\worker\StatDailyRebuildDataWorker::class, 800);
            }
        );

        $eventHandler->register(
            \wcf\event\package\PackageUpdateListChanged::class,
            \wcf\system\event\listener\PackageUpdateListChangedLicenseListener::class
        );
        $eventHandler->register(
            \wcf\event\package\PackageUpdateListChanged::class,
            static function (\wcf\event\package\PackageUpdateListChanged $event) {
                if ($event->updateServer->isWoltLabStoreServer()) {
                    new \wcf\command\package\UpdateJqueryPackages()();
                }
            }
        );

        $eventHandler->register(
            \wcf\event\acp\dashboard\box\BoxCollecting::class,
            static function (\wcf\event\acp\dashboard\box\BoxCollecting $event) {
                $event->register(new \wcf\system\acp\dashboard\box\NewsAcpDashboardBox());
                $event->register(new \wcf\system\acp\dashboard\box\StatusMessageAcpDashboardBox());
                $event->register(new \wcf\system\acp\dashboard\box\ExpiringLicensesAcpDashboardBox());
                $event->register(new \wcf\system\acp\dashboard\box\UsersAwaitingApprovalAcpDashboardBox());
                $event->register(new \wcf\system\acp\dashboard\box\SystemInfoAcpDashboardBox());
                $event->register(new \wcf\system\acp\dashboard\box\CreditsAcpDashboardBox());
            }
        );

        $eventHandler->register(
            \wcf\event\moderation\TrashedContentPrunersCollecting::class,
            static function (\wcf\event\moderation\TrashedContentPrunersCollecting $event) {
                $event->register(new \wcf\system\moderation\ArticleTrashedContentPruner());
            }
        );
    }

    private function initSitemapObjects(): void
    {
        EventHandler::getInstance()->register(
            \wcf\event\sitemap\SitemapObjectCollecting::class,
            static function (\wcf\event\sitemap\SitemapObjectCollecting $event) {
                $event->register(new \wcf\system\sitemap\object\RegisteredSitemapObject(
                    'com.woltlab.wcf.sitemap.object.user',
                    new \wcf\system\sitemap\object\UserSitemapObject(),
                    rebuildTime: 259200,
                ));
                $event->register(new \wcf\system\sitemap\object\RegisteredSitemapObject(
                    'com.woltlab.wcf.sitemap.object.articleCategory',
                    new \wcf\system\sitemap\object\ArticleCategorySitemapObject(),
                    rebuildTime: 2592000,
                ));
                $event->register(new \wcf\system\sitemap\object\RegisteredSitemapObject(
                    'com.woltlab.wcf.sitemap.object.article',
                    new \wcf\system\sitemap\object\ArticleSitemapObject(),
                    rebuildTime: 259200,
                ));
                $event->register(new \wcf\system\sitemap\object\RegisteredSitemapObject(
                    'com.woltlab.wcf.sitemap.object.simplePage',
                    new \wcf\system\sitemap\object\SimplePageSitemapObject(),
                ));
                $event->register(new \wcf\system\sitemap\object\RegisteredSitemapObject(
                    'com.woltlab.wcf.sitemap.object.multilingualPage',
                    new \wcf\system\sitemap\object\MultilingualPageSitemapObject(),
                ));
            }
        );
    }

    private function initACPMenuItems(): void
    {
        EventHandler::getInstance()->register(
            \wcf\event\acp\menu\item\ItemCollecting::class,
            \wcf\system\event\listener\AcpMenuItemCollectingListener::class
        );
    }

    private function initACPSearchProviders(): void
    {
        EventHandler::getInstance()->register(
            \wcf\event\acp\search\provider\ProviderCollecting::class,
            \wcf\system\event\listener\AcpSearchProviderCollectingListener::class
        );
    }

    private function initObjectFilters(): void
    {
        EventHandler::getInstance()->register(
            \wcf\event\object\filter\ObjectFilterBuilderCollecting::class,
            static function (\wcf\event\object\filter\ObjectFilterBuilderCollecting $event) {
                $event->register(new \wcf\system\object\filter\builder\AdObjectFilterBuilder());
                $event->register(new \wcf\system\object\filter\builder\NoticeObjectFilterBuilder());
                $event->register(new \wcf\system\object\filter\builder\TrophyObjectFilterBuilder());
                $event->register(new \wcf\system\object\filter\builder\UserBulkProcessingObjectFilterBuilder());
                $event->register(new \wcf\system\object\filter\builder\UserGroupAssignmentObjectFilterBuilder());
            }
        );
    }

    private function initLicenseData(): void
    {
        try {
            $licenseApi = new LicenseApi();
            $licenseData = $licenseApi->readFromFile();
            if ($licenseData !== null) {
                $brandingFree = $licenseData->woltlab['com.woltlab.brandingFree'] ?? '0.0';
                $expiresAt = $licenseData->license['expiryDates']['com.woltlab.brandingFree'] ?? \TIME_NOW;
                if ($brandingFree !== '0.0' && ($expiresAt === -1 || $expiresAt >= \TIME_NOW)) {
                    define('WOLTLAB_BRANDING', false);
                }

                // Expire the cached license data after 60 days.
                if ($licenseData->creationDate->getTimestamp() < \TIME_NOW - 86400 * 60) {
                    $licenseApi->clearLicenseFile();
                }
            }
        } catch (\Throwable) {
            // Reading the license file must never cause any errors.
        }

        if (!defined('WOLTLAB_BRANDING')) {
            define('WOLTLAB_BRANDING', true);
        }
    }
};
