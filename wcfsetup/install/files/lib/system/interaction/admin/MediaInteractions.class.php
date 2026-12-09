<?php

namespace wcf\system\interaction\admin;

use wcf\action\MediaEditAction;
use wcf\data\media\Media;
use wcf\event\interaction\admin\MediaInteractionCollecting;
use wcf\system\event\EventHandler;
use wcf\system\interaction\AbstractInteractionProvider;
use wcf\system\interaction\DeleteInteraction;
use wcf\system\interaction\Divider;
use wcf\system\interaction\FormBuilderDialogInteraction;
use wcf\system\interaction\LinkableObjectInteraction;
use wcf\system\request\LinkHandler;

/**
 * Interaction provider for media files.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class MediaInteractions extends AbstractInteractionProvider
{
    public function __construct()
    {
        $this->addInteractions([
            new FormBuilderDialogInteraction(
                'edit',
                LinkHandler::getInstance()->getControllerLink(MediaEditAction::class, ['id' => '%s']),
                'wcf.global.button.edit',
                static fn(Media $media) => $media->canManage()
            ),
            new Divider(),
            new LinkableObjectInteraction(
                'open',
                'wcf.media.button.open',
                static fn(Media $media) => $media->getFile() !== null
            ),
            new Divider(),
            new DeleteInteraction(
                'core/media/%s',
                static fn(Media $media) => $media->canManage()
            ),
        ]);

        EventHandler::getInstance()->fire(
            new MediaInteractionCollecting($this)
        );
    }

    #[\Override]
    public function getObjectClassName(): string
    {
        return Media::class;
    }
}
