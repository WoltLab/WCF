<?php

namespace wcf\command\page;

use wcf\data\page\Page;
use wcf\system\WCF;

/**
 * Creates or updates the template file of a page of the type `tpl`.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class WritePageTemplate
{
    public function __construct(
        private readonly Page $page,
        private readonly ?int $languageID,
        private readonly string $content,
    ) {}

    public function __invoke(): void
    {
        $filename = \WCF_DIR . 'templates/' . $this->page->getTplName($this->languageID) . '.tpl';
        \file_put_contents($filename, $this->content);
        WCF::resetZendOpcache($filename);
    }
}
