/**
 * Deletes the entries of the missing language item log whose language item exists by now.
 *
 * @author Alexander Ebert
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 * @woltlabExcludeBundle tiny
 */
define(["require", "exports", "WoltLabSuite/Core/Ajax/Backend", "../../Result"], function (require, exports, Backend_1, Result_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.deleteResolvedMissingLanguageItems = deleteResolvedMissingLanguageItems;
    async function deleteResolvedMissingLanguageItems() {
        await (0, Result_1.fromInfallibleApiRequest)(() => {
            return (0, Backend_1.prepareRequest)(`${window.WSC_RPC_API_URL}core/devtools/missing-language-items/delete-resolved`)
                .post()
                .fetchAsJson();
        });
    }
});
