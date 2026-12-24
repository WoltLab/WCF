/**
 * Suggestions for page object ids with external response data processing.
 *
 * @author  Alexander Ebert
 * @copyright  2001-2019 WoltLab GmbH
 * @license  GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @woltlabExcludeBundle all
 */
define(["require", "exports", "tslib", "../../Search/Input", "../../../Api/Pages/SearchPageObjects"], function (require, exports, tslib_1, Input_1, SearchPageObjects_1) {
    "use strict";
    Input_1 = tslib_1.__importDefault(Input_1);
    class UiPageSearchInput extends Input_1.default {
        callbackSuccess;
        pageId = 0;
        searchCounter = 0;
        constructor(element, options) {
            if (typeof options.callbackSuccess !== "function") {
                throw new Error("Expected a valid callback function for 'callbackSuccess'.");
            }
            super(element, options);
            this.callbackSuccess = options.callbackSuccess;
        }
        /**
         * Sets the target page id.
         */
        setPageId(pageId) {
            this.pageId = pageId;
            // Discard the results of a pending request for the previous page.
            this.searchCounter++;
        }
        search(value) {
            void this.searchObjects(value);
        }
        async searchObjects(value) {
            const searchId = ++this.searchCounter;
            const objects = await (0, SearchPageObjects_1.searchPageObjects)(this.pageId, value);
            // A newer search has been started in the meantime.
            if (searchId !== this.searchCounter) {
                return;
            }
            this.callbackSuccess(objects);
        }
    }
    return UiPageSearchInput;
});
