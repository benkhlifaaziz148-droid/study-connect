import { useEffect, useId, useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import InputField from "../components/InputField.jsx";
import PillGroup from "../components/PillGroup.jsx";
import TagInput from "../components/profile/TagInput.jsx";
import { TAG_RULES } from "../utils/competences.js";
import ProfilePhotoEditor from "../components/profile/ProfilePhotoEditor.jsx";
import { ArrowLeftIcon, LockIcon } from "../components/Icons.jsx";
import { updateProfile } from "../api/auth.js";
import { parseApiError } from "../api/client.js";
import { useCurrentUser } from "../context/currentUser.js";
import { ANNEES, FILIERES } from "../utils/labels.js";
import "../components/InputField.css";
import "./EditProfilePage.css";

const BIO_MAX = 500;

const fromUser = (u) => ({
  prenom: u.prenom,
  nom: u.nom,
  filiere: u.filiere,
  annee: u.annee,
  biographie: u.biographie ?? "",
  competences: u.competences,
});

/** Same rules as the backend (UpdateProfileRequest.php), checked while typing. */
function validate(v) {
  const e = {};
  if (!v.prenom.trim()) e.prenom = "Le prénom est obligatoire.";
  else if (v.prenom.trim().length > 100) e.prenom = "100 caractères maximum.";
  if (!v.nom.trim()) e.nom = "Le nom est obligatoire.";
  else if (v.nom.trim().length > 100) e.nom = "100 caractères maximum.";
  if (!v.filiere) e.filiere = "Choisissez votre filière.";
  if (!v.annee) e.annee = "Choisissez votre année d’étude.";
  if (v.biographie.trim().length > BIO_MAX) e.biographie = `La biographie ne doit pas dépasser ${BIO_MAX} caractères.`;
  if (v.competences.length > TAG_RULES.max) e.competences = `Maximum ${TAG_RULES.max} compétences.`;
  return e;
}

/** modifierProfil() — /profil/modifier */
export default function EditProfilePage() {
  const navigate = useNavigate();
  const { user, setUser } = useCurrentUser();
  const bioId = useId();

  const [values, setValues] = useState(() => fromUser(user));
  const [touched, setTouched] = useState({});
  const [serverErrors, setServerErrors] = useState({});
  const [formError, setFormError] = useState("");
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    document.title = "StudyConnect – Modifier mon profil";
  }, []);

  const errors = validate(values);
  const errorFor = (name) => serverErrors[name] || (touched[name] && errors[name]) || "";
  const dirty = JSON.stringify(values) !== JSON.stringify(fromUser(user));
  const bioLength = values.biographie.trim().length;

  const set = (name) => (eOrValue) => {
    const value = eOrValue?.target ? eOrValue.target.value : eOrValue;
    setValues((v) => ({ ...v, [name]: value }));
    setTouched((t) => ({ ...t, [name]: true })); // real-time validation
    setServerErrors((s) => ({ ...s, [name]: undefined }));
    setFormError("");
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    setTouched({ prenom: true, nom: true, filiere: true, annee: true, biographie: true, competences: true });
    if (Object.keys(errors).length > 0) {
      setFormError("Corrigez les champs en rouge pour enregistrer.");
      return;
    }

    setSaving(true);
    try {
      const updated = await updateProfile({
        ...values,
        biographie: values.biographie.trim() || null,
      });
      setUser(updated);
      navigate("/profil", { state: { saved: true } });
    } catch (err) {
      const { fields, message } = parseApiError(err);
      // "competences[2]" → show under the tags field
      const mapped = {};
      for (const [k, v] of Object.entries(fields)) mapped[k.replace(/\[\d+\]$/, "")] ??= v;
      setServerErrors(mapped);
      setFormError(Object.keys(mapped).length ? "Corrigez les champs en rouge pour enregistrer." : message);
      setSaving(false);
    }
  };

  return (
    <div className="edit">
      <Link to="/profil" className="edit__back">
        <ArrowLeftIcon width={13} height={13} />
        Retour à mon profil
      </Link>
      <h1 className="edit__title">Modifier mon profil</h1>
      <p className="edit__lead">Ces informations sont visibles par les autres étudiants de StudyConnect.</p>

      <section className="edit__card">
        <h2>Photo de profil</h2>
        <ProfilePhotoEditor etudiant={user} onUploaded={setUser} />
      </section>

      <form className="edit__card" onSubmit={handleSubmit} noValidate>
        <h2>Informations</h2>

        <div className="edit__fields">
          <div className="edit__row">
            <InputField
              label="Prénom"
              name="prenom"
              autoComplete="given-name"
              value={values.prenom}
              onChange={set("prenom")}
              status={errorFor("prenom") ? "invalid" : undefined}
              hint={errorFor("prenom")}
              required
            />
            <InputField
              label="Nom"
              name="nom"
              autoComplete="family-name"
              value={values.nom}
              onChange={set("nom")}
              status={errorFor("nom") ? "invalid" : undefined}
              hint={errorFor("nom")}
              required
            />
          </div>

          <div className="field edit__readonly">
            <span className="field__label">Adresse email</span>
            <div className="field__control">
              <span className="field__input">{user.email}</span>
              <LockIcon width={13} height={13} />
            </div>
            <p className="field__hint">L’email sert d’identifiant de connexion : il ne peut pas être modifié.</p>
          </div>

          <PillGroup
            label="Filière"
            name="filiere"
            options={FILIERES}
            value={values.filiere}
            onChange={set("filiere")}
            error={errorFor("filiere")}
          />
          <PillGroup
            label="Année d’étude"
            name="annee"
            options={ANNEES}
            value={values.annee}
            onChange={set("annee")}
            error={errorFor("annee")}
          />

          <div className={`field ${errorFor("biographie") ? "field--invalid" : ""}`}>
            <div className="edit__label-row">
              <label className="field__label" htmlFor={bioId}>
                Biographie
              </label>
              <span className={`edit__counter ${bioLength > BIO_MAX ? "is-over" : ""}`} aria-live="polite">
                {bioLength}/{BIO_MAX}
              </span>
            </div>
            <textarea
              id={bioId}
              className="edit__textarea"
              rows={5}
              placeholder="Présentez-vous en quelques lignes : vos projets, ce que vous aimez, ce que vous cherchez…"
              value={values.biographie}
              onChange={set("biographie")}
              aria-invalid={Boolean(errorFor("biographie")) || undefined}
            />
            {errorFor("biographie") && <p className="field__hint">{errorFor("biographie")}</p>}
          </div>

          <TagInput
            label="Compétences"
            value={values.competences}
            onChange={set("competences")}
            error={errorFor("competences")}
          />
        </div>

        {formError && (
          <div className="alert alert-danger edit__alert" role="alert">
            {formError}
          </div>
        )}

        <div className="edit__actions">
          <Link to="/profil" className="btn edit__cancel">
            Annuler
          </Link>
          <button type="submit" className="btn edit__save" disabled={saving || !dirty}>
            {saving && <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />}
            {saving ? "Enregistrement…" : "Enregistrer les modifications"}
          </button>
        </div>
      </form>
    </div>
  );
}
