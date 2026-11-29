import { useCallback, useEffect, useMemo, useState } from "react";
import { useNavigate } from "react-router-dom";
import { fetchMe } from "../../api/auth.js";
import { listGroups } from "../../api/groups.js";
import { parseApiError } from "../../api/client.js";
import { clearToken } from "../../api/session.js";
import { CurrentUserContext } from "../../context/currentUser.js";
import "./CurrentUserProvider.css";

/**
 * Loads GET /api/me (and my groups for the sidebar) once, and shares them with every page after login.
 * Call refreshMyGroups() after joining / leaving / creating / deleting a group.
 */
export default function CurrentUserProvider({ children }) {
  const navigate = useNavigate();
  const [user, setUser] = useState(null);
  const [myGroups, setMyGroups] = useState([]);
  const [error, setError] = useState("");

  const refreshMyGroups = useCallback(async () => {
    try {
      const { items } = await listGroups({ mine: 1, limit: 50 });
      setMyGroups(items);
    } catch {
      /* the sidebar list is not critical */
    }
  }, []);

  useEffect(() => {
    let active = true;
    fetchMe()
      .then((me) => {
        if (!active) return;
        setUser(me);
        refreshMyGroups();
      })
      .catch((err) => active && setError(parseApiError(err).message));
    return () => {
      active = false;
    };
  }, [refreshMyGroups]);

  // seDeconnecter(): JWT is stateless → forget the token and go back to the login page.
  const logout = useCallback(() => {
    clearToken();
    navigate("/connexion", { replace: true });
  }, [navigate]);

  const value = useMemo(
    () => ({ user, setUser, logout, myGroups, refreshMyGroups }),
    [user, logout, myGroups, refreshMyGroups],
  );

  if (error) {
    return (
      <div className="app-boot">
        <div className="alert alert-danger mb-3">{error}</div>
        <button type="button" className="btn btn-outline-secondary btn-sm" onClick={logout}>
          Retour à la connexion
        </button>
      </div>
    );
  }

  if (!user) {
    return (
      <div className="app-boot" role="status">
        <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />
        Chargement…
      </div>
    );
  }

  return <CurrentUserContext.Provider value={value}>{children}</CurrentUserContext.Provider>;
}
