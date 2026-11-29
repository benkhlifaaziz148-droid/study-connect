import { useEffect, useId, useState } from "react";
import { Link, useNavigate, useParams } from "react-router-dom";
import InputField from "../components/InputField.jsx";
import PillGroup from "../components/PillGroup.jsx";
import TagInput from "../components/profile/TagInput.jsx";
import { ArrowLeftIcon } from "../components/Icons.jsx";
import { createGroup, getGroup, updateGroup } from "../api/groups.js";
import { parseApiError } from "../api/client.js";
import { useCurrentUser } from "../context/currentUser.js";
import { FILIERES } from "../utils/labels.js";
import { GROUP_RULES, GROUP_TAG_RULES } from "../utils/groups.js";
import "../components/InputField.css";
import "./EditProfilePage.css";
import "./GroupFormPage.css";

const FILIERE_OPTIONS = [{ value: "", label: "Toutes filières" }, ...FILIERES];
const EMPTY = { nom: "", description: "", filiere: "", quota: 4, tags: [] };

function validate(v, minQuota) {
  const e = {};
  const nom = v.nom.trim();
  if (!nom) e.nom = "Le nom du groupe est obligatoire.";
  else if (nom.length < GROUP_RULES.nomMin) e.nom = `Au moins ${GROUP_RULES.nomMin} caractères.`;
  else if (nom.length > GROUP_RULES.nomMax) e.nom = `${GROUP_RULES.nomMax} caractères maximum.`;
  if (v.description.trim().length > GROUP_RULES.descriptionMax)
    e.description = `La description ne doit pas dépasser ${GROUP_RULES.descriptionMax} caractères.`;
  if (!Number.isInteger(v.quota) || v.quota < minQuota || v.quota > GROUP_RULES.quotaMax)
    e.quota =
      minQuota > GROUP_RULES.quotaMin
        ? `Entre ${minQuota} (membres actuels) et ${GROUP_RULES.quotaMax}.`
        : `Entre ${GROUP_RULES.quotaMin} et ${GROUP_RULES.quotaMax} membres.`;
  return e;
}

/** /groupes/nouveau (création) and /groupes/:id/modifier (admin only). */
export default function GroupFormPage() {
  const { id } = useParams();
  const editing = Boolean(id);
  const navigate = useNavigate();
  const { refreshMyGroups } = useCurrentUser();
  const descId = useId();
  const quotaId = useId();

  const [values, setValues] = useState(EMPTY);
  const [members, setMembers] = useState(1); // current members (edit): the quota cannot go below
  const [loading, setLoading] = useState(editing);
  const [loadError, setLoadError] = useState("");
  const [touched, setTouched] = useState({});
  const [serverErrors, setServerErrors] = useState({});
  const [formError, setFormError] = useState("");
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    document.title = editing ? "StudyConnect – Modifier le groupe" : "StudyConnect – Créer un groupe";
    if (!editing) return undefined;
    let active = true;
    getGroup(id)
      .then((g) => {
        if (!active) return;
        if (!g.estAdmin) {
          setLoadError("Seul l’administrateur du groupe peut le modifier.");
        } else {
          setValues({ nom: g.nom, description: g.description ?? "", filiere: g.filiere ?? "", quota: g.quota, tags: g.tags });
          setMembers(g.membres);
        }
        setLoading(false);
      })
      .catch((err) => {
        if (!active) return;
        setLoadError(parseApiError(err).message);
        setLoading(false);
      });
    return () => {
      active = false;
    };
  }, [editing, id]);

  const minQuota = Math.max(GROUP_RULES.quotaMin, members);
  const errors = validate(values, minQuota);
  const errorFor = (name) => serverErrors[name] || (touched[name] && errors[name]) || "";

  const set = (name) => (eOrValue) => {
    const value = eOrValue?.target ? eOrValue.target.value : eOrValue;
    setValues((v) => ({ ...v, [name]: value }));
    setTouched((t) => ({ ...t, [name]: true }));
    setServerErrors((s) => ({ ...s, [name]: undefined }));
    setFormError("");
  };
  const setQuota = (q) => set("quota")(Math.min(GROUP_RULES.quotaMax, Math.max(minQuota, q)));

  const handleSubmit = async (e) => {
    e.preventDefault();
    setTouched({ nom: true, description: true, quota: true, tags: true });
    if (Object.keys(errors).length > 0) {
      setFormError("Corrigez les champs en rouge.");
      return;
    }

    setSaving(true);
    const body = {
      nom: values.nom.trim(),
      description: values.description.trim() || null,
      filiere: values.filiere || null,
      quota: values.quota,
      tags: values.tags,
    };
    try {
      const group = editing ? await updateGroup(id, body) : await createGroup(body);
      refreshMyGroups();
      navigate(`/groupes/${group.id}`, { replace: true, state: { saved: editing ? "updated" : "created" } });
    } catch (err) {
      const { fields, message } = parseApiError(err);
      const mapped = {};
      for (const [k, v] of Object.entries(fields)) mapped[k.replace(/\[\d+\]$/, "")] ??= v;
      setServerErrors(mapped);
      setFormError(Object.keys(mapped).length ? "Corrigez les champs en rouge." : message);
      setSaving(false);
    }
  };

  if (loading) {
    return (
      <p className="text-secondary small" role="status">
        <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />
        Chargement…
      </p>
    );
  }
  if (loadError) {
    return (
      <div className="alert alert-warning">
        {loadError} <Link to={`/groupes/${id}`}>Retour au groupe</Link>
      </div>
    );
  }

  const descLength = values.description.trim().length;

  return (
    <div className="edit">
      <Link to={editing ? `/groupes/${id}` : "/groupes"} className="edit__back">
        <ArrowLeftIcon width={13} height={13} />
        {editing ? "Retour au groupe" : "Retour aux groupes"}
      </Link>
      <h1 className="edit__title">{editing ? "Modifier le groupe" : "Créer un groupe"}</h1>
      <p className="edit__lead">
        {editing
          ? "Les membres verront immédiatement les nouvelles informations."
          : "Vous deviendrez automatiquement l’administrateur du groupe."}
      </p>

      <form className="edit__card" onSubmit={handleSubmit} noValidate>
        <div className="edit__fields">
          <InputField
            label="Nom du groupe"
            name="nom"
            placeholder="Ex. Projet Dév. Web MPDAM"
            value={values.nom}
            onChange={set("nom")}
            status={errorFor("nom") ? "invalid" : undefined}
            hint={errorFor("nom")}
            maxLength={GROUP_RULES.nomMax + 10}
            autoFocus={!editing}
            required
          />

          <div className={`field ${errorFor("description") ? "field--invalid" : ""}`}>
            <div className="edit__label-row">
              <label className="field__label" htmlFor={descId}>
                Description <span className="gform__optional">(optionnel)</span>
              </label>
              <span className={`edit__counter ${descLength > GROUP_RULES.descriptionMax ? "is-over" : ""}`}>
                {descLength}/{GROUP_RULES.descriptionMax}
              </span>
            </div>
            <textarea
              id={descId}
              className="edit__textarea"
              rows={4}
              placeholder="Objectif du groupe, profils recherchés, organisation…"
              value={values.description}
              onChange={set("description")}
            />
            {errorFor("description") && <p className="field__hint">{errorFor("description")}</p>}
          </div>

          <PillGroup
            label="Filière cible"
            name="filiere"
            options={FILIERE_OPTIONS}
            value={values.filiere}
            onChange={set("filiere")}
            error={errorFor("filiere")}
          />

          <div className={`field ${errorFor("quota") ? "field--invalid" : ""}`}>
            <label className="field__label" htmlFor={quotaId}>
              Nombre maximum de membres
            </label>
            <div className="gform__quota">
              <button type="button" onClick={() => setQuota(values.quota - 1)} disabled={values.quota <= minQuota} aria-label="Diminuer">
                −
              </button>
              <input
                id={quotaId}
                type="number"
                inputMode="numeric"
                min={minQuota}
                max={GROUP_RULES.quotaMax}
                value={values.quota}
                onChange={(e) => set("quota")(e.target.value === "" ? "" : Number(e.target.value))}
                aria-invalid={Boolean(errorFor("quota")) || undefined}
              />
              <button type="button" onClick={() => setQuota(values.quota + 1)} disabled={values.quota >= GROUP_RULES.quotaMax} aria-label="Augmenter">
                +
              </button>
              <span className="gform__quota-hint">vous compris · ex. 4 pour un PFE</span>
            </div>
            {errorFor("quota") && <p className="field__hint">{errorFor("quota")}</p>}
          </div>

          <TagInput
            label="Tags thématiques"
            value={values.tags}
            onChange={set("tags")}
            error={errorFor("tags")}
            rules={GROUP_TAG_RULES}
            prefix="#"
            placeholder="Ex. PFE, Symfony, IoT…"
          />
        </div>

        {formError && (
          <div className="alert alert-danger edit__alert" role="alert">
            {formError}
          </div>
        )}

        <div className="edit__actions">
          <Link to={editing ? `/groupes/${id}` : "/groupes"} className="btn edit__cancel">
            Annuler
          </Link>
          <button type="submit" className="btn edit__save" disabled={saving}>
            {saving && <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />}
            {saving ? "Enregistrement…" : editing ? "Enregistrer les modifications" : "Créer le groupe"}
          </button>
        </div>
      </form>
    </div>
  );
}
