import { useState } from "react";
import { Link } from "react-router-dom";
import { CommentIcon, DownloadIcon, ExternalLinkIcon, HeartIcon } from "../Icons.jsx";
import { downloadRessource, setLike } from "../../api/ressources.js";
import { parseApiError } from "../../api/client.js";
import RessourceIcon from "./RessourceIcon.jsx";
import { formatSize } from "../../utils/files.js";
import { relativeDate } from "../../utils/labels.js";
import "./RessourceItem.css";

/**
 * One resource in a list: icon, title, "author in group, 2 h ago", tags, like, comments, download/open.
 * onTag(tag) makes tags clickable (filter); onChange(updated) receives the new like state.
 */
export default function RessourceItem({ ressource: r, onTag, onChange, showGroup = true, compact = false }) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  const toggleLike = async () => {
    const next = !r.aimeParMoi;
    // Optimistic: update at once, roll back on error.
    onChange?.({ ...r, aimeParMoi: next, likes: r.likes + (next ? 1 : -1) });
    try {
      const state = await setLike(r.id, next);
      onChange?.({ ...r, ...state });
    } catch (err) {
      onChange?.(r);
      setError(parseApiError(err).message);
    }
  };

  const download = async () => {
    setBusy(true);
    setError("");
    try {
      await downloadRessource(r);
    } catch (err) {
      setError(parseApiError(err).message || "Téléchargement impossible.");
    } finally {
      setBusy(false);
    }
  };

  const author = r.auteur ? r.auteur.prenom + " " + r.auteur.nom : "Ancien membre";

  return (
    <article className={`ritem ${compact ? "is-compact" : ""}`}>
      <RessourceIcon ressource={r} />
      <div className="ritem__body">
        <Link to={`/ressources/${r.id}`} className="ritem__title">
          {r.titre}
        </Link>
        <p className="ritem__meta">
          {author}
          {showGroup && (
            <>
              {" "}dans <Link to={`/groupes/${r.groupe.id}`}>{r.groupe.nom}</Link>
            </>
          )}
          , {relativeDate(r.createdAt)}
          {r.type === "DOCUMENT" && r.fichier && <> · {formatSize(r.fichier.taille)}</>}
          {r.type === "LIEN" && r.domaine && <> · {r.domaine}</>}
        </p>
        {!compact && r.tags.length > 0 && (
          <ul className="ritem__tags">
            {r.tags.map((t) => (
              <li key={t}>
                {onTag ? (
                  <button type="button" onClick={() => onTag(t)} title={`Voir les ressources #${t}`}>
                    #{t}
                  </button>
                ) : (
                  <span>#{t}</span>
                )}
              </li>
            ))}
          </ul>
        )}
        {error && <p className="ritem__error">{error}</p>}
      </div>

      <div className="ritem__actions">
        <button
          type="button"
          className={`ritem__stat ${r.aimeParMoi ? "is-liked" : ""}`}
          onClick={toggleLike}
          aria-pressed={r.aimeParMoi}
          aria-label={r.aimeParMoi ? "Ne plus aimer" : "J’aime"}
        >
          <HeartIcon filled={r.aimeParMoi} width={15} height={15} />
          {r.likes}
        </button>
        <Link to={`/ressources/${r.id}#commentaires`} className="ritem__stat" aria-label={`${r.commentaires} commentaire(s)`}>
          <CommentIcon width={15} height={15} />
          {r.commentaires}
        </Link>
        {r.type === "DOCUMENT" ? (
          <button type="button" className="ritem__main" onClick={download} disabled={busy} aria-label={`Télécharger ${r.fichier?.nom ?? ""}`}>
            {busy ? <span className="spinner-border spinner-border-sm" aria-hidden="true" /> : <DownloadIcon width={16} height={16} />}
          </button>
        ) : (
          <a className="ritem__main" href={r.url} target="_blank" rel="noopener noreferrer nofollow" aria-label={`Ouvrir ${r.domaine ?? "le lien"}`}>
            <ExternalLinkIcon width={16} height={16} />
          </a>
        )}
      </div>
    </article>
  );
}
