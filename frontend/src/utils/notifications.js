import { CalendarIcon, FileIcon, MessageIcon, UsersIcon } from "../components/Icons.jsx";

/** Look of each notification category (icon + colors) and its label in the preferences. */
export const CATEGORIES = {
  messages: { label: "Messages", hint: "Nouveaux messages dans les discussions de mes groupes", icon: MessageIcon, color: "#2b4a9c", bg: "#e8eeff" },
  groupes: { label: "Groupes", hint: "Nouveaux membres, rôle d’administrateur, retrait, suppression", icon: UsersIcon, color: "#1f8a7a", bg: "#e2f5f2" },
  evenements: { label: "Événements", hint: "Nouveaux événements, inscriptions, modifications, annulations, rappels", icon: CalendarIcon, color: "#c2661b", bg: "#fdf0e3" },
  ressources: { label: "Ressources", hint: "Ressources partagées, likes et commentaires sur les miennes", icon: FileIcon, color: "#6b5bd6", bg: "#efecff" },
};

export const category = (key) => CATEGORIES[key] ?? CATEGORIES.groupes;
