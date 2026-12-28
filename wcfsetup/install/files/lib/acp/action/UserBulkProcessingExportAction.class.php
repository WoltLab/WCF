<?php

namespace wcf\acp\action;

use CuyZ\Valinor\Mapper\MappingError;
use Laminas\Diactoros\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use wcf\data\object\type\ObjectTypeCache;
use wcf\data\user\User;
use wcf\http\Helper;
use wcf\system\bulk\processing\user\ExportMailAddressUserBulkProcessingAction;
use wcf\system\exception\IllegalLinkException;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\WCF;

/**
 * Offers the email addresses of the users selected through the user bulk
 * processing for download.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class UserBulkProcessingExportAction implements RequestHandlerInterface
{
    private const BATCH_SIZE = 1000;

    #[\Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        try {
            $parameters = Helper::mapQueryParameters(
                $request->getQueryParams(),
                <<<'EOT'
                    array {
                        bulkProcessingID: non-empty-string
                    }
                    EOT
            );
        } catch (MappingError) {
            throw new IllegalLinkException();
        }

        $job = WCF::getSession()->getVar('bulkProcessingData')[$parameters['bulkProcessingID']] ?? null;
        if ($job === null) {
            throw new IllegalLinkException();
        }

        $objectType = ObjectTypeCache::getInstance()->getObjectType($job['objectTypeID']);
        $action = $objectType->getProcessor();
        if (!($action instanceof ExportMailAddressUserBulkProcessingAction)) {
            throw new IllegalLinkException();
        }
        if (!$objectType->validateOptions() || !$objectType->validatePermissions()) {
            throw new PermissionDeniedException();
        }

        $action->loadAdditionalParameters($job['additionalParameters']);
        $exporter = $action->getExporter();

        return new Response(
            $exporter->export($this->getUsers($action, $job['objectIDs'])),
            200,
            [
                'content-type' => $exporter->getMimeType() . '; charset=UTF-8',
                'content-disposition' => \sprintf('attachment; filename="%s"', $exporter->getFilename()),
            ]
        );
    }

    /**
     * @param list<int> $userIDs
     * @return \Generator<int, User>
     */
    private function getUsers(ExportMailAddressUserBulkProcessingAction $action, array $userIDs): \Generator
    {
        foreach (\array_chunk($userIDs, self::BATCH_SIZE) as $batch) {
            $userList = $action->getObjectList();
            $userList->setObjectIDs($batch);
            $userList->readObjects();

            foreach ($userList as $user) {
                yield $user;
            }
        }
    }
}
