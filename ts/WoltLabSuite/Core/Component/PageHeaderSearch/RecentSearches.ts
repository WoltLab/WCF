/**
 * Remembers the recent searches of a member in the browser. Nothing is sent to the server.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 * @woltlabExcludeBundle tiny
 */

import { getStoragePrefix } from "WoltLabSuite/Core/Core";
import User from "WoltLabSuite/Core/User";

const LIMIT = 6;

function getKey(): string {
  return `${getStoragePrefix()}pageHeaderSearch-recent-${User.userId}`;
}

function read(): string[] {
  try {
    const value = window.localStorage.getItem(getKey());
    if (value === null) {
      return [];
    }

    const stored: unknown = JSON.parse(value);
    if (!Array.isArray(stored)) {
      return [];
    }

    return stored.filter((item): item is string => typeof item === "string" && item !== "");
  } catch {
    return [];
  }
}

function write(items: string[]): void {
  try {
    if (items.length === 0) {
      window.localStorage.removeItem(getKey());
    } else {
      window.localStorage.setItem(getKey(), JSON.stringify(items));
    }
  } catch {
    // The storage is unavailable or full, the history is a convenience only.
  }
}

/**
 * Guests have no history.
 */
export function isEnabled(): boolean {
  return User.userId !== 0;
}

export function list(): string[] {
  if (!isEnabled()) {
    return [];
  }

  return read();
}

export function add(query: string): void {
  query = query.trim();
  if (!isEnabled() || query === "") {
    return;
  }

  const lowerCase = query.toLowerCase();
  const items = read().filter((item) => item.toLowerCase() !== lowerCase);
  items.unshift(query);

  write(items.slice(0, LIMIT));
}

export function remove(query: string): void {
  if (!isEnabled()) {
    return;
  }

  write(read().filter((item) => item !== query));
}

export function clear(): void {
  if (!isEnabled()) {
    return;
  }

  write([]);
}
