import { createContext, useContext } from "react";

/** { user, setUser, logout, myGroups, refreshMyGroups } — provided by CurrentUserProvider for every page after login. */
export const CurrentUserContext = createContext(null);

export function useCurrentUser() {
  const ctx = useContext(CurrentUserContext);
  if (!ctx) throw new Error("useCurrentUser must be used inside <CurrentUserProvider>");
  return ctx;
}
