<?php

namespace wcf\system\interaction\admin;

use wcf\acp\form\LanguageExportForm;
use wcf\data\language\Language;
use wcf\event\interaction\admin\LanguageInteractionCollecting;
use wcf\system\event\EventHandler;
use wcf\system\interaction\AbstractInteractionProvider;
use wcf\system\interaction\DeleteInteraction;
use wcf\system\interaction\Divider;
use wcf\system\interaction\InteractionEffect;
use wcf\system\interaction\LinkInteraction;
use wcf\system\interaction\RpcInteraction;
use wcf\system\WCF;

/**
 * Interaction provider for languages.
 *
 * @author      Olaf Braun
 * @copyright   2001-2025 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.2
 */
final class LanguageInteractions extends AbstractInteractionProvider
{
    public function __construct()
    {
        if (!WCF::getSession()->hasPermission('admin.language.canManageLanguage')) {
            return;
        }

        $this->addInteractions([
            new LinkInteraction("export", LanguageExportForm::class, "wcf.acp.language.export"),
            new Divider(),
            new RpcInteraction(
                "setAsDefault",
                "core/languages/%s/default",
                "wcf.acp.language.setAsDefault",
                isAvailableCallback: static fn(Language $language) => $language->isDefault === 0,
                interactionEffect: InteractionEffect::ReloadList
            ),
            new Divider(),
            new DeleteInteraction(
                "core/languages/%s",
                static fn(Language $language) => $language->isDeletable()
            )
        ]);

        EventHandler::getInstance()->fire(
            new LanguageInteractionCollecting($this)
        );
    }

    #[\Override]
    public function getObjectClassName(): string
    {
        return Language::class;
    }
}
