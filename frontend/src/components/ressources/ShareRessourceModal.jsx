import { useEffect, useId, useRef, useState } from "react";
import TagInput from "../profile/TagInput.jsx";
import { shareRessource } from "../../api/ressources.js";
import { parseApiError } from "../../api/client.js";
import { useCurrentUser } from "../../context/currentUser.js";
import { GROUP_TAG_RULES } from "../../utils/groups.js";
import { checkRessourceFile, formatSize, RESSOURCE_ACCEPT } from "../../utils/files.js";
import { UploadIcon } from "../Icons.jsx";
import "../InputField.css";
import "./ShareRessourceModal.css";

const URL_RE = /^https?:\/\/[^\s/$.?#].[^\s]*\.[^\s]{2,}/i;

/**
 * "Partager une ressource" (Bootstrap 5 modal): document (file, 10 MB max) or web link,
 * title, description, tags, in one of my groups.
 */
export default function ShareRessourceModal({ defaultGroupId, onClose, onShared }) {
  const { myGroups } = useCurrentUser();
  const ids = { titre: useId(), desc: useId(), url: useId(), groupe: useId(), file: useId() };
  const fileRef = useRef(null);

  const [groupId, setGroupId] = useState(defaultGroupId ? String(defaultGroupId) : myGroups[0] ? String(myGroups[0].id) : "");
  const [type, setType] = useState("DOCUMENT");
  const [titre, setTitre] = useState("");
  const [description, setDescription] = useState("");
  const [url, setUrl] = useState("");
  const [tags, setTags] = useState([]);
  const [file, setFile] = useState(null);
  const [dragging, setDragging] = useState(false);
  const [errors, setErrors] = useState({});
  const [formError, setFormError] = useState("");
  const [progress, setProgress] = useState(null);

  const busy = progress !== null;

  useEffect(() => {
    const onKey = (e) => e.key === "Escape" && !busy && onClose();
    document.addEventListener("keydown", onKey);
    document.body.classList.add("modal-open");
    return () => {
      document.removeEventListener("keydown", onKey);
      document.body.classList.remove("modal-open");
    };
  }, [busy, onClose]);

  const pickFile = (f) => {
    if (!f) return;
    const problem = checkRessourceFile(f);
    setErrors((e) => ({ ...e, fichier: problem }));
    setFile(problem ? null : f);
    // Suggest the file name as title if none yet.
    if (!problem && !titre.trim()) setTitre(f.name.replace(/\.[^.]+$/, "").replace(/[_-]+/g, " ").slice(0, 150));
  };

  const validate = () => {
    const e = {};
    if (!groupId) e.groupe = "Choisissez un groupe.";
    if (titre.trim().length < 3) e.titre = "Le titre doit contenir au moins 3 caractères.";
    else if (titre.trim().length > 150) e.titre = "150 caractères maximum.";
    if (description.trim().length > 2000) e.description = "2000 caractères maximum.";
    if (type === "DOCUMENT") {
      const problem = checkRessourceFile(file);
      if (problem) e.fichier = problem;
    } else if (!URL_RE.test(url.trim())) {
      e.url = "Entrez une adresse complète, par exemple https://symfony.com/doc";
    }
    return e;
  };

  const submit = async (ev) => {
    ev.preventDefault();
    const e = validate();
    setErrors(e);
    setFormError("");
    if (Object.keys(e).length) return;

    setProgress(0);
    try {
      const created = await shareRessource(
        groupId,
        { titre: titre.trim(), description: description.trim(), type, url: url.trim(), tags },
        file,
        setProgress,
      );
      onShared(created);
    } catch (err) {
      const { fields, message } = parseApiError(err);
      const mapped = {};
      for (const [k, v] of Object.entries(fields)) mapped[k.replace(/\[\d+\]$/, "")] ??= v;
      setErrors(mapped);
      setFormError(Object.keys(mapped).length ? "Corrigez les champs en rouge." : message);
      setProgress(null);
    }
  };

  if (myGroups.length === 0) {
    return (
      <Shell title="Partager une ressource" onClose={onClose}>
        <div className="modal-body">
          <p className="mb-0">Les ressources se partagent dans un groupe : rejoignez ou créez d’abord un groupe.</p>
        </div>
      </Shell>
    );
  }

  return (
    <Shell title="Partager une ressource" onClose={onClose} busy={busy}>
      <form onSubmit={submit} noValidate>
        <div className="modal-body share">
          <div className="share__segment btn-group" role="group" aria-label="Type de ressource">
            {[
              ["DOCUMENT", "Document"],
              ["LIEN", "Lien web"],
            ].map(([value, label]) => (
              <button
                key={value}
                type="button"
                className={`btn ${type === value ? "is-active" : ""}`}
                aria-pressed={type === value}
                onClick={() => setType(value)}
                disabled={busy}
              >
                {label}
              </button>
            ))}
          </div>

          <div className={`field ${errors.groupe ? "field--invalid" : ""}`}>
            <label className="field__label" htmlFor={ids.groupe}>
              Groupe
            </label>
            <select id={ids.groupe} className="form-select share__select" value={groupId} onChange={(e) => setGroupId(e.target.value)} disabled={busy}>
              {myGroups.map((g) => (
                <option key={g.id} value={g.id}>
                  {g.nom}
                </option>
              ))}
            </select>
            {errors.groupe && <p className="field__hint">{errors.groupe}</p>}
          </div>

          {type === "DOCUMENT" ? (
            <div className={`field ${errors.fichier ? "field--invalid" : ""}`}>
              <span className="field__label">Fichier</span>
              <label
                htmlFor={ids.file}
                className={`share__drop ${dragging ? "is-dragging" : ""} ${file ? "has-file" : ""}`}
                onDragOver={(e) => {
                  e.preventDefault();
                  setDragging(true);
                }}
                onDragLeave={() => setDragging(false)}
                onDrop={(e) => {
                  e.preventDefault();
                  setDragging(false);
                  pickFile(e.dataTransfer.files?.[0]);
                }}
              >
                <UploadIcon width={20} height={20} />
                {file ? (
                  <span>
                    <strong>{file.name}</strong>
                    <small>
                      {formatSize(file.size)} · <u>changer de fichier</u>
                    </small>
                  </span>
                ) : (
                  <span>
                    <strong>Glissez un fichier ici</strong> ou <u>parcourez</u>
                    <small>PDF, DOCX, PPTX, ZIP, JPG, PNG, WEBP · 10 Mo max</small>
                  </span>
                )}
              </label>
              <input
                ref={fileRef}
                id={ids.file}
                type="file"
                accept={RESSOURCE_ACCEPT}
                hidden
                onChange={(e) => {
                  pickFile(e.target.files?.[0]);
                  e.target.value = "";
                }}
              />
              {errors.fichier && <p className="field__hint">{errors.fichier}</p>}
            </div>
          ) : (
            <div className={`field ${errors.url ? "field--invalid" : ""}`}>
              <label className="field__label" htmlFor={ids.url}>
                Adresse du lien
              </label>
              <div className="field__control">
                <input
                  id={ids.url}
                  className="field__input"
                  type="url"
                  inputMode="url"
                  placeholder="https://symfony.com/doc/current/index.html"
                  value={url}
                  onChange={(e) => setUrl(e.target.value)}
                  disabled={busy}
                />
              </div>
              {errors.url && <p className="field__hint">{errors.url}</p>}
            </div>
          )}

          <div className={`field ${errors.titre ? "field--invalid" : ""}`}>
            <label className="field__label" htmlFor={ids.titre}>
              Titre
            </label>
            <div className="field__control">
              <input
                id={ids.titre}
                className="field__input"
                placeholder="Ex. Cours Symfony 7, chapitre 4 : Doctrine ORM"
                value={titre}
                maxLength={160}
                onChange={(e) => setTitre(e.target.value)}
                disabled={busy}
              />
            </div>
            {errors.titre && <p className="field__hint">{errors.titre}</p>}
          </div>

          <div className={`field ${errors.description ? "field--invalid" : ""}`}>
            <label className="field__label" htmlFor={ids.desc}>
              Description <span className="share__optional">(optionnel)</span>
            </label>
            <textarea
              id={ids.desc}
              className="share__textarea"
              rows={3}
              placeholder="À quoi sert cette ressource ?"
              value={description}
              onChange={(e) => setDescription(e.target.value)}
              disabled={busy}
            />
            {errors.description && <p className="field__hint">{errors.description}</p>}
          </div>

          <TagInput
            label="Tags"
            value={tags}
            onChange={setTags}
            error={errors.tags}
            rules={GROUP_TAG_RULES}
            prefix="#"
            placeholder="Ex. Symfony, DSI, Examen…"
          />

          {progress !== null && type === "DOCUMENT" && (
            <div className="share__progress" role="progressbar" aria-valuenow={progress} aria-valuemin={0} aria-valuemax={100}>
              <span style={{ width: `${progress}%` }} />
              <small>Envoi… {progress} %</small>
            </div>
          )}
          {formError && <div className="alert alert-danger py-2 mb-0">{formError}</div>}
        </div>

        <div className="modal-footer">
          <button type="button" className="btn btn-light" onClick={onClose} disabled={busy}>
            Annuler
          </button>
          <button type="submit" className="btn share__submit" disabled={busy}>
            {busy && <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />}
            Partager
          </button>
        </div>
      </form>
    </Shell>
  );
}

function Shell({ title, onClose, busy = false, children }) {
  return (
    <>
      <div className="modal d-block share-modal" role="dialog" aria-modal="true" aria-labelledby="share-title">
        <div className="modal-dialog modal-dialog-centered modal-dialog-scrollable">
          <div className="modal-content">
            <div className="modal-header">
              <h5 className="modal-title" id="share-title">
                {title}
              </h5>
              <button type="button" className="btn-close" aria-label="Fermer" onClick={onClose} disabled={busy} />
            </div>
            {children}
          </div>
        </div>
      </div>
      <div className="modal-backdrop show" />
    </>
  );
}
