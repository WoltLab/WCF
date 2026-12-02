/**
 * Handles the overview of the effective permissions of a user: Editing the
 * values of a permission for the user's groups and filtering the list of
 * permissions by a search term.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 */

import { dialogFactory } from "WoltLabSuite/Core/Component/Dialog";
import { showDefaultSuccessSnackbar } from "WoltLabSuite/Core/Component/Snackbar";
import DomChangeListener from "WoltLabSuite/Core/Dom/Change/Listener";
import DomUtil from "WoltLabSuite/Core/Dom/Util";
import { touch as isTouch } from "WoltLabSuite/Core/Environment";

type EditResult = {
  items: Record<string, string>;
};

const searchingClassName = "userPermissionList--searching";

async function editPermission(container: HTMLElement, endpoint: string): Promise<void> {
  const { ok, result } = await dialogFactory().usingFormBuilder().fromEndpoint<EditResult>(endpoint);
  if (!ok) {
    return;
  }

  for (const [optionId, html] of Object.entries(result.items)) {
    const item = container.querySelector<HTMLElement>(`.userPermission[data-option-id="${optionId}"]`);
    if (item === null) {
      continue;
    }

    const fragment = DomUtil.createFragmentFromHtml(html);
    const newItem = fragment.firstElementChild as HTMLElement;
    newItem.hidden = item.hidden;
    item.replaceWith(newItem);
  }

  DomChangeListener.trigger();

  showDefaultSuccessSnackbar();
}

function getSearchText(item: HTMLElement): string {
  return [
    item.dataset.optionName!,
    item.querySelector(".userPermission__title")?.textContent ?? "",
    item.querySelector(".userPermission__description")?.textContent ?? "",
  ]
    .join(" ")
    .toLowerCase();
}

function resetFilter(content: HTMLElement, noResults: HTMLElement): void {
  content.classList.remove(searchingClassName);
  content
    .querySelectorAll<HTMLElement>(".userPermission, .userPermissionList__section, .userPermissionList__category")
    .forEach((element) => {
      element.hidden = false;
    });
  noResults.hidden = true;
}

function filter(content: HTMLElement, noResults: HTMLElement, searchTerm: string): void {
  const value = searchTerm.trim().toLowerCase();
  if (value === "") {
    resetFilter(content, noResults);
    return;
  }

  content.classList.add(searchingClassName);

  let hasMatches = false;
  content.querySelectorAll<HTMLElement>(".userPermission").forEach((item) => {
    const isMatch = getSearchText(item).includes(value);
    item.hidden = !isMatch;

    if (isMatch) {
      hasMatches = true;
    }
  });

  // Hide the sections and categories that do not contain any matches,
  // categories are nested, so the inner ones must be processed first.
  for (const selector of [".userPermissionList__section", ".userPermissionList__category"]) {
    Array.from(content.querySelectorAll<HTMLElement>(selector))
      .reverse()
      .forEach((element) => {
        element.hidden = element.querySelector(".userPermission:not([hidden])") === null;
      });
  }

  noResults.hidden = hasMatches;
}

function setupFilter(container: HTMLElement): void {
  const input = container.querySelector<HTMLInputElement>("#userPermissionListFilter")!;
  const content = container.querySelector<HTMLElement>(".userPermissionList__content")!;
  const noResults = container.querySelector<HTMLElement>(".userPermissionList__noResults")!;

  input.addEventListener("input", () => filter(content, noResults, input.value));
  input.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && input.value !== "") {
      event.preventDefault();

      input.value = "";
      resetFilter(content, noResults);
    }
  });

  if (!isTouch()) {
    input.focus();
  }
}

export function setup(container: HTMLElement): void {
  container.addEventListener("click", (event) => {
    const button = (event.target as HTMLElement).closest<HTMLButtonElement>(".userPermission__edit");
    if (button === null) {
      return;
    }

    event.preventDefault();

    void editPermission(container, button.dataset.endpoint!);
  });

  setupFilter(container);
}
