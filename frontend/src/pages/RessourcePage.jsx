import { useEffect, useState } from "react";
import { Link, useNavigate, useParams } from "react-router-dom";
import RessourceIcon from "../components/ressources/RessourceIcon.jsx";
import Avatar from "../components/profile/Avatar.jsx";
import ConfirmModal from "../components/ConfirmModal.jsx";
import { DownloadIcon, ExternalLinkIcon, HeartIcon, SparklesIcon, TrashIcon } from "../components/Icons.jsx";
import { addComment, deleteComment, deleteRessource, downloadRessource, getRessource, setLike } from "../api/ressources.js";
import { parseApiError } from "../api/client.js";
import { formatSize } from "../utils/files.js";
import { fullName, relativeDate } from "../utils/labels.js";
import "./RessourcePage.css";

const COMMENT_MAX = 1000;
const ASSISTANT_FORMATS = ["pdf", "docx", "pptx"];

/** /ressources/:id — details, download/open, like, comments, deletion (author or group admin). */
export default function RessourcePage() {
  const { id } = useParams();
  const navigate = useNavigate();
  const [r, setR] = useState(null);
  const [loadError, setLoadError] = useState("");
  const [notice, setNotice] = useState(null);
  const [comment, setComment] = useState("");
  const [sending, setSending] = useState(false);
  const [downloading, setDownloading] = useState(false);
  const [confirm, setConfirm] = useState(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    let active = true;
    getRessource(id)
      .then((data) => active && setR(data))
      .catch((err) => {
        if (!active) return;
        const { status, message } = parseApiError(err);
        setLoadError(status === 404 ? "Cette ressource n’existe pas ou a été supprimée." : status === 403 ? "Cette ressource est réservée aux membres de son groupe." : message);
      });
    return () => {
      active = false;
    };
  }, [id]);

  useEffect(() => {
    if (r) document.title = `StudyConnect – ${r.titre}`;
  }, [r]);

  if (loadError) {
    return (
      <div className="alert alert-warning">
        {loadError} <Link to="/ressources">Voir les ressources</Link>
      </div>
    );
  }
  if (!r) {
    return (
      <p className="text-secondary small" role="status">
        <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />
        Chargement…
      </p>
    );
  }

  const toggleLike = async () => {
    const next = !r.aimeParMoi;
    const before = r;
    setR({ ...r, aimeParMoi: next, likes: r.likes + (next ? 1 : -1) });
    try {
      const state = await setLike(r.id, next);
      setR((cur) => ({ ...cur, ...state }));
    } catch (err) {
      setR(before);
      setNotice({ type: "danger", text: parseApiError(err).message });
    }
  };

  const download = async () => {
    setDownloading(true);
    try {
      await downloadRessource(r);
    } catch (err) {
      setNotice({ type: "danger", text: parseApiError(err).message || "Téléchargement impossible." });
    } finally {
      setDownloading(false);
    }
  };

  const sendComment = async (e) => {
    e.preventDefault();
    const text = comment.trim();
    if (!text || text.length > COMMENT_MAX) return;
    setSending(true);
    try {
      const created = await addComment(r.id, text);
      setR((cur) => ({ ...cur, commentaires: cur.commentaires + 1, commentairesListe: [...cur.commentairesListe, created] }));
      setComment("");
    } catch (err) {
      setNotice({ type: "danger", text: parseApiError(err).message });
    } finally {
      setSending(false);
    }
  };

  const askDeleteComment = (c) =>
    setConfirm({
      title: "Supprimer ce commentaire ?",
      body: "Le commentaire sera supprimé définitivement.",
      label: "Supprimer",
      run: async () => {
        setBusy(true);
        try {
          await deleteComment(c.id);
          setR((cur) => ({ ...cur, commentaires: cur.commentaires - 1, commentairesListe: cur.commentairesListe.filter((x) => x.id !== c.id) }));
        } catch (err) {
          setNotice({ type: "danger", text: parseApiError(err).message });
        } finally {
          setBusy(false);
          setConfirm(null);
        }
      },
    });

  const askDelete = () =>
    setConfirm({
      title: "Supprimer cette ressource ?",
      body: `« ${r.titre} »${r.type === "DOCUMENT" ? " et son fichier" : ""}, ses likes et ses commentaires seront supprimés définitivement.`,
      label: "Supprimer définitivement",
      run: async () => {
        setBusy(true);
        try {
          await deleteRessource(r.id);
          navigate(`/ressources?groupe=${r.groupe.id}`, { replace: true });
        } catch (err) {
          setNotice({ type: "danger", text: parseApiError(err).message });
          setBusy(false);
          setConfirm(null);
        }
      },
    });

  return (
    <div className="rpage">
      <Link to={`/ressources?groupe=${r.groupe.id}`} className="rpage__back">
        ← Ressources de {r.groupe.nom}
      </Link>

      {notice && <div className={`alert alert-${notice.type}`}>{notice.text}</div>}

      <section className="rpage__card">
        <div className="rpage__head">
          <RessourceIcon ressource={r} size={56} />
          <div className="rpage__title">
            <h1>{r.titre}</h1>
            <p>
              Partagé par{" "}
              {r.auteur ? <Link to={`/etudiants/${r.auteur.id}`}>{fullName(r.auteur)}</Link> : "un ancien membre"} dans{" "}
              <Link to={`/groupes/${r.groupe.id}`}>{r.groupe.nom}</Link>, {relativeDate(r.createdAt)}
            </p>
          </div>
        </div>

        {r.description && <p className="rpage__desc">{r.description}</p>}

        {r.tags.length > 0 && (
          <ul className="rpage__tags">
            {r.tags.map((t) => (
              <li key={t}>
                <Link to={`/ressources?tag=${encodeURIComponent(t)}`}>#{t}</Link>
              </li>
            ))}
          </ul>
        )}

        <div className="rpage__file">
          {r.type === "DOCUMENT" ? (
            <>
              <span>
                <strong>{r.fichier.nom}</strong>
                <small>{formatSize(r.fichier.taille)}</small>
              </span>
              <button type="button" className="btn rpage__primary" onClick={download} disabled={downloading}>
                {downloading ? <span className="spinner-border spinner-border-sm" aria-hidden="true" /> : <DownloadIcon width={15} height={15} />}
                Télécharger
              </button>
            </>
          ) : (
            <>
              <span>
                <strong>{r.domaine}</strong>
                <small className="rpage__url">{r.url}</small>
              </span>
              <a className="btn rpage__primary" href={r.url} target="_blank" rel="noopener noreferrer nofollow">
                <ExternalLinkIcon width={15} height={15} />
                Ouvrir le lien
              </a>
            </>
          )}
        </div>

        <div className="rpage__bar">
          <button type="button" className={`rpage__like ${r.aimeParMoi ? "is-liked" : ""}`} onClick={toggleLike} aria-pressed={r.aimeParMoi}>
            <HeartIcon filled={r.aimeParMoi} width={16} height={16} />
            {r.likes} j’aime
          </button>
          {r.type === "DOCUMENT" && ASSISTANT_FORMATS.includes(r.fichier.extension) && (
            <Link to={`/assistant?ressource=${r.id}`} className="rpage__like rpage__ask">
              <SparklesIcon width={16} height={16} />
              Interroger ce document
            </Link>
          )}
          {r.peutSupprimer && (
            <button type="button" className="btn btn-sm btn-outline-danger rpage__delete" onClick={askDelete} disabled={busy}>
              <TrashIcon width={14} height={14} /> Supprimer
            </button>
          )}
        </div>
      </section>

      <section className="rpage__card" id="commentaires">
        <h2>
          Commentaires <span>{r.commentaires}</span>
        </h2>

        {r.commentairesListe.length === 0 && <p className="rpage__empty">Aucun commentaire. Donnez votre avis ou posez une question.</p>}
        <ul className="rpage__comments">
          {r.commentairesListe.map((c) => (
            <li key={c.id}>
              <Avatar etudiant={c.auteur ?? { prenom: "?", nom: "" }} size={34} />
              <div>
                <p className="rpage__cmeta">
                  <strong>{c.auteur ? fullName(c.auteur) : "Ancien membre"}</strong> · {relativeDate(c.createdAt)}
                </p>
                {/* Plain text, never HTML */}
                <p className="rpage__ctext">{c.contenu}</p>
              </div>
              {c.peutSupprimer && (
                <button type="button" className="rpage__cdelete" onClick={() => askDeleteComment(c)} aria-label="Supprimer le commentaire">
                  <TrashIcon width={14} height={14} />
                </button>
              )}
            </li>
          ))}
        </ul>

        <form className="rpage__form" onSubmit={sendComment}>
          <textarea
            rows={2}
            placeholder="Ajouter un commentaire…"
            value={comment}
            maxLength={COMMENT_MAX + 50}
            onChange={(e) => setComment(e.target.value)}
            aria-label="Votre commentaire"
          />
          <div className="rpage__formbar">
            <small className={comment.length > COMMENT_MAX ? "is-over" : ""}>
              {comment.length}/{COMMENT_MAX}
            </small>
            <button type="submit" className="btn rpage__primary" disabled={sending || !comment.trim() || comment.length > COMMENT_MAX}>
              {sending && <span className="spinner-border spinner-border-sm me-1" aria-hidden="true" />}
              Commenter
            </button>
          </div>
        </form>
      </section>

      {confirm && (
        <ConfirmModal title={confirm.title} confirmLabel={confirm.label} danger busy={busy} onConfirm={confirm.run} onCancel={() => setConfirm(null)}>
          {confirm.body}
        </ConfirmModal>
      )}
    </div>
  );
}
