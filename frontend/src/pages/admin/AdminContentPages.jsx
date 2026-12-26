import { useEffect } from "react";
import { Link } from "react-router-dom";
import AdminList from "../../components/admin/AdminList.jsx";
import RessourceIcon from "../../components/ressources/RessourceIcon.jsx";
import { adminApi } from "../../api/admin.js";
import { fullName, groupFiliereLabel } from "../../utils/labels.js";
import { eventType, rangeLabel } from "../../utils/evenements.js";

const dateFr = (iso) => new Date(iso).toLocaleDateString("fr-FR", { day: "numeric", month: "short", year: "numeric", hour: "2-digit", minute: "2-digit" });
const author = (a) => (a ? <Link to={`/etudiants/${a.id}`}>{fullName(a)}</Link> : <em className="adm-muted">Ancien membre</em>);
const useTitle = (t) => useEffect(() => void (document.title = `StudyConnect – Administration · ${t}`), [t]);

const fetchGroups = (p, o) => adminApi.groups(p, o);
const fetchRessources = (p, o) => adminApi.ressources(p, o);
const fetchEvents = (p, o) => adminApi.events(p, o);
const fetchMessages = (p, o) => adminApi.messages(p, o);
const fetchComments = (p, o) => adminApi.comments(p, o);

export function AdminGroupsPage() {
  useTitle("Groupes");
  return (
    <AdminList
      title="Groupes"
      intro="Supprimer un groupe supprime aussi ses messages, ressources (et fichiers) et événements ; ses membres sont prévenus."
      fetcher={fetchGroups}
      searchPlaceholder="Nom, description ou tag…"
      columns={[
        { key: "nom", label: "Groupe", render: (g) => <Link to={`/groupes/${g.id}`} className="adm-strong">{g.nom}</Link> },
        { key: "filiere", label: "Filière", render: (g) => groupFiliereLabel(g.filiere) },
        { key: "membres", label: "Membres", render: (g) => `${g.membres}/${g.quota}` },
        { key: "contenu", label: "Contenu", render: (g) => `${g.messages} messages · ${g.ressources} ressources` },
        { key: "createur", label: "Créé par", render: (g) => author(g.createur) },
      ]}
      onDelete={(g) => adminApi.deleteGroup(g.id)}
      confirmText={(g) => `Supprimer « ${g.nom} » (${g.membres} membres, ${g.messages} messages, ${g.ressources} ressources) ? Cette action est définitive.`}
    />
  );
}

export function AdminRessourcesPage() {
  useTitle("Ressources");
  return (
    <AdminList
      title="Ressources"
      intro="Documents et liens de tous les groupes. Supprimer une ressource supprime aussi son fichier."
      fetcher={fetchRessources}
      searchPlaceholder="Titre, tag ou groupe…"
      columns={[
        {
          key: "titre",
          label: "Ressource",
          render: (r) => (
            <span className="adm-person">
              <RessourceIcon ressource={r} size={32} />
              <span>
                <Link to={`/ressources/${r.id}`} className="adm-strong">
                  {r.titre}
                </Link>
                <small>{r.fichier ? r.fichier.nom : r.url}</small>
              </span>
            </span>
          ),
        },
        { key: "groupe", label: "Groupe", render: (r) => r.groupe.nom },
        { key: "auteur", label: "Auteur", render: (r) => author(r.auteur) },
        { key: "stats", label: "Likes / comm.", render: (r) => `${r.likes} / ${r.commentaires}` },
        { key: "date", label: "Partagée le", render: (r) => dateFr(r.createdAt) },
      ]}
      onDelete={(r) => adminApi.deleteRessource(r.id)}
      confirmText={(r) => `Supprimer « ${r.titre} » (groupe ${r.groupe.nom}) et ses commentaires ?`}
    />
  );
}

export function AdminEventsPage() {
  useTitle("Événements");
  return (
    <AdminList
      title="Événements"
      intro="Supprimer un événement à venir prévient ses participants et le retire de leur Google Agenda."
      fetcher={fetchEvents}
      searchPlaceholder="Titre, description ou lieu…"
      filters={[{ key: "periode", label: "Période", options: [["", "Tous"], ["a_venir", "À venir"], ["passes", "Passés"]] }]}
      columns={[
        {
          key: "titre",
          label: "Événement",
          render: (e) => {
            const t = eventType(e.type);
            return (
              <span>
                <em className="adm-pill" style={{ background: t.bg, color: t.color }}>
                  {t.label}
                </em>{" "}
                <Link to={`/evenements/${e.id}`} className="adm-strong">
                  {e.titre}
                </Link>
              </span>
            );
          },
        },
        { key: "quand", label: "Quand", render: (e) => <span className={e.termine ? "adm-muted" : ""}>{rangeLabel(e.debut, e.fin)}</span> },
        { key: "groupe", label: "Groupe", render: (e) => e.groupe?.nom ?? "Public" },
        { key: "places", label: "Participants", render: (e) => `${e.participants}${e.capacite ? ` / ${e.capacite}` : ""}` },
        { key: "createur", label: "Organisateur", render: (e) => author(e.createur) },
      ]}
      onDelete={(e) => adminApi.deleteEvent(e.id)}
      confirmText={(e) => `Supprimer « ${e.titre} » ? ${e.termine ? "" : `Les ${e.participants} participant(s) seront prévenus.`}`}
    />
  );
}

export function AdminMessagesPage() {
  useTitle("Messages");
  return (
    <AdminList
      title="Messages des discussions"
      intro="Les plus récents d’abord. Un message supprimé disparaît aussi en direct des discussions ouvertes."
      fetcher={fetchMessages}
      searchPlaceholder="Rechercher dans les messages…"
      columns={[
        { key: "contenu", label: "Message", render: (m) => <span className="adm-text">{m.contenu}</span> },
        { key: "groupe", label: "Groupe", render: (m) => <Link to={`/groupes/${m.groupe.id}/discussion`}>{m.groupe.nom}</Link> },
        { key: "auteur", label: "Auteur", render: (m) => author(m.auteur) },
        { key: "date", label: "Envoyé le", render: (m) => dateFr(m.createdAt) },
      ]}
      onDelete={(m) => adminApi.deleteMessage(m.id)}
      confirmText={(m) => `Supprimer ce message de ${m.auteur ? fullName(m.auteur) : "Ancien membre"} dans « ${m.groupe.nom} » ?`}
    />
  );
}

export function AdminCommentsPage() {
  useTitle("Commentaires");
  return (
    <AdminList
      title="Commentaires"
      intro="Commentaires laissés sur les ressources."
      fetcher={fetchComments}
      searchPlaceholder="Rechercher dans les commentaires…"
      columns={[
        { key: "contenu", label: "Commentaire", render: (c) => <span className="adm-text">{c.contenu}</span> },
        { key: "ressource", label: "Ressource", render: (c) => <Link to={`/ressources/${c.ressource.id}`}>{c.ressource.titre}</Link> },
        { key: "auteur", label: "Auteur", render: (c) => author(c.auteur) },
        { key: "date", label: "Publié le", render: (c) => dateFr(c.createdAt) },
      ]}
      onDelete={(c) => adminApi.deleteComment(c.id)}
      confirmText={(c) => `Supprimer ce commentaire sur « ${c.ressource.titre} » ?`}
    />
  );
}
