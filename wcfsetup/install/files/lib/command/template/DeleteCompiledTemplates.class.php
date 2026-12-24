<?php

namespace wcf\command\template;

use wcf\system\template\TemplateEngine;

/**
 * Deletes all compiled templates, must be used after the file of a template has
 * been moved or deleted.
 *
 * The template engine compares modification times only and therefore does not
 * notice that an older file is used instead. The outdated source can be part of
 * any other compiled template, because template groups inherit templates from
 * their parent and included templates are inlined, including shared templates
 * in the ACP.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class DeleteCompiledTemplates
{
    public function __invoke(): void
    {
        TemplateEngine::deleteCompiledTemplates();
        TemplateEngine::deleteCompiledTemplates(\WCF_DIR . 'acp/templates/compiled/');
    }
}
