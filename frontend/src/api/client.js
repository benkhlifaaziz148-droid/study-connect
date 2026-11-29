import axios from "axios";
import { clearToken, getToken } from "./session.js";

/**
 * Shared Axios instance for the Symfony API.
 * In Docker the API is served on the same origin under /api (see docker/nginx/default.conf).
 */
const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL || "/api",
  headers: { Accept: "application/json" },
});

// Inject the JWT into every request, unless the call already sets its own Authorization header.
api.interceptors.request.use((config) => {
  const token = getToken();
  if (token && !config.headers.Authorization) {
    config.headers.Authorization = `Bearer ${token}`;
  }
  return config;
});

// Expired / invalid token on a protected call → forget it and go back to the login page.
api.interceptors.response.use(
  (response) => response,
  (error) => {
    const url = error.config?.url ?? "";
    const isAuthCall = ["/login", "/register", "/forgot-password", "/reset-password"].some((p) => url.endsWith(p));
    if (error.response?.status === 401 && !isAuthCall && getToken()) {
      clearToken();
      window.location.assign("/connexion?expired=1");
    }
    return Promise.reject(error);
  },
);

/**
 * Turns an API error into { status, message, fields } where fields maps a form field
 * name to its first error message (from the "violations" list sent by Symfony).
 */
export function parseApiError(error) {
  const data = error?.response?.data;
  const fields = {};
  for (const v of data?.violations ?? []) {
    if (v.propertyPath && !fields[v.propertyPath]) fields[v.propertyPath] = v.title;
  }
  let message = data?.message;
  if (!error?.response) message = "Impossible de joindre le serveur. Vérifiez votre connexion.";
  return { status: error?.response?.status, message: message || "Une erreur est survenue.", fields };
}

export default api;
