<?php

namespace wcf\system\endpoint\controller\core\attachments;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\data\attachment\Attachment;
use wcf\data\attachment\AttachmentBuilder;
use wcf\data\object\type\ObjectTypeCache;
use wcf\http\Helper;
use wcf\system\endpoint\DeleteRequest;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\WCF;

/**
 * Deletes the attachment with the given ID.
 *
 * @author      Olaf Braun
 * @copyright   2001-2025 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.2
 */
#[DeleteRequest('/core/attachments/{id:\d+}')]
#[RequiresAcpAuthentication]
final class DeleteAttachment implements IController
{
    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        $attachment = Helper::fetchObjectFromRequestParameter($variables['id'], Attachment::class);

        $this->assertAttachmentBeDeleted($attachment);

        AttachmentBuilder::delete($attachment);

        return new JsonResponse([]);
    }

    private function assertAttachmentBeDeleted(Attachment $attachment): void
    {
        if (!WCF::getSession()->hasPermission("admin.attachment.canManageAttachment") || !$attachment->canDelete()) {
            throw new PermissionDeniedException();
        }

        if (ObjectTypeCache::getInstance()->getObjectType($attachment->objectTypeID)->private === '1') {
            throw new PermissionDeniedException();
        }
    }
}
