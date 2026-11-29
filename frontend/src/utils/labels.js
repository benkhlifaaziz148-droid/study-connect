/** Display helpers shared by the profile pages and the app shell. */

export const FILIERES = [
  { value: "DSI", label: "DSI" },
  { value: "SEM", label: "SEM" },
  { value: "RESEAU", label: "Réseau" },
  { value: "MPDAM", label: "MPDAM" },
  { value: "BI", label: "BI" },
  { value: "IDERIA", label: "IDERIA" },
];

export const ANNEES = ["L1", "L2", "L3", "M1", "M2"].map((a) => ({ value: a, label: a }));

export const filiereLabel = (value) => FILIERES.find((f) => f.value === value)?.label ?? value;

export const fullName = (e) => (e ? `${e.prenom} ${e.nom}` : "");

export const initials = (e) => (e ? `${e.prenom?.[0] ?? ""}${e.nom?.[0] ?? ""}`.toUpperCase() : "");

const capitalize = (s) => s.charAt(0).toUpperCase() + s.slice(1);

/** "Samedi 28 novembre 2026" */
export const longDate = (date = new Date()) =>
  capitalize(date.toLocaleDateString("fr-FR", { weekday: "long", day: "numeric", month: "long", year: "numeric" }));

/** "novembre 2026" (for "Membre depuis …") */
export const monthYear = (iso) =>
  iso ? new Date(iso).toLocaleDateString("fr-FR", { month: "long", year: "numeric" }) : "";

/** Group filière: null means "Toutes filières". */
export const groupFiliereLabel = (value) => (value ? filiereLabel(value) : "Toutes filières");

/** "il y a 2 h", "hier", "12 oct." */
export function relativeDate(iso) {
  if (!iso) return "";
  const date = new Date(iso);
  const minutes = Math.round((Date.now() - date.getTime()) / 60000);
  if (minutes < 1) return "à l’instant";
  if (minutes < 60) return `il y a ${minutes} min`;
  const hours = Math.round(minutes / 60);
  if (hours < 24) return `il y a ${hours} h`;
  if (hours < 48) return "hier";
  return date.toLocaleDateString("fr-FR", { day: "numeric", month: "short" });
}

/** Accent colors used for group icons/dots, picked from the id so a group keeps its color. */
const GROUP_COLORS = ["#f08a5d", "#2bb3a3", "#4caf72", "#7b6cf6", "#e0a91b", "#e05d8a"];
export const groupColor = (id) => GROUP_COLORS[(Number(id) || 0) % GROUP_COLORS.length];
