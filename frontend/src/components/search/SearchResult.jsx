import Avatar from "../profile/Avatar.jsx";
import RessourceIcon from "../ressources/RessourceIcon.jsx";
import { UsersIcon } from "../Icons.jsx";
import { filiereLabel, groupColor, groupFiliereLabel } from "../../utils/labels.js";
import { eventType, rangeLabel } from "../../utils/evenements.js";

export const SECTIONS = {
  groupes: "Groupes",
  ressources: "Ressources",
  etudiants: "Étudiants",
  evenements: "Événements",
};

/** Bold the parts of `text` that match a word of the query. */
export function Highlight({ text, query }) {
  const words = (query ?? "")
    .trim()
    .split(/\s+/)
    .filter((w) => w.length >= 2)
    .map((w) => w.replace(/[.*+?^${}()|[\]\\]/g, "\\$&"));
  if (!text || words.length === 0) return text ?? "";
  const parts = String(text).split(new RegExp(`(${words.join("|")})`, "gi"));
  return parts.map((part, i) => (i % 2 === 1 ? <mark key={i}>{part}</mark> : part));
}

/** Visual + two lines of text for one search result (dropdown and results page). */
export default function SearchResult({ result, query }) {
  const { section, item } = result;

  if (section === "groupes") {
    return (
      <>
        <span className="sres__visual" style={{ background: `${groupColor(item.id)}22`, color: groupColor(item.id) }} aria-hidden="true">
          <UsersIcon width={15} height={15} />
        </span>
        <span className="sres__text">
          <strong>
            <Highlight text={item.nom} query={query} />
          </strong>
          <small>
            {groupFiliereLabel(item.filiere)} · {item.membres}/{item.quota} membres{item.estMembre ? " · Membre" : item.statut === "complet" ? " · Complet" : ""}
          </small>
        </span>
      </>
    );
  }

  if (section === "ressources") {
    return (
      <>
        <RessourceIcon ressource={{ type: item.type, fichier: { extension: item.extension } }} size={34} />
        <span className="sres__text">
          <strong>
            <Highlight text={item.titre} query={query} />
          </strong>
          <small>
            {item.groupe.nom}
            {item.domaine ? ` · ${item.domaine}` : ""}
          </small>
        </span>
      </>
    );
  }

  if (section === "etudiants") {
    return (
      <>
        <Avatar etudiant={item} size={34} />
        <span className="sres__text">
          <strong>
            <Highlight text={`${item.prenom} ${item.nom}`} query={query} />
          </strong>
          <small>
            {item.annee} {filiereLabel(item.filiere)}
            {item.competences.length > 0 && (
              <>
                {" · "}
                <Highlight text={item.competences.join(", ")} query={query} />
              </>
            )}
          </small>
        </span>
      </>
    );
  }

  const t = eventType(item.type);
  const d = new Date(item.debut);
  return (
    <>
      <span className="sres__visual sres__date" style={{ background: t.bg, color: t.color }} aria-hidden="true">
        <strong>{d.getDate()}</strong>
        <small>{d.toLocaleDateString("fr-FR", { month: "short" }).replace(".", "")}</small>
      </span>
      <span className="sres__text">
        <strong>
          <Highlight text={item.titre} query={query} />
        </strong>
        <small>
          {rangeLabel(item.debut, item.fin)}
          {item.groupe ? ` · ${item.groupe.nom}` : " · Public"}
        </small>
      </span>
    </>
  );
}
