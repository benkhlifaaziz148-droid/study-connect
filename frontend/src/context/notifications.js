import { createContext, useContext } from "react";

/**
 * { items, nonLues, live, open(notification), markAllRead(), remove(id), refresh() }
 * — provided by NotificationsProvider for every page after login (bell, sidebar badge, page).
 */
export const NotificationsContext = createContext(null);

export function useNotifications() {
  const ctx = useContext(NotificationsContext);
  if (!ctx) throw new Error("useNotifications must be used inside <NotificationsProvider>");
  return ctx;
}
