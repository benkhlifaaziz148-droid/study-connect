import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { MessageIcon, UsersIcon } from "../components/Icons.jsx";
import { listConversations } from "../api/chat.js";
import { parseApiError } from "../api/client.js";
import { useCurrentUser } from "../context/currentUser.js";
import { pollWhenNotLive } from "../utils/realtime.js";
import { groupColor, groupFiliereLabel, relativeDate } from "../utils/labels.js";
import "./MessagesPage.css";

/** /messages — the discussions of all my groups, most recent activity first. */
export default function MessagesPage() {
  const { user } = useCurrentUser();
  const [items, setItems] = useState(null);
  const [error, setError] = useState("");

  useEffect(() => {
    document.title = "StudyConnect – Messages";
    listConversations()
      .then(setItems)
      .catch((err) => setError(parseApiError(err).message));
    // This list has no real-time connection of its own.
    return pollWhenNotLive(() => listConversations().then(setItems, () => {}), () => false, 8000);
  }, []);

  return (
    <div className="inbox">
      <header className="inbox__head">
        <h1>Messages</h1>
        <p>Les discussions de vos groupes de travail.</p>
      </header>

      {error && <div className="alert alert-danger">{error}</div>}

      {!items && !error && (
        <p className="text-secondary small" role="status">
          <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />
          Chargement des discussions…
        </p>
      )}

      {items && items.length === 0 && (
        <div className="inbox__empty">
          <span aria-hidden="true">
            <MessageIcon width={22} height={22} />
          </span>
          <strong>Aucune discussion pour le moment</strong>
          <p>Chaque groupe a sa discussion : rejoignez un groupe pour échanger avec ses membres.</p>
          <Link to="/groupes" className="btn inbox__btn">
            Voir les groupes
          </Link>
        </div>
      )}

      {items && items.length > 0 && (
        <ul className="inbox__list">
          {items.map(({ groupe, dernierMessage: last }) => (
            <li key={groupe.id}>
              <Link to={`/groupes/${groupe.id}/discussion`} className="inbox__item">
                <span className="inbox__icon" style={{ background: `${groupColor(groupe.id)}22`, color: groupColor(groupe.id) }} aria-hidden="true">
                  <UsersIcon width={18} height={18} />
                </span>
                <span className="inbox__text">
                  <span className="inbox__top">
                    <strong>{groupe.nom}</strong>
                    {last && <time dateTime={last.createdAt}>{relativeDate(last.createdAt)}</time>}
                  </span>
                  <span className="inbox__preview">
                    {last ? (
                      <>
                        <b>{last.auteur ? (last.auteur.id === user.id ? "Vous" : last.auteur.prenom) : "Ancien membre"} :</b> {last.apercu}
                      </>
                    ) : (
                      <em>Aucun message — lancez la discussion</em>
                    )}
                  </span>
                  <span className="inbox__meta">
                    {groupFiliereLabel(groupe.filiere)} · {groupe.membres} membre{groupe.membres > 1 ? "s" : ""}
                  </span>
                </span>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
