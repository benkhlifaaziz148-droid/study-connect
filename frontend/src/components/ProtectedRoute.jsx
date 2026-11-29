import { Navigate, useLocation } from "react-router-dom";
import { isLoggedIn } from "../api/session.js";

/** Pages that need a valid JWT. Without one → login page, then back here after login. */
export function ProtectedRoute({ children }) {
  const location = useLocation();
  if (!isLoggedIn()) {
    return <Navigate to="/connexion" replace state={{ from: location.pathname }} />;
  }
  return children;
}

/** Login / inscription: already logged in → go straight to the home page. */
export function GuestRoute({ children }) {
  return isLoggedIn() ? <Navigate to="/accueil" replace /> : children;
}
