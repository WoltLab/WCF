/**
 * Handles the simple ACL input that grants or denies access to selected users
 * and user groups.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 * @woltlabExcludeBundle all
 */

import { getPhrase } from "WoltLabSuite/Core/Language";
import DomChangeListener from "WoltLabSuite/Core/Dom/Change/Listener";
import UiUserSearchInput from "WoltLabSuite/Core/Ui/User/Search/Input";

function getElement<T extends HTMLElement>(id: string): T {
  const element = document.getElementById(id);
  if (element === null) {
    throw new Error(`Unable to find the element '${id}'.`);
  }

  return element as T;
}

function createChip(type: string, label: string, objectId: string, inputName: string): HTMLLIElement {
  const icon = document.createElement("fa-icon");
  icon.setIcon(type === "group" ? "users" : "user");

  const labelElement = document.createElement("span");
  labelElement.classList.add("aclChip__label");
  labelElement.textContent = label;

  const removeIcon = document.createElement("fa-icon");
  removeIcon.setIcon("xmark");

  const removeButton = document.createElement("button");
  removeButton.type = "button";
  removeButton.classList.add("aclChip__remove", "jsTooltip");
  removeButton.title = getPhrase("wcf.acl.access.remove", { label });
  removeButton.append(removeIcon);

  const input = document.createElement("input");
  input.type = "hidden";
  input.name = `${inputName}[${type}][]`;
  input.value = objectId;

  const chip = document.createElement("li");
  chip.classList.add("aclChip");
  chip.append(icon, labelElement, removeButton, input);

  return chip;
}

export function setup(prefix = "", inputName = "aclValues"): void {
  const container = getElement(`${prefix}aclInputContainer`);
  const allowAll = getElement<HTMLInputElement>(`${prefix}aclAllowAll`);
  const denySelected = document.getElementById(`${prefix}aclDenySelected`) as HTMLInputElement | null;
  const invertPermissions = document.getElementById(`${prefix}invertPermissions`) as HTMLInputElement | null;
  const searchLabel = getElement(`${prefix}aclSearchInputLabel`);
  const list = getElement<HTMLUListElement>(`${prefix}aclAccessList`);
  const searchField = getElement<HTMLInputElement>(`${prefix}aclSearchInput`);

  allowAll.closest(".aclChoice")!.addEventListener("change", () => {
    container.hidden = allowAll.checked;

    const invert = denySelected?.checked === true;
    if (invertPermissions !== null) {
      invertPermissions.value = invert ? "1" : "0";
    }

    searchLabel.textContent = getPhrase(invert ? "wcf.acl.access.denied" : "wcf.acl.access.granted");
  });

  const searchInput = new UiUserSearchInput(searchField, {
    callbackSelect(item: HTMLLIElement) {
      const { type, label, objectId } = item.dataset as { type: string; label: string; objectId: string };
      const chip = createChip(type, label, objectId, inputName);

      // User groups are listed before users.
      const firstUser = list.querySelector('fa-icon[name="user"]')?.closest("li");
      if (firstUser) {
        firstUser.before(chip);
      } else {
        list.append(chip);
      }

      searchInput.addExcludedSearchValues(label);
      DomChangeListener.trigger();

      return false;
    },
    includeUserGroups: true,
    excludedSearchValues: Array.from(list.querySelectorAll(".aclChip__label"), (label) => label.textContent),
    preventSubmit: true,
  });

  list.addEventListener("click", (event) => {
    const removeButton = (event.target as HTMLElement).closest(".aclChip__remove");
    if (removeButton === null) {
      return;
    }

    const chip = removeButton.closest(".aclChip")!;
    searchInput.removeExcludedSearchValues(chip.querySelector(".aclChip__label")!.textContent);
    chip.remove();

    // The removed button had the focus.
    searchField.focus();
  });

  DomChangeListener.trigger();
}
