/**
 * Renders the preview of a message.
 *
 * @author  Marcel Werk
 * @copyright  2001-2026 WoltLab GmbH
 * @license  GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 */
define(["require", "exports", "WoltLabSuite/Core/Ajax/Backend", "WoltLabSuite/Core/Api/Result"], function (require, exports, Backend_1, Result_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.renderMessagePreview = renderMessagePreview;
    async function renderMessagePreview(message, objectType, objectID) {
        const url = new URL(`${window.WSC_RPC_API_URL}core/messages/preview`);
        let response;
        try {
            response = (await (0, Backend_1.prepareRequest)(url).post({ message, objectType, objectID }).fetchAsJson());
        }
        catch (e) {
            return (0, Result_1.apiResultFromError)(e);
        }
        return (0, Result_1.apiResultFromValue)(response);
    }
});
