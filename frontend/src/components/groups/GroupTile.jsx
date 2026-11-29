import { Link } from "react-router-dom";
import MemberDots from "./MemberDots.jsx";
import { groupFiliereLabel } from "../../utils/labels.js";
import "./GroupTile.css";

/**
 * Group card (Bootstrap 5 .card) for the groups page: filière, status, name, "2/4", tags, action.
 * onJoin(group) is called by "Rejoindre"; `busy` disables the button while the request runs.
 */
export default function GroupTile({ group, onJoin, busy = false }) {
  const full = group.statut === "complet";

  return (
    <article className="card gtile h-100">
      <div className="card-body d-flex flex-column">
        <div className="gtile__top">
          <span className="gtile__filiere">{groupFiliereLabel(group.filiere)}</span>
          <span className={`gtile__status ${full ? "is-full" : ""}`}>
            <i aria-hidden="true" /> {full ? "Complet" : "Ouvert"}
          </span>
        </div>

        <h3 className="gtile__title">
          <Link to={`/groupes/${group.id}`} className="stretched-link">
            {group.nom}
          </Link>
        </h3>
        {group.description && <p className="gtile__desc">{group.description}</p>}

        {group.tags.length > 0 && (
          <ul className="gtile__tags">
            {group.tags.map((t) => (
              <li key={t}>#{t}</li>
            ))}
          </ul>
        )}

        <div className="gtile__bottom">
          <MemberDots membres={group.membres} quota={group.quota} />

          {/* position-relative + z-index: clickable above the card's stretched link */}
          {group.estMembre ? (
            <span className="gtile__badge">{group.estAdmin ? "Admin" : "Membre"}</span>
          ) : full ? (
            <span className="gtile__badge is-muted">Complet</span>
          ) : (
            <button type="button" className="btn gtile__join" onClick={() => onJoin(group)} disabled={busy}>
              {busy && <span className="spinner-border spinner-border-sm me-1" aria-hidden="true" />}
              Rejoindre
            </button>
          )}
        </div>
      </div>
    </article>
  );
}
