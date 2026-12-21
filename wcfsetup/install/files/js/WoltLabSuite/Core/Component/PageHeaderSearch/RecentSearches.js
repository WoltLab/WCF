/**
 * Remembers the recent searches of a member in the browser. Nothing is sent to the server.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 * @woltlabExcludeBundle tiny
 */
define(["require", "exports", "tslib", "WoltLabSuite/Core/Core", "WoltLabSuite/Core/User"], function (require, exports, tslib_1, Core_1, User_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.isEnabled = isEnabled;
    exports.list = list;
    exports.add = add;
    exports.remove = remove;
    exports.clear = clear;
    User_1 = tslib_1.__importDefault(User_1);
    const LIMIT = 6;
    function getKey() {
        return `${(0, Core_1.getStoragePrefix)()}pageHeaderSearch-recent-${User_1.default.userId}`;
    }
    function read() {
        try {
            const value = window.localStorage.getItem(getKey());
            if (value === null) {
                return [];
            }
            const stored = JSON.parse(value);
            if (!Array.isArray(stored)) {
                return [];
            }
            return stored.filter((item) => typeof item === "string" && item !== "");
        }
        catch {
            return [];
        }
    }
    function write(items) {
        try {
            if (items.length === 0) {
                window.localStorage.removeItem(getKey());
            }
            else {
                window.localStorage.setItem(getKey(), JSON.stringify(items));
            }
        }
        catch {
            // The storage is unavailable or full, the history is a convenience only.
        }
    }
    /**
     * Guests have no history.
     */
    function isEnabled() {
        return User_1.default.userId !== 0;
    }
    function list() {
        if (!isEnabled()) {
            return [];
        }
        return read();
    }
    function add(query) {
        query = query.trim();
        if (!isEnabled() || query === "") {
            return;
        }
        const lowerCase = query.toLowerCase();
        const items = read().filter((item) => item.toLowerCase() !== lowerCase);
        items.unshift(query);
        write(items.slice(0, LIMIT));
    }
    function remove(query) {
        if (!isEnabled()) {
            return;
        }
        write(read().filter((item) => item !== query));
    }
    function clear() {
        if (!isEnabled()) {
            return;
        }
        write([]);
    }
});
