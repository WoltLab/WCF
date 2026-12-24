/**
 * Searches for the objects that can be displayed by a page.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 * @woltlabExcludeBundle all
 */
define(["require", "exports", "WoltLabSuite/Core/Ajax/Backend", "../Result"], function (require, exports, Backend_1, Result_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.searchPageObjects = searchPageObjects;
    function searchPageObjects(pageId, query) {
        const url = new URL(`${window.WSC_RPC_API_URL}core/pages/${pageId}/objects`);
        url.searchParams.set("query", query);
        return (0, Result_1.fromInfallibleApiRequest)(() => {
            return (0, Backend_1.prepareRequest)(url.toString()).get().fetchAsJson();
        });
    }
});
