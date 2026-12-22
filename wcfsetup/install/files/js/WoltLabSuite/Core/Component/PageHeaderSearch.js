/**
 * Opens the search of the `system_pageHeader` in place of the main menu.
 *
 * The panel below the field (scopes, suggestions, results and the submission) is handled
 * by `Component/PageHeaderSearch/Panel`, which listens to the `pageHeaderSearch:open` and
 * `pageHeaderSearch:close` events of `#pageHeaderSearch`.
 *
 * @author    Alexander Ebert
 * @copyright 2001-2026 WoltLab GmbH
 * @license   GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since     6.3
 */
define(["require", "exports", "tslib", "../Ui/CloseOverlay"], function (require, exports, tslib_1, CloseOverlay_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.setup = setup;
    CloseOverlay_1 = tslib_1.__importStar(CloseOverlay_1);
    let header;
    let search;
    let input;
    let button;
    function isOpen() {
        return header.classList.contains("searchBarOpen");
    }
    /**
     * The panel may use the space below the header, which differs between the layouts and
     * shrinks when the virtual keyboard opens.
     */
    function updatePanelMaxHeight() {
        const bottom = header.getBoundingClientRect().bottom;
        search.style.setProperty("--pageHeaderSearchPanelMaxHeight", `${Math.max(window.innerHeight - bottom, 200)}px`);
    }
    function open() {
        if (isOpen()) {
            return;
        }
        CloseOverlay_1.default.execute(CloseOverlay_1.Origin.Search);
        header.classList.add("searchBarOpen");
        button.setAttribute("aria-expanded", "true");
        button.querySelector("fa-icon").setIcon("xmark");
        updatePanelMaxHeight();
        input.focus();
        input.setSelectionRange(input.value.length, input.value.length);
        search.dispatchEvent(new CustomEvent("pageHeaderSearch:open"));
    }
    function close(returnFocus) {
        if (!isOpen()) {
            return;
        }
        header.classList.remove("searchBarOpen");
        button.setAttribute("aria-expanded", "false");
        button.querySelector("fa-icon").setIcon("magnifying-glass");
        search.dispatchEvent(new CustomEvent("pageHeaderSearch:close"));
        if (returnFocus) {
            button.focus();
        }
    }
    function setup() {
        const element = document.getElementById("pageHeaderSearch");
        if (element === null) {
            return;
        }
        search = element;
        header = document.getElementById("pageHeader");
        input = document.getElementById("pageHeaderSearchInput");
        button = document.getElementById("userPanelSearchButton");
        button.addEventListener("click", (event) => {
            event.preventDefault();
            if (isOpen()) {
                close(true);
            }
            else {
                open();
            }
        });
        // The link has the role of a button, which is activated by the space key too.
        button.addEventListener("keydown", (event) => {
            if (event.key === " ") {
                event.preventDefault();
                button.click();
            }
        });
        // The panel handles Escape first, e.g. to leave the list of options.
        search.addEventListener("keydown", (event) => {
            if (event.key !== "Escape" || event.defaultPrevented) {
                return;
            }
            event.preventDefault();
            close(true);
        });
        // `UiCloseOverlay` does not expose the target of a click, which is needed to spare the search itself.
        document.addEventListener("click", (event) => {
            if (!isOpen()) {
                return;
            }
            const target = event.target;
            if (!(target instanceof Node) || !target.isConnected) {
                return;
            }
            if (search.contains(target) || button.contains(target)) {
                return;
            }
            close(false);
        });
        window.addEventListener("resize", () => {
            if (isOpen()) {
                updatePanelMaxHeight();
            }
        });
        CloseOverlay_1.default.add("WoltLabSuite/Core/Component/PageHeaderSearch", (origin) => {
            if (origin === CloseOverlay_1.Origin.Document || origin === CloseOverlay_1.Origin.Search) {
                return;
            }
            close(false);
        });
    }
});
