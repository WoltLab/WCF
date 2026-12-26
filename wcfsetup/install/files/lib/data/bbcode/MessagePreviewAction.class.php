<?php

namespace wcf\data\bbcode;

use wcf\data\object\type\ObjectTypeCache;
use wcf\system\bbcode\BBCodeHandler;
use wcf\system\exception\UserInputException;
use wcf\system\html\input\HtmlInputProcessor;
use wcf\system\html\output\HtmlOutputProcessor;
use wcf\system\message\embedded\object\MessageEmbeddedObjectManager;
use wcf\system\WCF;

/**
 * Provides a default message preview action.
 *
 * @author  Alexander Ebert
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @deprecated 6.3 use the RPC endpoint `wcf\system\endpoint\controller\core\messages\RenderMessagePreview` instead
 */
class MessagePreviewAction extends BBCodeAction
{
    /**
     * @inheritDoc
     */
    protected $allowGuestAccess = ['getMessagePreview'];

    /**
     * Validates parameters for message preview.
     *
     * @return void
     */
    public function validateGetMessagePreview()
    {
        $this->readString('message', false, 'data');
        $this->readString('messageObjectType');
        $this->readInteger('messageObjectID', true);

        $objectTypeID = ObjectTypeCache::getInstance()->getObjectTypeIDByName(
            'com.woltlab.wcf.message',
            $this->parameters['messageObjectType']
        );
        if ($objectTypeID === null) {
            throw new UserInputException('messageObjectType');
        }
    }

    /**
     * Returns a rendered message preview.
     *
     * @return array{message: string, raw: string}
     * @throws UserInputException
     */
    public function getMessagePreview()
    {
        // set disallowed bbcodes first to ensure proper parsing
        $disallowedBBCodesPermission = $this->parameters['disallowedBBCodesPermission'] ?? 'user.message.disallowedBBCodes';
        if ($disallowedBBCodesPermission !== '') {
            BBCodeHandler::getInstance()->setDisallowedBBCodesFor(
                $disallowedBBCodesPermission,
                $this->parameters['messageObjectType']
            );
        }

        $htmlInputProcessor = new HtmlInputProcessor();
        $htmlInputProcessor->process(
            $this->parameters['data']['message'],
            $this->parameters['messageObjectType'],
            $this->parameters['messageObjectID']
        );

        // check if disallowed bbcode are used
        if ($disallowedBBCodesPermission !== '') {
            $disallowedBBCodes = $htmlInputProcessor->validate();
            if ($disallowedBBCodes !== []) {
                throw new UserInputException(
                    'message',
                    WCF::getLanguage()->getDynamicVariable('wcf.message.error.disallowedBBCodes', [
                        'disallowedBBCodes' => $disallowedBBCodes,
                    ])
                );
            }
        }

        MessageEmbeddedObjectManager::getInstance()->registerTemporaryMessage($htmlInputProcessor);

        $htmlOutputProcessor = new HtmlOutputProcessor();
        $htmlOutputProcessor->process(
            $htmlInputProcessor->getHtml(),
            $this->parameters['messageObjectType'],
            $this->parameters['messageObjectID']
        );

        return [
            'message' => $htmlOutputProcessor->getHtml(),
            'raw' => $htmlInputProcessor->getHtml(),
        ];
    }
}
