/**
 * Provides a filter input to narrow down the list of projects.
 *
 * @author Alexander Ebert
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.0
 */

import { touch as isTouch } from "WoltLabSuite/Core/Environment";

const filterByName = document.getElementById("filterByName") as HTMLInputElement;
let tableBody: HTMLTableSectionElement;

/**
 * Reads the projects from the table, because the grid view replaces the rows
 * when the sorting changes.
 */
function getProjects(): Map<string, HTMLTableRowElement> {
  return new Map(
    Array.from(tableBody.rows).map((row) => {
      const name = row.querySelector(".gridView__column--title")!.textContent;

      return [name.trim().toLowerCase(), row];
    }),
  );
}

function filterProjects(): void {
  const value = filterByName.value.trim().toLowerCase();
  if (value === "") {
    resetFilter();
    return;
  }

  const projects = getProjects();
  let firstProject: HTMLTableRowElement | undefined = undefined;
  projects.forEach((row, name) => {
    if (name.includes(value)) {
      row.hidden = false;

      if (!firstProject) {
        firstProject = row;
      }
    } else {
      row.hidden = true;
    }
  });

  // Prefer exact matches when selecting packages.
  for (const [name, project] of projects) {
    if (name === value) {
      firstProject = project;
      break;
    }
  }

  if (firstProject) {
    highlightProject(firstProject);
  }
}

function resetFilter(): void {
  filterByName.value = "";
  getProjects().forEach((row) => {
    row.hidden = false;
    row.classList.remove("devtoolsProject--highlighted");
  });
}

function highlightProject(target: HTMLTableRowElement): void {
  getProjects().forEach((row) => {
    if (row === target) {
      row.classList.add("devtoolsProject--highlighted");
    } else {
      row.classList.remove("devtoolsProject--highlighted");
    }
  });
}

function syncHighlightedProject(): void {
  const row = getHighlightedProject();

  if (row) {
    const button = row.querySelector(".devtoolsProjectSync") as HTMLAnchorElement;
    button.click();
  }
}

function highlightPreviousProject(): void {
  const projects = getVisibleProjects();
  const current = getHighlightedProject();
  if (!current) {
    return;
  }

  let index = projects.indexOf(current) - 1;
  if (index < 0) {
    index = projects.length - 1;
  }

  highlightProject(projects[index]);
}

function highlightNextProject(): void {
  const projects = getVisibleProjects();
  const current = getHighlightedProject();
  if (!current) {
    return;
  }

  let index = projects.indexOf(current) + 1;
  if (index >= projects.length) {
    index = 0;
  }

  highlightProject(projects[index]);
}

function getVisibleProjects(): HTMLTableRowElement[] {
  return Array.from(getProjects().values()).filter((project) => project.hidden === false);
}

function getHighlightedProject(): HTMLTableRowElement | undefined {
  return Array.from(getProjects().values()).find((project) =>
    project.classList.contains("devtoolsProject--highlighted"),
  );
}

export function setup(tableId: string): void {
  tableBody = (document.getElementById(tableId) as HTMLTableElement).tBodies[0];

  filterByName.addEventListener("input", () => filterProjects());
  filterByName.addEventListener("keydown", (event) => {
    if (event.key === "ArrowDown") {
      event.preventDefault();

      highlightNextProject();
    }

    if (event.key === "ArrowUp") {
      event.preventDefault();

      highlightPreviousProject();
    }

    if (event.key === "Enter") {
      event.preventDefault();

      syncHighlightedProject();
    }

    if (event.key === "Escape") {
      event.preventDefault();

      resetFilter();
    }
  });

  // Changing the sorting replaces the rows, deleting a project removes its row.
  new MutationObserver(() => filterProjects()).observe(tableBody, { childList: true });

  if (!isTouch()) {
    filterByName.focus();
  }
}
