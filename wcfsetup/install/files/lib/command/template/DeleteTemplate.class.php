<?php

namespace wcf\command\template;

use wcf\data\template\Template;
use wcf\data\template\TemplateBuilder;
use wcf\event\template\TemplateDeleted;
use wcf\event\template\TemplateDeleting;
use wcf\system\event\EventHandler;

/**
 * Deletes a customized template including its file.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class DeleteTemplate
{
    public function __construct(
        private readonly Template $template,
    ) {}

    public function __invoke(): void
    {
        // Fails before anything is deleted if this is a default template.
        $path = $this->template->getCustomizedPath();

        EventHandler::getInstance()->fire(new TemplateDeleting($this->template));

        TemplateBuilder::delete($this->template);

        if (\file_exists($path)) {
            \unlink($path);
        }

        new DeleteCompiledTemplates()();

        EventHandler::getInstance()->fire(new TemplateDeleted($this->template));
    }
}
