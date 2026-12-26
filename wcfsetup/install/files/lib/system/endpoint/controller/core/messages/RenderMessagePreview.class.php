<?php

namespace wcf\system\endpoint\controller\core\messages;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\data\object\type\ObjectTypeCache;
use wcf\http\Helper;
use wcf\system\bbcode\BBCodeHandler;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\PostRequest;
use wcf\system\exception\UserInputException;
use wcf\system\html\input\HtmlInputProcessor;
use wcf\system\html\output\HtmlOutputProcessor;
use wcf\system\message\embedded\object\MessageEmbeddedObjectManager;
use wcf\system\WCF;

/**
 * Renders the preview of a message.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
#[PostRequest('/core/messages/preview')]
final class RenderMessagePreview implements IController
{
    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        $parameters = Helper::mapApiParameters($request, RenderMessagePreviewParameters::class);

        $objectType = ObjectTypeCache::getInstance()->getObjectTypeByName(
            'com.woltlab.wcf.message',
            $parameters->objectType
        );
        if ($objectType === null) {
            throw new UserInputException('objectType');
        }

        // The disallowed BBCodes must be set first, because they affect the processing of the message.
        BBCodeHandler::getInstance()->setDisallowedBBCodesFor(
            $objectType->disallowedBBCodesPermission ?? 'user.message.disallowedBBCodes',
            $objectType->objectType
        );

        $htmlInputProcessor = new HtmlInputProcessor();
        $htmlInputProcessor->process(
            $parameters->message,
            $objectType->objectType,
            $parameters->objectID
        );

        $disallowedBBCodes = $htmlInputProcessor->validate();
        if ($disallowedBBCodes !== []) {
            throw new UserInputException(
                'message',
                WCF::getLanguage()->getDynamicVariable('wcf.message.error.disallowedBBCodes', [
                    'disallowedBBCodes' => $disallowedBBCodes,
                ])
            );
        }

        MessageEmbeddedObjectManager::getInstance()->registerTemporaryMessage($htmlInputProcessor);

        $htmlOutputProcessor = new HtmlOutputProcessor();
        $htmlOutputProcessor->process(
            $htmlInputProcessor->getHtml(),
            $objectType->objectType,
            $parameters->objectID
        );

        return new JsonResponse([
            'message' => $htmlOutputProcessor->getHtml(),
        ]);
    }
}

/** @internal */
final class RenderMessagePreviewParameters
{
    public function __construct(
        /** @var non-empty-string */
        public readonly string $message,
        /** @var non-empty-string */
        public readonly string $objectType,
        /** @var non-negative-int */
        public readonly int $objectID = 0,
    ) {}
}
